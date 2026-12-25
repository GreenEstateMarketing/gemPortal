<?php

namespace App\Support\DbTranslation;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Looks up machine translations of database text for the current locale.
 *
 * Translations are keyed by sha1 of the English text, so the same string
 * is translated once site-wide, and editing a text simply produces a new
 * key (the edit gets translated, nothing goes stale). Text with no
 * translation yet is queued as a "pending" row and shown in English; the
 * translations:process command fills it in.
 *
 * Translation is switched off (text returned untouched) wherever showing
 * Urdu could end up saved back as the English source: admin, console/queue,
 * non-GET requests, and routes using the db-translation.off middleware
 * (property wizard, account/member settings).
 */
class DbTranslator
{
    public const TABLE = 'db_translations';

    protected const PENDING = "\0pending";

    /** @var array<string, string|null> locale:hash => translation (null = none yet) */
    protected array $memo = [];

    protected bool $disabled = false;

    protected int $suspended = 0;

    protected ?bool $forced = null;

    protected ?string $enabledLocale = null;

    protected bool $enabledResult = false;

    /** Turn translation off for the rest of this request. */
    public function disable(): void
    {
        $this->disabled = true;
    }

    /** Force on/off regardless of request context (tinker, tests); null restores the default. */
    public function force(?bool $on): void
    {
        $this->forced = $on;
        $this->enabledLocale = null;
    }

    /**
     * Run a callback with translation off and return its result. Wrap the
     * builder of any cache that stores plain strings (pluck() results,
     * arrays of names) so the cache always holds English, then translate
     * what comes out of it with db_trans()/db_trans_list().
     */
    public function untranslated(callable $callback): mixed
    {
        $this->suspended++;

        try {
            return $callback();
        } finally {
            $this->suspended--;
        }
    }

    public function enabled(): bool
    {
        if ($this->suspended > 0) {
            return false;
        }

        if ($this->forced !== null) {
            return $this->forced && $this->isTargetLocale(app()->getLocale());
        }

        if ($this->disabled) {
            return false;
        }

        $locale = app()->getLocale();

        if ($this->enabledLocale === $locale) {
            return $this->enabledResult;
        }

        $result = $this->computeEnabled($locale);

        // Only remember the answer once the route is known (it decides the
        // untranslated_actions check below).
        if (request()->route()) {
            $this->enabledLocale = $locale;
            $this->enabledResult = $result;
        }

        return $result;
    }

    /**
     * Translated text for the current locale, or the text unchanged when
     * translation is off or not available yet.
     */
    public function translate(mixed $text): mixed
    {
        if (!is_string($text) || $text === '' || !$this->enabled()) {
            return $text;
        }

        $locale = app()->getLocale();
        $hash = sha1($text);
        $memoKey = $locale . ':' . $hash;

        if (array_key_exists($memoKey, $this->memo)) {
            return $this->memo[$memoKey] ?? $text;
        }

        if (!TextSegments::isWorthTranslating($text)) {
            $this->memo[$memoKey] = null;

            return $text;
        }

        try {
            // Fixed names stored in the database (categories, spoken
            // languages, "HOME") that the theme's lang JSON already has a
            // reviewed translation for: use it rather than waiting on, and
            // paying for, a machine translation.
            $static = $this->staticTranslation($text, $locale);

            if ($static !== null) {
                return $this->memo[$memoKey] = $static;
            }

            $cached = Cache::get(static::cacheKey($locale, $hash));

            if (is_string($cached) && $cached !== self::PENDING) {
                return $this->memo[$memoKey] = $cached;
            }

            if ($cached === self::PENDING) {
                $this->memo[$memoKey] = null;

                return $text;
            }

            $row = DB::table(self::TABLE)
                ->where('hash', $hash)
                ->where('locale', $locale)
                ->first(['status', 'value']);

            if ($row && $row->status === 'done' && is_string($row->value)) {
                Cache::forever(static::cacheKey($locale, $hash), $row->value);

                return $this->memo[$memoKey] = $row->value;
            }

            if (!$row) {
                $this->insertPending($text, [$locale]);
            }

            // Don't hit the database for this string again for a minute; the
            // processor overwrites this marker as soon as it's translated.
            Cache::put(static::cacheKey($locale, $hash), self::PENDING, 60);
        } catch (Throwable $exception) {
            // Never break a page over translation (e.g. table not migrated yet).
            report($exception);
        }

        $this->memo[$memoKey] = null;

        return $text;
    }

    /**
     * Translate every value of a list (pluck() maps, collections of strings).
     * Keys are kept.
     */
    public function translateList(mixed $items): mixed
    {
        if (!$this->enabled() || !is_iterable($items)) {
            return $items;
        }

        if ($items instanceof \Illuminate\Support\Collection) {
            return $items->map(fn ($value) => $this->translate($value));
        }

        $out = [];

        foreach ($items as $key => $value) {
            $out[$key] = $this->translate($value);
        }

        return $out;
    }

    /**
     * Queue a text for translation into every target locale (used when
     * content is saved, so it's ready before anyone views it). Works in any
     * context, including admin and POST requests.
     */
    public function queue(?string $text): void
    {
        if (!is_string($text) || $text === '' || !config('db-translation.enabled', true)) {
            return;
        }

        if (!TextSegments::isWorthTranslating($text)) {
            return;
        }

        try {
            $this->insertPending($text, (array) config('db-translation.locales', []));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** @var array<string, array<string, string>> locale => JSON lines */
    protected array $staticLines = [];

    /** Exact-match entry from the JSON lang files (theme ur.json), or null. */
    protected function staticTranslation(string $text, string $locale): ?string
    {
        if (!isset($this->staticLines[$locale])) {
            $this->staticLines[$locale] = (array) app('translator')->getLoader()->load($locale, '*', '*');
        }

        $value = $this->staticLines[$locale][$text] ?? null;

        return is_string($value) && $value !== '' && $value !== $text ? $value : null;
    }

    public static function cacheKey(string $locale, string $hash): string
    {
        return 'dbtr:' . $locale . ':' . $hash;
    }

    /** @param array<int, string> $locales */
    protected function insertPending(string $text, array $locales): void
    {
        $hash = sha1($text);
        $now = now();

        $rows = array_map(fn ($locale) => [
            'hash' => $hash,
            'locale' => $locale,
            'source' => $text,
            'status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ], array_values(array_filter($locales, fn ($l) => $this->isTargetLocale($l))));

        if ($rows) {
            DB::table(self::TABLE)->insertOrIgnore($rows);
        }
    }

    protected function isTargetLocale(string $locale): bool
    {
        return in_array($locale, (array) config('db-translation.locales', []), true);
    }

    protected function computeEnabled(string $locale): bool
    {
        if (!config('db-translation.enabled', true) || !$this->isTargetLocale($locale)) {
            return false;
        }

        if (app()->runningInConsole()) {
            return false;
        }

        $request = request();

        if (!in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return false;
        }

        if (function_exists('is_in_admin') && is_in_admin()) {
            return false;
        }

        $route = $request->route();

        if ($route && Str::is((array) config('db-translation.untranslated_actions', []), $route->getActionName())) {
            return false;
        }

        return true;
    }
}
