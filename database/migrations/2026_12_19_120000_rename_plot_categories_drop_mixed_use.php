<?php

use App\Support\DbTranslation\DbTranslator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * SCRUM-119 review - Plot sub-categories:
 *
 *  - Agricultural Plot -> Agricultural Land
 *  - Commercial Plot   -> Commercial/Mixed-Use Plot
 *  - Mixed-Use Plot    -> removed (with its category documents)
 *
 * Codes stay the same, so the attribute schema and stored listings keep
 * working. Remaining children are re-ordered without gaps.
 */
class RenamePlotCategoriesDropMixedUse extends Migration
{
    protected const RENAMES = [
        'AGRICULTURAL_PLOT' => ['Agricultural Plot', 'Agricultural Land'],
        'COMMERCIAL_PLOT' => ['Commercial Plot', 'Commercial/Mixed-Use Plot'],
    ];

    protected const ORDER = ['RESIDENTIAL_PLOT', 'COMMERCIAL_PLOT', 'APARTMENT_PLOT', 'INDUSTRIAL_PLOT', 'AGRICULTURAL_PLOT'];

    protected const CATEGORY_CACHE_KEYS = [
        'wizard_ref_categories_v3', 'search_bar_category_tree_v1', 'public_category_tree', 'public_categories_flat',
    ];

    public function up()
    {
        foreach (self::RENAMES as $code => [, $name]) {
            DB::table('re_categories')->where('code', $code)->update(['name' => $name, 'updated_at' => now()]);
            $this->queueTranslation($name);
        }

        $mixedUse = DB::table('re_categories')->where('code', 'MIXED_USE_PLOT')->first();

        if ($mixedUse) {
            DB::table('category_documents')->where('category_id', $mixedUse->id)->delete();
            DB::table('slugs')
                ->where('reference_type', 'Botble\\RealEstate\\Models\\Category')
                ->where('reference_id', $mixedUse->id)
                ->delete();
            // re_categories has FK children; clear them first, then delete the
            // row unprepared - on the shared cPanel MySQL a prepared DELETE
            // here fails with 1615 "Prepared statement needs to be re-prepared".
            DB::table('re_account_categories')->where('category_id', $mixedUse->id)->delete();
            DB::table('re_agent_application_categories')->where('category_id', $mixedUse->id)->delete();
            DB::unprepared('DELETE FROM `re_categories` WHERE `id` = ' . (int) $mixedUse->id);
        }

        foreach (self::ORDER as $order => $code) {
            DB::table('re_categories')->where('code', $code)->update(['order' => $order]);
        }

        $this->forgetCategoryCaches();
    }

    public function down()
    {
        foreach (self::RENAMES as $code => [$name]) {
            DB::table('re_categories')->where('code', $code)->update(['name' => $name, 'updated_at' => now()]);
        }

        $parent = DB::table('re_categories')->where('code', 'PLOTS')->first();

        if ($parent && ! DB::table('re_categories')->where('code', 'MIXED_USE_PLOT')->exists()) {
            DB::table('re_categories')->insert([
                'name' => 'Mixed-Use Plot',
                'code' => 'MIXED_USE_PLOT',
                'parent_id' => $parent->id,
                'order' => count(self::ORDER),
                'status' => 'published',
                'for_sale' => 1,
                'for_rent' => 0,
                'description' => null,
                'is_default' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->forgetCategoryCaches();
    }

    protected function queueTranslation(string $text): void
    {
        if (class_exists(DbTranslator::class)) {
            app(DbTranslator::class)->queue($text);
        }
    }

    protected function forgetCategoryCaches(): void
    {
        foreach (self::CATEGORY_CACHE_KEYS as $key) {
            Cache::forget($key);
        }
    }
}
