<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plain (non-unique) lookup indexes for columns the app filters/joins on
 * that had no index at all - mainly core tables hit on every page (slugs,
 * meta_boxes, language_meta, settings) plus a few pivot/log tables.
 *
 * Additive only: no data, columns, primary or unique keys are touched, so
 * existing rows (including duplicates) can't make it fail. Each index is
 * skipped if its table/columns are missing or it already exists, and
 * down() drops only the indexes listed here.
 */
return new class extends Migration
{
    /**
     * table => [index name => columns]
     */
    protected function indexes(): array
    {
        return [
            // URL -> record resolution on every public page, and every
            // $model->url (slug lookup by owning record).
            'slugs' => [
                'slugs_key_prefix_index' => ['key', 'prefix'],
                'slugs_reference_index' => ['reference_type', 'reference_id'],
            ],
            // get_meta_data(): reference_id + reference_type + meta_key.
            'meta_boxes' => [
                'meta_boxes_reference_key_index' => ['reference_id', 'reference_type', 'meta_key'],
            ],
            'language_meta' => [
                'language_meta_reference_index' => ['reference_id', 'reference_type'],
            ],
            'settings' => [
                'settings_key_index' => ['key'],
            ],
            // Property <-> feature pivot (no keys at all before).
            're_property_features' => [
                're_property_features_property_id_index' => ['property_id'],
                're_property_features_feature_id_index' => ['feature_id'],
            ],
            // Property/project <-> facility distances.
            're_facilities_distances' => [
                're_facilities_distances_reference_index' => ['reference_id', 'reference_type'],
                're_facilities_distances_facility_id_index' => ['facility_id'],
            ],
            'post_categories' => [
                'post_categories_post_id_index' => ['post_id'],
                'post_categories_category_id_index' => ['category_id'],
            ],
            'post_tags' => [
                'post_tags_post_id_index' => ['post_id'],
                'post_tags_tag_id_index' => ['tag_id'],
            ],
            're_account_activity_logs' => [
                're_account_activity_logs_account_id_index' => ['account_id'],
            ],
            'member_activity_logs' => [
                'member_activity_logs_member_id_index' => ['member_id'],
            ],
            're_account_packages' => [
                're_account_packages_account_id_index' => ['account_id'],
            ],
            // Map view bounding-box search (whereBetween lat/lng).
            're_properties' => [
                're_properties_lat_lng_index' => ['latitude', 'longitude'],
            ],
        ];
    }

    public function up(): void
    {
        foreach ($this->indexes() as $tableName => $indexes) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            foreach ($indexes as $indexName => $columns) {
                if (! Schema::hasColumns($tableName, $columns) || Schema::hasIndex($tableName, $indexName)) {
                    continue;
                }

                Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName) {
                    $table->index($columns, $indexName);
                });
            }
        }
    }

    public function down(): void
    {
        foreach ($this->indexes() as $tableName => $indexes) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            foreach (array_keys($indexes) as $indexName) {
                if (! Schema::hasIndex($tableName, $indexName)) {
                    continue;
                }

                Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                    $table->dropIndex($indexName);
                });
            }
        }
    }
};
