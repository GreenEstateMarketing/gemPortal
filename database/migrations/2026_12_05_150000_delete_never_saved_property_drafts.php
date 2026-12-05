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
 */
class DeleteNeverSavedPropertyDrafts extends Migration
{
    public function up()
    {
        $ids = DB::table('re_properties')
            ->where('submission_status', 'draft')
            ->where('wizard_step', 0)
            ->where('name', 'Untitled draft')
            ->pluck('id');

        foreach ($ids->chunk(500) as $chunk) {
            DB::table('slugs')
                ->where('reference_type', 'Botble\RealEstate\Models\Property')
                ->whereIn('reference_id', $chunk)
                ->delete();
            DB::table('re_property_features')->whereIn('property_id', $chunk)->delete();
            DB::table('re_facilities_distances')
                ->where('reference_type', 'Botble\RealEstate\Models\Property')
                ->whereIn('reference_id', $chunk)
                ->delete();
            DB::table('re_properties')->whereIn('id', $chunk)->delete();
        }
    }

    public function down()
    {
        // Nothing to restore - the deleted rows were empty defaults.
    }
}
