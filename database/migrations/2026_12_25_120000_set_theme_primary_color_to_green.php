<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SCRUM-121 "Green theme everywhere": the theme's Primary colour (Appearance
 * > Theme options) is printed as --primary-color on every public page and
 * still read by the legacy theme-css.css / style.css rules. It was the old
 * orange; set it to the green theme. Run `php artisan cache:clear` after.
 */
class SetThemePrimaryColorToGreen extends Migration
{
    private const VALUES = [
        'theme-real-scout-primary_color' => ['new' => '#2e8b22', 'old' => '#F3A54A'],
        'theme-real-scout-primary_color_hover' => ['new' => '#236b1a', 'old' => '#9F8054'],
    ];

    public function up()
    {
        if (!Schema::hasTable('settings')) {
            return;
        }

        foreach (self::VALUES as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value['new']]);
        }
    }

    public function down()
    {
        if (!Schema::hasTable('settings')) {
            return;
        }

        // Only undo our own value - leave a colour changed in admin since.
        foreach (self::VALUES as $key => $value) {
            DB::table('settings')
                ->where('key', $key)
                ->whereRaw('LOWER(value) = ?', [strtolower($value['new'])])
                ->update(['value' => $value['old']]);
        }
    }
}
