<?php

use App\Support\DbTranslation\DbTranslator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * SCRUM-119 - the six Plot sub-categories (Farmhouse deliberately left out).
 *
 *  - Adds Apartment Plot and Mixed-Use Plot under Plots.
 *  - Orders the children as in the mockup.
 *  - Plots are sale-only: for_rent = 0 on the parent and every child.
 *
 * Self-contained (no calls into the attribute registry), like the SCRUM-116
 * migration it builds on.
 */
class Scrum119PlotCategories extends Migration
{
    /** code => name, in display order. */
    protected const CHILDREN = [
        'RESIDENTIAL_PLOT' => 'Residential Plot',
        'COMMERCIAL_PLOT' => 'Commercial Plot',
        'APARTMENT_PLOT' => 'Apartment Plot',
        'INDUSTRIAL_PLOT' => 'Industrial Plot',
        'AGRICULTURAL_PLOT' => 'Agricultural Plot',
        'MIXED_USE_PLOT' => 'Mixed-Use Plot',
    ];

    protected const NEW_CODES = ['APARTMENT_PLOT', 'MIXED_USE_PLOT'];

    /** Order the four SCRUM-116 children had, restored by down(). */
    protected const OLD_ORDER = [
        'COMMERCIAL_PLOT' => 0,
        'INDUSTRIAL_PLOT' => 1,
        'AGRICULTURAL_PLOT' => 2,
        'RESIDENTIAL_PLOT' => 3,
    ];

    protected const CATEGORY_CACHE_KEYS = [
        'wizard_ref_categories_v3', 'search_bar_category_tree_v1', 'public_category_tree', 'public_categories_flat',
    ];

    public function up()
    {
        $parent = DB::table('re_categories')->where('code', 'PLOTS')->first();

        if (! $parent) {
            return;
        }

        $order = 0;

        foreach (self::CHILDREN as $code => $name) {
            $values = [
                'name' => $name,
                'parent_id' => $parent->id,
                'order' => $order++,
                'status' => 'published',
                'for_sale' => 1,
                'for_rent' => 0,
                'updated_at' => now(),
            ];

            if (DB::table('re_categories')->where('code', $code)->exists()) {
                DB::table('re_categories')->where('code', $code)->update($values);
            } else {
                DB::table('re_categories')->insert($values + [
                    'code' => $code,
                    'description' => null,
                    'is_default' => 0,
                    'created_at' => now(),
                ]);

                if (class_exists(DbTranslator::class)) {
                    app(DbTranslator::class)->queue($name);
                }
            }
        }

        DB::table('re_categories')->where('id', $parent->id)->update(['for_rent' => 0, 'updated_at' => now()]);

        $this->forgetCategoryCaches();
    }

    public function down()
    {
        DB::table('re_categories')->whereIn('code', self::NEW_CODES)->delete();

        foreach (self::OLD_ORDER as $code => $order) {
            DB::table('re_categories')->where('code', $code)->update(['order' => $order, 'for_rent' => 1]);
        }

        DB::table('re_categories')->where('code', 'PLOTS')->update(['for_rent' => 1]);

        $this->forgetCategoryCaches();
    }

    protected function forgetCategoryCaches(): void
    {
        foreach (self::CATEGORY_CACHE_KEYS as $key) {
            Cache::forget($key);
        }
    }
}
