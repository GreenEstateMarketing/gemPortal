<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The "Add Property" wizard used to INSERT a draft the moment the page was
 * opened, so every visit left an "Untitled draft" row behind even if the
 * user never saved anything. It now only creates the record on the first
 * "Save & Continue" - this removes the empty rows left by the old behaviour.
 *
 * Only never-saved drafts are deleted: still in draft, wizard step 0 and
 * still titled "Untitled draft" (Step 1 sets both the step and a real title).
 * They hold nothing beyond the defaults, so down() does not restore them.
 *
 * The deletes run as plain (unprepared) SQL: earlier migrations in the same
 * run ALTER re_properties, and on hosts with a small table_definition_cache
 * MySQL then rejects the next prepared statement on that table with
 * "1615 Prepared statement needs to be re-prepared". The ids come from the
 * database and are cast to int, so inlining them is safe. Re-runnable: if a
 * previous run failed part-way, the remaining rows are simply picked up again.
 */
class DeleteNeverSavedPropertyDrafts extends Migration
{
    public function up()
    {
        $ids = DB::table('re_properties')
            ->where('submission_status', 'draft')
            ->where('wizard_step', 0)
            ->where('name', 'Untitled draft')
            ->pluck('id')
            ->map(fn ($id) => (int) $id);

        $propertyType = DB::getPdo()->quote('Botble\RealEstate\Models\Property');

        foreach ($ids->chunk(500) as $chunk) {
            $list = $chunk->implode(',');

            DB::unprepared("DELETE FROM slugs WHERE reference_type = {$propertyType} AND reference_id IN ({$list})");
            DB::unprepared("DELETE FROM re_property_features WHERE property_id IN ({$list})");
            DB::unprepared("DELETE FROM re_facilities_distances WHERE reference_type = {$propertyType} AND reference_id IN ({$list})");
            DB::unprepared("DELETE FROM re_properties WHERE id IN ({$list})");
        }
    }

    public function down()
    {
        // Nothing to restore - the deleted rows were empty defaults.
    }
}
