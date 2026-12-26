<?php

use App\Support\DbTranslation\DbTranslator;
use Botble\RealEstate\Supports\OfferedCategories;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Main categories in the order Plots, Residential Property, Commercial
 * Property, and the new names: House -> House/Farm House, Residential ->
 * Residential Property, Office -> Office Unit, Apartment -> Apartment Unit.
 * Category page slugs are kept, so existing links still work.
 */
class CategoryOrderAndNames extends Migration
{
    /** Main category code => order. */
    protected const ORDER = ['PLOTS' => 1, 'HOME' => 2, 'COMMERCIAL' => 3];

    /** code => [old name, new name]. */
    protected const NAMES = [
        'HOME' => ['Residential', 'Residential Property'],
        'HOUSE' => ['House', 'House/Farm House'],
        'OFFICE' => ['Office', 'Office Unit'],
        'APARTMENT' => ['Apartment', 'Apartment Unit'],
    ];

    protected const CATEGORY_CACHE_KEYS = [
        'wizard_ref_categories_v3', 'search_bar_category_tree_v1', 'public_category_tree', 'public_categories_flat',
        'agent_directory_stats',
    ];

    public function up()
    {
        foreach (self::ORDER as $code => $order) {
            DB::table('re_categories')->where('code', $code)->update(['order' => $order, 'updated_at' => now()]);
        }

        foreach (self::NAMES as $code => [, $name]) {
            DB::table('re_categories')->where('code', $code)->update(['name' => $name, 'updated_at' => now()]);

            if (class_exists(DbTranslator::class)) {
                app(DbTranslator::class)->queue($name);
            }
        }

        $this->forgetCategoryCaches();
    }

    public function down()
    {
        // The previous order: Residential, Plots, Commercial Property.
        foreach (['HOME' => 1, 'PLOTS' => 2, 'COMMERCIAL' => 3] as $code => $order) {
            DB::table('re_categories')->where('code', $code)->update(['order' => $order]);
        }

        foreach (self::NAMES as $code => [$name]) {
            DB::table('re_categories')->where('code', $code)->update(['name' => $name]);
        }

        $this->forgetCategoryCaches();
    }

    protected function forgetCategoryCaches(): void
    {
        foreach (self::CATEGORY_CACHE_KEYS as $key) {
            Cache::forget($key);
        }

        if (class_exists(OfferedCategories::class)) {
            OfferedCategories::forget();
        }
    }
}
