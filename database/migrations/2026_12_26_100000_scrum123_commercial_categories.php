<?php

use App\Support\DbTranslation\DbTranslator;
use Botble\RealEstate\Supports\OfferedCategories;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * SCRUM-123 - the "Commercial Property" category and its four
 * sub-categories (Commercial Building, Commercial Unit, Office, Apartment),
 * for sale and for rent. Upserted by code, with a category page slug for
 * each. The SCRUM-122 clean-up removed every earlier commercial category, so
 * down() removes these codes again.
 *
 * Self-contained (no calls into the attribute registry), like the SCRUM-119
 * plot migration.
 */
class Scrum123CommercialCategories extends Migration
{
    protected const PARENT = ['COMMERCIAL', 'Commercial Property'];

    /** code => name, in display order. */
    protected const CHILDREN = [
        'COMMERCIAL_BUILDING' => 'Commercial Building',
        'COMMERCIAL_UNIT' => 'Commercial Unit',
        'OFFICE' => 'Office',
        'APARTMENT' => 'Apartment',
    ];

    protected const CATEGORY_TYPE = 'Botble\\RealEstate\\Models\\Category';

    protected const CATEGORY_CACHE_KEYS = [
        'wizard_ref_categories_v3', 'search_bar_category_tree_v1', 'public_category_tree', 'public_categories_flat',
        'agent_directory_stats',
    ];

    public function up()
    {
        [$parentCode, $parentName] = self::PARENT;
        $maxOrder = (int) DB::table('re_categories')->where('parent_id', 0)->max('order');

        $parentId = $this->upsert($parentCode, [
            'name' => $parentName,
            'parent_id' => 0,
            'order' => $maxOrder + 1,
        ]);

        $order = 0;
        foreach (self::CHILDREN as $code => $name) {
            $this->upsert($code, [
                'name' => $name,
                'parent_id' => $parentId,
                'order' => $order++,
            ]);
        }

        $this->forgetCategoryCaches();
    }

    public function down()
    {
        $ids = DB::table('re_categories')
            ->whereIn('code', array_merge([self::PARENT[0]], array_keys(self::CHILDREN)))
            ->pluck('id');

        DB::table('slugs')->where('reference_type', self::CATEGORY_TYPE)->whereIn('reference_id', $ids)->delete();
        DB::table('re_categories')->whereIn('id', $ids)->delete();

        $this->forgetCategoryCaches();
    }

    /** Update the category with this code, or create it (with a slug); returns its id. */
    protected function upsert(string $code, array $values): int
    {
        $values += ['status' => 'published', 'for_sale' => 1, 'for_rent' => 1, 'updated_at' => now()];

        $existing = DB::table('re_categories')->where('code', $code)->first();

        if ($existing) {
            DB::table('re_categories')->where('id', $existing->id)->update($values);
            $id = (int) $existing->id;
        } else {
            $id = (int) DB::table('re_categories')->insertGetId($values + [
                'code' => $code,
                'description' => null,
                'is_default' => 0,
                'created_at' => now(),
            ]);

            if (class_exists(DbTranslator::class)) {
                app(DbTranslator::class)->queue($values['name']);
            }
        }

        $this->ensureSlug($id, $values['name']);

        return $id;
    }

    protected function ensureSlug(int $id, string $name): void
    {
        if (DB::table('slugs')->where('reference_type', self::CATEGORY_TYPE)->where('reference_id', $id)->exists()) {
            return;
        }

        $base = Str::slug($name);
        $key = $base;
        for ($i = 1; DB::table('slugs')->where('key', $key)->where('prefix', 'property-category')->exists(); $i++) {
            $key = $base . '-' . $i;
        }

        DB::table('slugs')->insert([
            'key' => $key,
            'reference_id' => $id,
            'reference_type' => self::CATEGORY_TYPE,
            'prefix' => 'property-category',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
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
