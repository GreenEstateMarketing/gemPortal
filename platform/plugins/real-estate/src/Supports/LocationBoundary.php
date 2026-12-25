<?php

namespace Botble\RealEstate\Supports;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * The outline of a named place (country / state / city / city area) for the
 * admin agent form's coverage-area map, from OpenStreetMap's Nominatim
 * search. Only place names are sent.
 *
 * OSM maps most Pakistani cities as a point; the outline belongs to their
 * tehsil / district, so a city that comes back as a point is retried as
 * "<city> City Tehsil", "<city> Tehsil", then "<city> District". Only place,
 * boundary and residential-area results count (a free-text "Lahore Tehsil"
 * can match a court building). A point with nothing better falls back to its
 * bounding box.
 *
 * Results are cached forever per place (misses too), so each place is
 * requested once - within Nominatim's usage policy (max 1 request/second,
 * identifying User-Agent). Outlines are simplified to at most MAX_POINTS
 * points per ring for the re_accounts.agent_area geometry.
 */
class LocationBoundary
{
    protected const ENDPOINT = 'https://nominatim.openstreetmap.org/search';

    protected const CACHE_PREFIX = 'location_boundary_v2:';

    protected const MAX_POINTS = 300;

    /** Nominatim result categories that are a place's own outline. */
    protected const PLACE_CATEGORIES = ['boundary', 'place', 'landuse'];

    protected static ?float $lastRequestAt = null;

    /**
     * @param array<int, string|null> $parts place names, narrowest first ("Masoom Abad", "Bhakkar", "Punjab", "Pakistan")
     * @param bool $isCity the narrowest part is a city (retry as its tehsil / district)
     * @return array{source: string|null, rings: array, bounds: array|null}
     */
    public static function find(array $parts, bool $isCity = false): array
    {
        $parts = array_values(array_filter(array_map(fn ($part) => trim((string) $part), $parts), fn ($part) => $part !== ''));

        if (! $parts) {
            return self::none();
        }

        $query = implode(', ', $parts);
        $key = self::CACHE_PREFIX . sha1(Str::lower($query) . ($isCity ? '|city' : ''));

        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached;
        }

        // A city: try its tehsil / district too.
        $queries = [$query];
        if ($isCity && count($parts) >= 2) {
            $rest = implode(', ', array_slice($parts, 1));
            foreach (['City Tehsil', 'Tehsil', 'District'] as $suffix) {
                $queries[] = $parts[0] . ' ' . $suffix . ', ' . $rest;
            }
        }

        $box = null;

        foreach ($queries as $index => $text) {
            $place = self::search($text);

            if ($place === false) {
                // Network trouble: don't cache, so the next pick tries again.
                return self::none();
            }

            $result = self::fromNominatim($place);

            if ($result['source'] === 'osm') {
                Cache::forever($key, $result);

                return $result;
            }

            // Keep the first query's box (the city itself) as the fallback.
            if ($result['source'] === 'box' && $box === null && $index === 0) {
                $box = $result;
            }
        }

        $result = $box ?? self::none();
        Cache::forever($key, $result);

        return $result;
    }

    /** First Nominatim result for a query, null when none, false on a network error. */
    protected static function search(string $text)
    {
        // Nominatim allows one request per second.
        if (self::$lastRequestAt !== null) {
            $wait = 1.05 - (microtime(true) - self::$lastRequestAt);
            if ($wait > 0) {
                usleep((int) ($wait * 1000000));
            }
        }

        try {
            $response = Http::withHeaders(['User-Agent' => 'GreenPropertiesAdmin/1.0'])
                ->timeout(8)
                ->get(self::ENDPOINT, [
                    'q' => $text,
                    'format' => 'jsonv2',
                    'polygon_geojson' => 1,
                    'polygon_threshold' => 0.0005,
                    'limit' => 1,
                ]);
        } catch (Throwable $exception) {
            report($exception);

            return false;
        } finally {
            self::$lastRequestAt = microtime(true);
        }

        if (! $response->successful()) {
            return false;
        }

        $place = $response->json()[0] ?? null;

        return is_array($place) && in_array($place['category'] ?? null, self::PLACE_CATEGORIES, true) ? $place : null;
    }

    protected static function fromNominatim($place): array
    {
        if (! is_array($place)) {
            return self::none();
        }

        $geometry = $place['geojson'] ?? null;
        $rings = [];

        if (($geometry['type'] ?? null) === 'Polygon') {
            $rings[] = self::ring($geometry['coordinates'][0] ?? []);
        } elseif (($geometry['type'] ?? null) === 'MultiPolygon') {
            foreach ($geometry['coordinates'] ?? [] as $polygon) {
                $rings[] = self::ring($polygon[0] ?? []);
            }
        }

        $rings = array_values(array_filter(array_map([self::class, 'simplify'], $rings), fn ($ring) => count($ring) >= 3));
        $bounds = self::bounds($place['boundingbox'] ?? null);

        if ($rings) {
            return ['source' => 'osm', 'rings' => $rings, 'bounds' => $bounds];
        }

        if ($bounds) {
            // A point or line (small areas, villages): its bounding box.
            [$south, $west, $north, $east] = [$bounds['south'], $bounds['west'], $bounds['north'], $bounds['east']];

            return [
                'source' => 'box',
                'rings' => [[[$north, $west], [$north, $east], [$south, $east], [$south, $west]]],
                'bounds' => $bounds,
            ];
        }

        return self::none();
    }

    /** GeoJSON [lng, lat] points -> [lat, lng], without the closing duplicate point. */
    protected static function ring(array $coordinates): array
    {
        $ring = [];

        foreach ($coordinates as $point) {
            if (is_array($point) && isset($point[0], $point[1])) {
                $ring[] = [round((float) $point[1], 6), round((float) $point[0], 6)];
            }
        }

        if (count($ring) > 1 && $ring[0] === $ring[count($ring) - 1]) {
            array_pop($ring);
        }

        return $ring;
    }

    /** Douglas-Peucker, loosening the tolerance until the ring has at most MAX_POINTS points. */
    public static function simplify(array $ring): array
    {
        if (count($ring) <= self::MAX_POINTS) {
            return $ring;
        }

        $tolerance = 0.0005;
        do {
            $simplified = self::douglasPeucker($ring, $tolerance);
            $tolerance *= 1.6;
        } while (count($simplified) > self::MAX_POINTS);

        return $simplified;
    }

    protected static function douglasPeucker(array $points, float $tolerance): array
    {
        $count = count($points);
        if ($count < 3) {
            return $points;
        }

        $keep = array_fill(0, $count, false);
        $keep[0] = $keep[$count - 1] = true;
        $stack = [[0, $count - 1]];

        while ($stack) {
            [$first, $last] = array_pop($stack);
            $maxDistance = 0.0;
            $index = 0;

            for ($i = $first + 1; $i < $last; $i++) {
                $distance = self::distanceToSegment($points[$i], $points[$first], $points[$last]);
                if ($distance > $maxDistance) {
                    $maxDistance = $distance;
                    $index = $i;
                }
            }

            if ($maxDistance > $tolerance) {
                $keep[$index] = true;
                $stack[] = [$first, $index];
                $stack[] = [$index, $last];
            }
        }

        return array_values(array_filter($points, fn ($point, $i) => $keep[$i], ARRAY_FILTER_USE_BOTH));
    }

    protected static function distanceToSegment(array $p, array $a, array $b): float
    {
        [$x, $y] = $p;
        [$x1, $y1] = $a;
        [$x2, $y2] = $b;
        $dx = $x2 - $x1;
        $dy = $y2 - $y1;

        if ($dx == 0.0 && $dy == 0.0) {
            return sqrt(($x - $x1) ** 2 + ($y - $y1) ** 2);
        }

        $t = max(0, min(1, (($x - $x1) * $dx + ($y - $y1) * $dy) / ($dx * $dx + $dy * $dy)));

        return sqrt(($x - $x1 - $t * $dx) ** 2 + ($y - $y1 - $t * $dy) ** 2);
    }

    protected static function bounds($box): ?array
    {
        if (! is_array($box) || count($box) !== 4) {
            return null;
        }

        [$south, $north, $west, $east] = array_map('floatval', $box);

        if ($south === $north && $west === $east) {
            return null;
        }

        return ['south' => $south, 'west' => $west, 'north' => $north, 'east' => $east];
    }

    protected static function none(): array
    {
        return ['source' => null, 'rings' => [], 'bounds' => null];
    }
}
