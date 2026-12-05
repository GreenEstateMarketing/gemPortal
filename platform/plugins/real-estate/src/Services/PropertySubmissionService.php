<?php

namespace Botble\RealEstate\Services;

use Botble\RealEstate\Supports\FeatureFlag;
use Botble\RealEstate\Supports\PropertyAttributes\DescriptionTemplate;
use Botble\RealEstate\Supports\PropertyAttributes\PropertySchema;
use Botble\Location\Models\City;
use Botble\RealEstate\Models\Account;
use Botble\RealEstate\Models\Member;
use Botble\RealEstate\Models\Project;
use Botble\RealEstate\Models\Property;
use Illuminate\Support\Arr;

class PropertySubmissionService
{
    /**
     * Create the draft row for a brand new "Submit Ad" journey. Called on
     * the first "Save & Continue" of Step 1 (not when the wizard is merely
     * opened), so abandoned visits never leave empty rows behind.
     */
    public function startDraft(array $context): Property
    {
        $property = $this->newDraft($context);
        $property->save();

        return $property;
    }

    /**
     * An unsaved draft with the same defaults, used to render Step 1 (and
     * its description preview) before the record exists.
     */
    public function newDraft(array $context): Property
    {
        return new Property([
            'name' => 'Untitled draft',
            'type' => 'sale',
            'status' => 'selling',
            'moderation_status' => 'pending',
            'submission_status' => 'draft',
            'wizard_step' => 0,
            'wizard_role' => $context['role'],
            'images' => '[]',
            'documents' => '[]',
            'last_wizard_activity_at' => now(),
            'author_id' => $context['author_id'] ?? null,
            'author_type' => $context['author_type'] ?? Member::class,
            'member_id' => $context['member_id'] ?? null,
        ]);
    }

    /**
     * Apply the Step 1 ("Basics & Price") fields to a property without saving
     * it - shared by saveBasics() and the live description preview.
     */
    public function fillBasics(Property $property, array $data): Property
    {
        $square = Arr::get($data, 'square');
        $areaUnit = Arr::pull($data, 'area_units');
        if ($square !== null && $square !== '' && $areaUnit) {
            $data['square'] = getSqFeet(str_replace(',', '', $square), $areaUnit);
        }

        $previousCategoryId = (int) $property->category_id;

        $property->fill(Arr::only($data, [
            'name', 'type', 'category_id', 'industry_type', 'project_id',
            'price', 'currency_id', 'price_unit', 'square',
            'number_bedroom', 'number_bathroom', 'number_floor', 'built_in',
        ]));
        $property->project_id = $property->project_id ?: 0;
        $property->status = Arr::get($data, 'type') === 'rent' ? 'renting' : 'selling';

        if ((int) $property->category_id !== $previousCategoryId) {
            $property->unsetRelation('category');
        }

        return $property;
    }

    /**
     * Description handling (SCRUM-116): generated server-side from the
     * category's description template unless the user hand-wrote it (only
     * possible while the "description editable" flag is on). Clearing a
     * hand-written description hands it back to the template.
     */
    public function applyDescription(Property $property, array $data): void
    {
        $text = trim((string) Arr::get($data, 'description', ''));

        if (FeatureFlag::enabled(FeatureFlag::WIZARD_DESCRIPTION_EDITABLE)
            && filter_var(Arr::get($data, 'description_edited'), FILTER_VALIDATE_BOOLEAN)
            && $text !== '') {
            $property->description = $text;
            $property->description_custom = true;

            return;
        }

        $property->description_custom = false;
        $property->description = DescriptionTemplate::generate($property) ?: null;
    }

    public function saveBasics(Property $property, array $data): Property
    {
        $previousProjectId = (int) $property->project_id;

        $this->fillBasics($property, $data);

        // Picking a (different) project is a strong signal of where the
        // property actually is - default its location to the project's
        // own, so the Location step opens pre-filled instead of blank.
        // Only triggers when the project selection actually changes, so it
        // doesn't clobber location details already customized on a later
        // revisit to this step with the same project still selected.
        if ($property->project_id && $property->project_id !== $previousProjectId) {
            $this->copyLocationFromProject($property);
        } elseif (!$property->project_id && !$property->country_id) {
            // No project chosen and nothing's been set yet (by a project or
            // by hand) - the project always takes precedence when there is
            // one, so this only ever fills in the gap it leaves behind.
            $this->copyLocationFromVisitorLocation($property);
        }

        // After the location defaults above, so {city} / {city_area} can be filled.
        $this->applyDescription($property, $data);

        return $this->markStepComplete($property, 1);
    }

    /**
     * Copies a project's own location (city/area/address/coordinates) onto
     * the property, deriving state/country from the city since Project
     * itself only stores city_id/city_area_id.
     */
    protected function copyLocationFromProject(Property $property): void
    {
        $project = Project::find($property->project_id);

        if (!$project) {
            return;
        }

        $property->city_id = $project->city_id;
        $property->city_area_id = $project->city_area_id;
        $property->location = $project->location;
        $property->latitude = $project->latitude;
        $property->longitude = $project->longitude;

        if ($project->city_id && ($city = City::find($project->city_id))) {
            $property->state_id = $city->state_id;
            $property->country_id = $city->country_id;
        }
    }

    /**
     * Defaults the property's country/state/city to the visitor's own
     * resolved location (session('visitor_location') - see GeoIpService /
     * ResolveVisitorLocation middleware), so the Location step opens
     * pre-filled from wherever they actually are instead of blank. Only
     * copies what's genuinely known: city_area never gets resolved this way
     * (too fine-grained for IP/browser geolocation to match), and the
     * site's bare "couldn't tell where you are" fallback (source
     * 'default') isn't a real location worth pre-filling with - it would
     * otherwise silently pick the same country for every fresh draft
     * regardless of who's actually creating it.
     */
    protected function copyLocationFromVisitorLocation(Property $property): void
    {
        $location = session('visitor_location', []);
        $source = Arr::get($location, 'source');
        $countryId = Arr::get($location, 'country_id');

        if (!$countryId || $source === 'default') {
            return;
        }

        $property->country_id = $countryId;
        $property->state_id = Arr::get($location, 'state_id');
        $property->city_id = Arr::get($location, 'city_id');
    }

    /**
     * Save the "Location & Details" step (sub-step 2): location, the per-type
     * property details (SCRUM-116) and facilities.
     *
     * The legacy re_property_features pivot is deliberately no longer synced
     * here - amenities now live in `details`, and syncing an absent field
     * would wipe the old rows.
     */
    public function saveLocation(Property $property, array $data, SaveFacilitiesService $saveFacilitiesService): Property
    {
        $property->fill(Arr::only($data, [
            'country_id', 'state_id', 'city_id', 'city_area_id',
            'location', 'latitude', 'longitude',
        ]));

        // Replaced wholesale: anything not in the current category's schema
        // (e.g. after switching category in Step 1) is dropped here.
        $details = PropertySchema::sanitize(
            PropertySchema::codeForProperty($property),
            (array) Arr::get($data, 'details', []),
            Arr::get($data, 'details_area_unit') ?: 'ft2'
        );
        $property->details = $details ?: null;

        // Re-generate now that the per-type details exist, so the template's
        // detail placeholders ({furnishing}, {parking_spaces}...) are filled.
        if (! $property->description_custom) {
            $property->description = DescriptionTemplate::generate($property) ?: $property->description;
        }

        $property->save();

        $saveFacilitiesService->execute($property, Arr::get($data, 'facilities', []));

        return $this->markStepComplete($property, 2);
    }

    /**
     * Save the "Media & Documents" step (sub-step 3).
     *
     * Images/documents are uploaded ahead of time via the existing media
     * upload endpoints (the same AJAX-upload-then-store-URL pattern the old
     * image gallery already used) - by the time this runs, $data['images']
     * and $data['documents'] are just JSON arrays of already-hosted URLs, so
     * no server-side file handling is needed here.
     */
    public function saveMedia(Property $property, array $data): Property
    {
        $property->images = json_encode(Arr::get($data, 'images', []));
        $property->documents = json_encode(Arr::get($data, 'documents', []));
        $property->auto_renew = (bool) Arr::get($data, 'auto_renew', false);
        $property->never_expired = (bool) Arr::get($data, 'never_expired', false);

        if (array_key_exists('is_featured', $data)) {
            $property->is_featured = (bool) $data['is_featured'];
        }

        if (array_key_exists('moderation_status', $data)) {
            $property->moderation_status = $data['moderation_status'];
            // Only keep a reason around while the status is actually
            // "rejected" - stale text shouldn't linger once it's cleared.
            $property->reject_reason = $data['moderation_status'] === 'rejected'
                ? Arr::get($data, 'reject_reason')
                : null;
        }

        return $this->markStepComplete($property, 3);
    }

    /**
     * Reached the Review sub-step (nothing to persist beyond the cursor).
     */
    public function markReviewReached(Property $property): Property
    {
        return $this->markStepComplete($property, 4);
    }

    /**
     * Final "Submit" action on the Review sub-step.
     *
     * Deliberately does not touch moderation_status here: a brand new draft
     * already defaults to "pending" at creation, and an edit of an
     * already-approved property must never be silently reset back to
     * pending just because the owner re-submitted the wizard.
     */
    public function finalize(Property $property): Property
    {
        if (! $property->expire_date) {
            $property->expire_date = now()->addDays(
                config('plugins.real-estate.real-estate.property_expired_after_x_days')
            );
        }

        $property->submission_status = 'submitted';
        $property->wizard_step = 5;
        $property->last_wizard_activity_at = now();
        $property->save();

        return $property;
    }

    /**
     * Re-point a guest's session-owned draft to the member they just
     * authenticated as (existing member) or that was just created for them
     * (new signup), so the draft becomes visible in their dashboard.
     */
    public function claimGuestDraftForMember(Property $property, Member $member): Property
    {
        $property->member_id = $member->id;

        if (! $property->author_id) {
            $property->author_type = Member::class;
        }

        $property->save();

        return $property;
    }

    protected function markStepComplete(Property $property, int $step): Property
    {
        $property->wizard_step = max((int) $property->wizard_step, $step);
        $property->last_wizard_activity_at = now();
        $property->save();

        return $property;
    }
}
