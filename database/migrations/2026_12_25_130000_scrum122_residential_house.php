<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SCRUM-122 - Residential > House in the Submit Ad wizard.
 *
 *  - The "Home" top-level category becomes "Residential". Its code stays
 *    HOME, so the attribute schema, search filters and stored listings keep
 *    working.
 *  - re_properties.videos: the House form's Property Video uploads (a JSON
 *    list of storage paths, like `images`).
 */
class Scrum122ResidentialHouse extends Migration
{
    protected const CATEGORY_CACHE_KEYS = [
        'wizard_ref_categories_v3', 'search_bar_category_tree_v1', 'public_category_tree', 'public_categories_flat',
    ];

    public function up()
    {
        DB::table('re_categories')->where('code', 'HOME')->update(['name' => 'Residential', 'updated_at' => now()]);

        if (! Schema::hasColumn('re_properties', 'videos')) {
            Schema::table('re_properties', function (Blueprint $table) {
                $table->text('videos')->nullable()->after('images');
            });
        }

        $this->forgetCategoryCaches();
    }

    public function down()
    {
        DB::table('re_categories')->where('code', 'HOME')->update(['name' => 'Home', 'updated_at' => now()]);

        if (Schema::hasColumn('re_properties', 'videos')) {
            Schema::table('re_properties', function (Blueprint $table) {
                $table->dropColumn('videos');
            });
        }

        $this->forgetCategoryCaches();
    }

    protected function forgetCategoryCaches(): void
    {
        foreach (self::CATEGORY_CACHE_KEYS as $key) {
            Cache::forget($key);
        }
    }
}
