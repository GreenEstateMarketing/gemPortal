<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brand text stored in the database: GEMlisting -> GREEN PROPERTIES.
 *
 * Covers the site title / SEO title theme options, the mail "from" name and
 * blog post text. Real addresses (info@/noreply@gemlisting.co,
 * mail.gemlisting.co) are lowercase and left alone - REPLACE() is
 * case-sensitive and only the capitalised brand forms are matched.
 * Safe to run more than once.
 */
class RebrandDatabaseTextToGreenProperties extends Migration
{
    private const NEW_NAME = 'GREEN PROPERTIES';

    private const OLD_NAMES = ['GEMlisting', 'GEMListing', 'GEMLISTING'];

    private const SETTING_KEYS = [
        'theme-real-scout-site_title',
        'theme-real-scout-seo_title',
        'email_from_name',
    ];

    public function up()
    {
        if (Schema::hasTable('settings')) {
            $this->replaceIn('settings', 'value', fn ($query) => $query->whereIn('key', self::SETTING_KEYS));
        }

        if (Schema::hasTable('posts')) {
            foreach (['name', 'description', 'content'] as $column) {
                $this->replaceIn('posts', $column);
            }
        }
    }

    public function down()
    {
        // One-way rebrand: the old name is not restored.
    }

    private function replaceIn(string $table, string $column, ?callable $scope = null): void
    {
        foreach (self::OLD_NAMES as $old) {
            $query = DB::table($table)->where($column, 'like binary', '%' . $old . '%');

            if ($scope) {
                $scope($query);
            }

            $query->update([
                $column => DB::raw('REPLACE(`' . $column . '`, ' . DB::getPdo()->quote($old) . ', ' . DB::getPdo()->quote(self::NEW_NAME) . ')'),
            ]);
        }
    }
}
