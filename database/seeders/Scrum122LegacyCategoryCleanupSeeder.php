<?php

namespace Database\Seeders;

use Botble\RealEstate\Supports\OfferedCategories;
use Botble\RealEstate\Supports\PropertyAttributes\TypeSchemas;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * SCRUM-122 clean-up - the site is being rebuilt category by category, each
 * with its own Submit Ad form. Keep only the categories that have one
 * (TypeSchemas::WIZARD_GROUPS + WIZARD_CODES: Plots and its sub-categories,
 * Residential > House) and permanently delete:
 *
 *  1. every listing in any other category (or none), with its child rows
 *     (contracts, notes, status logs, buyers, favourites, ratings, consults,
 *     features, check lists, slugs, facility distances, meta boxes, comments);
 *  2. every other category, with its links (agent specialties, agent
 *     application categories, category documents, description templates,
 *     slugs); projects / wanted requests pointing at one are unlinked.
 *
 * Uploaded files are left in storage. Back up the database first:
 *   php artisan db:seed --class='Database\Seeders\Scrum122LegacyCategoryCleanupSeeder'
 * Prints what it will delete and asks before deleting (--force skips the question).
 */
class Scrum122LegacyCategoryCleanupSeeder extends Seeder
{
    protected const PROPERTY_TYPE = 'Botble\\RealEstate\\Models\\Property';

    protected const CATEGORY_TYPE = 'Botble\\RealEstate\\Models\\Category';

    /** Tables with a property_id column to clear for each deleted listing. */
    protected const PROPERTY_CHILD_TABLES = [
        're_property_contracts', 're_property_notes', 're_property_status_logs', 'buyer',
        'favourite_properties', 'ratings', 're_consults', 're_property_features', 'table_properties_check_lists',
    ];

    /** Polymorphic tables: [table, type column, id column]. */
    protected const PROPERTY_MORPH_TABLES = [
        ['slugs', 'reference_type', 'reference_id'],
        ['re_facilities_distances', 'reference_type', 'reference_id'],
        ['meta_boxes', 'reference_type', 'reference_id'],
        ['comments', 'commentable_type', 'commentable_id'],
    ];

    /** Tables whose rows belong to a category and go with it. */
    protected const CATEGORY_CHILD_TABLES = [
        're_account_categories', 're_agent_application_categories', 'category_documents', 'description_template',
    ];

    /** Tables that only point at a category - unlinked (set to null), not deleted. */
    protected const CATEGORY_LINK_TABLES = ['re_projects', 'wanted'];

    public function run()
    {
        $keepIds = DB::table('re_categories')
            ->whereIn('code', array_merge(TypeSchemas::WIZARD_GROUPS, TypeSchemas::WIZARD_CODES))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (count($keepIds) < count(TypeSchemas::WIZARD_GROUPS)) {
            $this->command->error('The offered categories were not found - nothing deleted.');

            return;
        }

        $dropCategories = DB::table('re_categories')->whereNotIn('id', $keepIds)->orderBy('id')->get(['id', 'name', 'code', 'status']);
        $propertyQuery = fn () => DB::table('re_properties')->where(fn ($q) => $q->whereNotIn('category_id', $keepIds)->orWhereNull('category_id'));
        $propertyCount = $propertyQuery()->count();

        $this->command->info('Keeping categories: ' . DB::table('re_categories')->whereIn('id', $keepIds)->orderBy('id')->pluck('name')->implode(', '));
        $this->command->warn('Deleting ' . $propertyCount . ' of ' . DB::table('re_properties')->count() . ' listings and ' . $dropCategories->count() . ' categories:');
        foreach ($dropCategories as $category) {
            $this->command->line('  - #' . $category->id . ' ' . $category->name . ($category->code ? ' (' . $category->code . ')' : '') . ' [' . $category->status . ']');
        }

        if (! $propertyCount && $dropCategories->isEmpty()) {
            $this->command->info('Nothing to delete.');

            return;
        }

        $forced = $this->command->hasOption('force') && $this->command->option('force');

        if (! $forced && ! $this->command->confirm('This permanently deletes them. Continue?', false)) {
            $this->command->info('Cancelled - nothing deleted.');

            return;
        }

        $deleted = [];
        $count = function (string $table, int $rows) use (&$deleted) {
            $deleted[$table] = ($deleted[$table] ?? 0) + $rows;
        };

        DB::transaction(function () use ($propertyQuery, $dropCategories, $count) {
            // 1. Listings, 200 at a time.
            while (($ids = $propertyQuery()->orderBy('id')->limit(200)->pluck('id')->all()) !== []) {
                foreach (self::PROPERTY_CHILD_TABLES as $table) {
                    $count($table, DB::table($table)->whereIn('property_id', $ids)->delete());
                }

                foreach (self::PROPERTY_MORPH_TABLES as [$table, $typeColumn, $idColumn]) {
                    $count($table, DB::table($table)->where($typeColumn, self::PROPERTY_TYPE)->whereIn($idColumn, $ids)->delete());
                }

                $count('re_properties', DB::table('re_properties')->whereIn('id', $ids)->delete());
            }

            // 2. Categories (sub-categories before their parents).
            $categoryIds = $dropCategories->pluck('id')->all();

            foreach (self::CATEGORY_CHILD_TABLES as $table) {
                $count($table, DB::table($table)->whereIn('category_id', $categoryIds)->delete());
            }

            foreach (self::CATEGORY_LINK_TABLES as $table) {
                $count($table . ' (unlinked)', DB::table($table)->whereIn('category_id', $categoryIds)->update(['category_id' => null]));
            }

            $count('slugs', DB::table('slugs')->where('reference_type', self::CATEGORY_TYPE)->whereIn('reference_id', $categoryIds)->delete());
            $count('re_categories', DB::table('re_categories')->whereIn('id', $categoryIds)->where('parent_id', '!=', 0)->delete());
            $count('re_categories', DB::table('re_categories')->whereIn('id', $categoryIds)->delete());
        });

        OfferedCategories::forget();
        foreach (['wizard_ref_categories_v3', 'search_bar_category_tree_v1', 'public_category_tree', 'public_categories_flat', 'agent_directory_stats'] as $key) {
            Cache::forget($key);
        }

        $this->command->info('Done. Rows deleted:');
        foreach (array_filter($deleted) as $table => $rows) {
            $this->command->line('  ' . $table . ': ' . $rows);
        }
    }
}
