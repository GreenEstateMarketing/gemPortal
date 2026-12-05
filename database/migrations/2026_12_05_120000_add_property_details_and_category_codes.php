<?php

use App\Support\DbTranslation\DbTranslator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SCRUM-116 - per-type property details.
 *
 *  - re_properties.details: JSON of code-defined attributes (see
 *    Botble\RealEstate\Supports\PropertyAttributes). Fields that later need
 *    filtering get a generated column + index in their own migration.
 *  - re_categories.code: stable link from a category to its attribute set.
 *  - Categories synced to the ticket's fixed list; any others set to draft.
 *    The previous name/parent/order/status of every category is kept in
 *    re_categories_scrum116_backup so down() can restore it.
 *  - Legacy re_property_features amenities copied into `details` (the pivot
 *    itself is left untouched).
 *
 * Deliberately self-contained (no calls into the live attribute registry),
 * so it does the same thing on every environment no matter how the
 * registry changes later.
 */
class AddPropertyDetailsAndCategoryCodes extends Migration
{
    protected const BACKUP_TABLE = 're_categories_scrum116_backup';

    /**
     * Parent code => [name, legacy names] followed by its children, in display order.
     * Legacy names are matched case-insensitively on rows that have no code yet.
     */
    protected const CATEGORIES = [
        'COMMERCIAL' => [['Commercial', ['commercial']], [
            'COMMERCIAL_BUILDING' => ['Building', ['building', 'commercial building']],
            'FACTORY' => ['Factory', ['factory']],
            'INDUSTRIAL' => ['Industrial', ['industrial']],
            'OFFICE' => ['Office', ['office']],
            'SHOP' => ['Shop', ['shop']],
        ]],
        'HOME' => [['Home', ['home']], [
            'FLAT' => ['Flat', ['flat', 'apartment']],
            'HOUSE' => ['House', ['house']],
        ]],
        'PLOTS' => [['Plots', ['plots', 'plot']], [
            'COMMERCIAL_PLOT' => ['Commercial Plot', ['commercial plot']],
            'INDUSTRIAL_PLOT' => ['Industrial Plot', ['industrial plot', 'industrial plots', 'industrial land']],
            'AGRICULTURAL_PLOT' => ['Agricultural Plot', ['agricultural plot', 'agricultural land']],
            'RESIDENTIAL_PLOT' => ['Residential Plot', ['residential plot', 'residential plots']],
        ]],
    ];

    /**
     * re_features name (lowercased) => [details key, value]. Keys a property's
     * type doesn't use are harmless: the detail page only shows the type's
     * own attributes and the next wizard save drops the rest.
     * "Parking" only says there is parking, so it becomes the minimum of 1 space.
     */
    protected const FEATURE_MAP = [
        'wifi 5g' => ['internet', true],
        'wifi 4g' => ['internet', true],
        'swimming pool' => ['swimming_pool', true],
        'balcony' => ['balcony', true],
        'terrace' => ['terrace', true],
        'garden' => ['garden', true],
        'security' => ['security_guards', true],
        'fitness center' => ['gym', true],
        'road access' => ['access_road', true],
        'parking' => ['parking_spaces', 1],
    ];

    protected const CATEGORY_CACHE_KEYS = [
        'wizard_ref_categories_v2', 'wizard_ref_categories_v3', 'search_bar_category_tree_v1',
        'public_category_tree', 'public_categories_flat',
    ];

    public function up()
    {
        if (! Schema::hasColumn('re_properties', 'details')) {
            Schema::table('re_properties', function (Blueprint $table) {
                $table->json('details')->nullable()->after('built_in');
            });
        }

        if (! Schema::hasColumn('re_categories', 'code')) {
            Schema::table('re_categories', function (Blueprint $table) {
                $table->string('code', 40)->nullable()->unique()->after('name');
            });
        }

        if (! Schema::hasTable(self::BACKUP_TABLE)) {
            DB::statement('CREATE TABLE ' . self::BACKUP_TABLE . ' AS SELECT id, name, parent_id, `order`, status FROM re_categories');
        }

        $this->syncCategories();
        $this->copyLegacyFeatures();
    }

    public function down()
    {
        if (Schema::hasTable(self::BACKUP_TABLE)) {
            DB::statement('UPDATE re_categories c JOIN ' . self::BACKUP_TABLE . ' b ON b.id = c.id
                SET c.name = b.name, c.parent_id = b.parent_id, c.`order` = b.`order`, c.status = b.status');
            DB::table('re_categories')->whereNotIn('id', DB::table(self::BACKUP_TABLE)->select('id'))->delete();
            Schema::drop(self::BACKUP_TABLE);
        }

        if (Schema::hasColumn('re_categories', 'code')) {
            Schema::table('re_categories', function (Blueprint $table) {
                $table->dropUnique(['code']);
                $table->dropColumn('code');
            });
        }

        if (Schema::hasColumn('re_properties', 'details')) {
            Schema::table('re_properties', function (Blueprint $table) {
                $table->dropColumn('details');
            });
        }

        $this->forgetCategoryCaches();
    }

    protected function syncCategories(): void
    {
        $order = 0;

        foreach (self::CATEGORIES as $parentCode => [$parent, $children]) {
            $parentId = $this->upsertCategory($parentCode, $parent[0], $parent[1], 0, $order++);

            $childOrder = 0;
            foreach ($children as $code => [$name, $aliases]) {
                $this->upsertCategory($code, $name, $aliases, $parentId, $childOrder++);
            }
        }

        // Anything outside the fixed list (Room, Upper Portion, Lower Portion...)
        // is retired: hidden from the wizard/search, never deleted.
        DB::table('re_categories')->whereNull('code')->update(['status' => 'draft', 'updated_at' => now()]);

        $this->forgetCategoryCaches();
    }

    protected function upsertCategory(string $code, string $name, array $aliases, int $parentId, int $order): int
    {
        $row = DB::table('re_categories')->where('code', $code)->first();

        if ($row) {
            // Already claimed by a previous run: leave it alone, so a re-run
            // never overrides later admin changes (e.g. a category set to draft).
            return (int) $row->id;
        }

        $query = DB::table('re_categories')->whereNull('code')->whereIn(DB::raw('LOWER(TRIM(name))'), $aliases);
        // Prefer a match under the expected parent ("Industrial" under Commercial).
        $row = (clone $query)->where('parent_id', $parentId)->first() ?: $query->first();

        $values = [
            'code' => $code,
            'name' => $name,
            'parent_id' => $parentId,
            'order' => $order,
            'status' => 'published',
            'updated_at' => now(),
        ];

        if ($row) {
            DB::table('re_categories')->where('id', $row->id)->update($values);
            $id = (int) $row->id;
        } else {
            $id = (int) DB::table('re_categories')->insertGetId($values + [
                'description' => null,
                'is_default' => 0,
                'for_sale' => 1,
                'for_rent' => 1,
                'created_at' => now(),
            ]);
        }

        // Raw updates skip the model's TranslatesDbContent hook - queue the
        // (possibly new) name for Urdu machine translation explicitly.
        if (class_exists(DbTranslator::class)) {
            app(DbTranslator::class)->queue($name);
        }

        return $id;
    }

    protected function copyLegacyFeatures(): void
    {
        $rows = DB::table('re_property_features as pf')
            ->join('re_features as f', 'f.id', '=', 'pf.feature_id')
            ->join('re_properties as p', 'p.id', '=', 'pf.property_id')
            ->get(['pf.property_id', 'f.name', 'p.details']);

        foreach ($rows->groupBy('property_id') as $propertyId => $features) {
            $details = json_decode($features->first()->details ?: '[]', true) ?: [];
            $changed = false;

            foreach ($features as $feature) {
                [$key, $value] = self::FEATURE_MAP[strtolower(trim($feature->name))] ?? [null, null];

                if ($key && ! array_key_exists($key, $details)) {
                    $details[$key] = $value;
                    $changed = true;
                }
            }

            if ($changed) {
                DB::table('re_properties')->where('id', $propertyId)->update(['details' => json_encode($details)]);
            }
        }
    }

    protected function forgetCategoryCaches(): void
    {
        foreach (self::CATEGORY_CACHE_KEYS as $key) {
            Cache::forget($key);
        }
    }
}
