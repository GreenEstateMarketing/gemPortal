<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Company name stored in the database: "Greens Estate Marketing (Private)
 * Limited" -> "GREEN PROPERTIES" (the whole name, suffix included).
 *
 * Covers the footer copyright and SEO description theme options, page
 * content (the Terms & Conditions page uses it throughout) and posts.
 * Possessives ("...Limited&rsquo;s") become "GREEN PROPERTIES&rsquo;".
 * Safe to run more than once.
 */
class RebrandCompanyNameToGreenProperties extends Migration
{
    private const OLD_NAME = 'Greens Estate Marketing (Private) Limited';

    private const NEW_NAME = 'GREEN PROPERTIES';

    // Longest first, so a possessive is handled before the bare name.
    private const REPLACEMENTS = [
        self::OLD_NAME . '&rsquo;s' => self::NEW_NAME . '&rsquo;',
        self::OLD_NAME . '’s' => self::NEW_NAME . '’',
        self::OLD_NAME . "'s" => self::NEW_NAME . "'",
        self::OLD_NAME => self::NEW_NAME,
    ];

    private const SETTING_KEYS = [
        'theme-real-scout-copyright',
        'theme-real-scout-seo_description',
        'theme-real-scout-site_title',
        'theme-real-scout-seo_title',
    ];

    public function up()
    {
        if (Schema::hasTable('settings')) {
            $this->replaceIn('settings', 'value', fn ($query) => $query->whereIn('key', self::SETTING_KEYS));
        }

        foreach (['pages', 'posts'] as $table) {
            if (Schema::hasTable($table)) {
                foreach (['name', 'description', 'content'] as $column) {
                    if (Schema::hasColumn($table, $column)) {
                        $this->replaceIn($table, $column);
                    }
                }
            }
        }
    }

    public function down()
    {
        // One-way rebrand: the old name is not restored.
    }

    private function replaceIn(string $table, string $column, ?callable $scope = null): void
    {
        $pdo = DB::getPdo();

        foreach (self::REPLACEMENTS as $old => $new) {
            $query = DB::table($table)->where($column, 'like binary', '%' . $old . '%');

            if ($scope) {
                $scope($query);
            }

            $query->update([
                $column => DB::raw('REPLACE(`' . $column . '`, ' . $pdo->quote($old) . ', ' . $pdo->quote($new) . ')'),
            ]);
        }
    }
}
