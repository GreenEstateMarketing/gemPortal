<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The property's "main" (cover) photo is simply the FIRST entry of
 * re_properties.images - Property::getImageAttribute() returns
 * Arr::first($this->images), and every listing card, PropertyResource and the
 * property detail page read it from there. The wizard's "Set as main photo"
 * star just reorders that array.
 *
 * That only works if images is a clean, zero-indexed list of relative path
 * strings, so this normalises any legacy shapes:
 *   - {url: "..."} objects (an old uploader shape) -> the url string
 *   - empty / non-string entries                    -> dropped
 *   - duplicate paths                                -> first occurrence kept
 *   - non-sequential keys (JSON object)              -> reindexed to a list
 *
 * Uses DB::table so updated_at and model observers/events are untouched, and
 * only writes rows whose decoded array actually changes. Rows whose images
 * column isn't valid JSON are left alone rather than guessed at.
 */
class NormalizePropertyMainImages extends Migration
{
    public function up()
    {
        DB::table('re_properties')
            ->select(['id', 'images'])
            ->whereNotNull('images')
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    $decoded = json_decode($row->images, true);

                    if (! is_array($decoded)) {
                        continue;
                    }

                    $normalized = [];

                    foreach ($decoded as $image) {
                        if (is_array($image)) {
                            $image = $image['url'] ?? null;
                        }

                        if (! is_string($image)) {
                            continue;
                        }

                        $image = trim($image);

                        if ($image === '' || in_array($image, $normalized, true)) {
                            continue;
                        }

                        $normalized[] = $image;
                    }

                    if ($normalized === $decoded) {
                        continue;
                    }

                    DB::table('re_properties')
                        ->where('id', $row->id)
                        ->update(['images' => json_encode($normalized)]);
                }
            });
    }

    /**
     * No-op: the original malformed shapes carry no information the
     * normalised list doesn't (dropped entries were empty, non-string or
     * duplicates), so there's nothing meaningful to restore.
     */
    public function down()
    {
        //
    }
}
