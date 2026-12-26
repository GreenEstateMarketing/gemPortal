<?php

use App\Support\DbTranslation\DbTranslator;
use Botble\RealEstate\Supports\OfferedCategories;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * SCRUM-124 - the "Apartment" main category (4th, after Plots, Residential
 * Property and Commercial Property) and its two sub-categories, for sale and
 * for rent, with a category page slug for each. The code APARTMENT is
 * Commercial's "Apartment Unit", hence APARTMENTS / APARTMENT_BUILDING*.
 */
class Scrum124ApartmentCategories extends Migration
{
    protected const PARENT = ['APARTMENTS', 'Apartment'];

    /** code => name, in display order. */
    protected const CHILDREN = [
        'APARTMENT_BUILDING' => 'Apartment Building',
        'APARTMENT_BUILDING_UNIT' => 'Apartment Unit in Apartment Building',
    ];

    protected const CATEGORY_TYPE = 'Botble\\RealEstate\\Models\\Category';

    protected const CATEGORY_CACHE_KEYS = [
        'wizard_ref_categories_v3', 'search_bar_category_tree_v1', 'public_category_tree', 'public_categories_flat',
        'agent_directory_stats',
    ];

    public function up()
    {
        [$parentCode, $parentName] = self::PARENT;
        $parentId = $this->upsert($parentCode, [
            'name' => $parentName,
            'parent_id' => 0,
            'order' => 4, // Plots 1, Residential Property 2, Commercial Property 3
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
