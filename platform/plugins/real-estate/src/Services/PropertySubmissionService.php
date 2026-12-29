<?php

namespace Botble\RealEstate\Services;

use Botble\RealEstate\Supports\FeatureFlag;
use Botble\RealEstate\Supports\PropertyAttributes\DescriptionTemplate;
use Botble\RealEstate\Supports\PropertyAttributes\PropertySchema;
use Botble\RealEstate\Supports\PropertyAttributes\TypeSchemas;
use Botble\Location\Models\City;
use Botble\Location\Models\Country;
use Botble\Location\Models\State;
use Botble\RealEstate\Models\Account;
use Botble\RealEstate\Models\Member;
use Botble\RealEstate\Models\Property;
use Illuminate\Support\Arr;

class PropertySubmissionService
{
    /** SCRUM-122 - largest Property Video upload, in MB (also needs PHP upload_max_filesize). */
    public const VIDEO_MAX_MB = 50;

    /** Video file extensions the Property Video uploader accepts. */
    public const VIDEO_EXTENSIONS = ['mp4', 'webm', 'mov'];

    /**
     * SCRUM-122 - check a Property Video upload (type=video on the wizard
     * upload endpoints). Returns the error message, or null when it's fine.
     */
    public static function videoUploadError(\Illuminate\Http\Request $request): ?string
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'file.0' => 'required|file|mimes:' . implode(',', self::VIDEO_EXTENSIONS) . '|max:' . (self::VIDEO_MAX_MB * 1024),
        ], [], ['file.0' => __('video')]);

        return $validator->fails() ? $validator->getMessageBag()->first() : null;
    }

    /** Upload a checked Property Video through the media library; [error, data] like RvMedia::handleUpload(). */
    public static function storeVideo(\Illuminate\Http\Request $request, ?string $folder): array
    {
        // Already checked by videoUploadError() - skip RvMedia's sitewide
        // mime list, which doesn't include webm / mov.
        return \RvMedia::handleUpload(Arr::first((array) $request->file('file')), 0, $folder, true);
    }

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

    /**
     * SCRUM-119 - save Step 1 "Property Information" (the old Basics and
     * Location & Details steps in one): basics, the typed-in location, the
     * map pin, the type's Step 1 details and facilities.
     *
     * Details collected on the Documents & Media step (plot approval) are
     * kept as they are - see PropertySchema::mergeStep().
     */
    public function saveInformation(Property $property, array $data, SaveFacilitiesService $saveFacilitiesService): Property
    {
        $this->fillBasics($property, $data);

        $code = PropertySchema::codeForProperty($property);
        $details = PropertySchema::mergeStep(
            $code,
            $property->details ?: [],
            (array) Arr::get($data, 'details', []),
            Arr::get($data, 'details_area_unit') ?: 'ft2',
            PropertySchema::STEP_INFORMATION
        );
        $property->details = $details ?: null;

        $property->latitude = Arr::get($data, 'latitude');
        $property->longitude = Arr::get($data, 'longitude');
        $this->applyTypedLocation($property, $details);

        // After the location and details, so every placeholder can be filled.
        $this->applyDescription($property, $data);

        $property->save();

        $saveFacilitiesService->execute($property, Arr::get($data, 'facilities', []));

        return $this->markStepComplete($property, 1);
    }

    /**
     * The location is free text now. `location` becomes the composed address
     * (narrowest part first), and country/state/city ids are set wherever the
     * typed name matches a known location, so city search, Similar Listings
     * and city labels keep working. Anything unmatched is left null.
     */
    public function applyTypedLocation(Property $property, array $details): void
    {
        $parts = array_map(fn ($key) => trim((string) ($details[$key] ?? '')), [
            'loc_street', 'loc_sub_sector', 'loc_sector', 'loc_project',
            'loc_city', 'loc_district', 'loc_province', 'loc_country',
        ]);
        $property->location = mb_substr(implode(', ', array_unique(array_filter($parts))), 0, 255) ?: null;

        // There is no separate Ad Title any more - the title is the location
        // without province/country ("Street 5, Sector C, DHA Phase 6, Lahore").
        $title = $this->composeTitle($details, PropertySchema::codeForProperty($property));
        if ($title === '' && $property->category_id) {
            $title = (string) optional($property->category)->name;
        }
        if ($title !== '') {
            $property->name = $title;
        }

        $country = $this->matchByName(Country::query(), $details['loc_country'] ?? null);
        $state = $this->matchByName(
            State::query()->when($country, fn ($query) => $query->where('country_id', $country->id)),
            $details['loc_province'] ?? null
        );
        $city = $this->matchByName(
            City::query()
                ->when($state, fn ($query) => $query->where('state_id', $state->id))
                ->when(! $state && $country, fn ($query) => $query->where('country_id', $country->id)),
            $details['loc_city'] ?? null
        );

        $property->country_id = $country ? $country->id : ($city ? $city->country_id : null);
        $property->state_id = $state ? $state->id : ($city ? $city->state_id : null);
        $property->city_id = $city ? $city->id : null;
        // Areas are too fine-grained to match reliably from free text.
        $property->city_area_id = null;
    }

    /**
     * The listing title: the type's number first ("Plot No 123", "Unit No 12",
     * or a building / unit name as typed - TypeSchemas::TITLE_NUMBER_FIELDS),
     * then the typed location, narrowest part first, down to the city/district
     * (province and country are left out).
     */
    public function composeTitle(array $details, ?string $code = null): string
    {
        $parts = [];

        $numberKey = TypeSchemas::titleNumberField($code);
        $number = $numberKey ? trim((string) ($details[$numberKey] ?? '')) : '';
        if ($number !== '') {
            $parts[] = self::titleNumber($number, $code);
        }

        foreach (['loc_street', 'loc_sub_sector', 'loc_sector', 'loc_project', 'loc_city', 'loc_district'] as $key) {
            $part = trim((string) ($details[$key] ?? ''));
            if ($part !== '' && ! in_array(mb_strtolower($part), array_map('mb_strtolower', $parts), true)) {
                $parts[] = $part;
            }
        }

        return trim(mb_substr(implode(', ', $parts), 0, 120), ' ,');
    }

    /** "123" -> "Plot No 123" (or Unit / Office / Apartment No); names are used as typed. */
    public static function titleNumber(string $number, ?string $code): string
    {
        // A bare number or short code ("123", "12-B", "45/2", "12A"), not a name.
        if (! preg_match('/^(?=.*\d)[0-9A-Za-z][0-9A-Za-z\-\/]{0,11}$/', $number)) {
            return $number;
        }

        $word = match ($code) {
            'COMMERCIAL_UNIT' => 'Unit No',
            'OFFICE' => 'Office No',
            'APARTMENT', 'APARTMENT_BUILDING_UNIT' => 'Apartment No',
            default => 'Plot No',
        };

        return $word . ' ' . $number;
    }

    protected function matchByName($query, ?string $name)
    {
        $name = trim((string) $name);

        if ($name === '') {
            return null;
        }

        return $query->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])->first();
    }

    /**
     * Save the "Documents & Media" step (sub-step 2).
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

        // SCRUM-122 - Property Video, only for the types that collect it.
        if (TypeSchemas::usesVideos(PropertySchema::codeForProperty($property))) {
            $videos = array_values(array_filter((array) Arr::get($data, 'videos', []), fn ($url) => is_string($url) && $url !== ''));
            $property->videos = $videos ? json_encode($videos) : null;
        }

        // Auto-renew is hidden from the wizard for now (see
        // steps/media.blade.php). Not written here while it's hidden -
        // otherwise every save would switch it off for listings that already
        // have it. Restore together with the checkbox and its validation rule.
        // $property->auto_renew = (bool) Arr::get($data, 'auto_renew', false);

        // SCRUM-119 - details collected on this step (plot approval status);
        // Step 1's details are kept as they are.
        if (array_key_exists('details', $data)) {
            $details = PropertySchema::mergeStep(
                PropertySchema::codeForProperty($property),
                $property->details ?: [],
                (array) $data['details'],
                'ft2',
                PropertySchema::STEP_DOCUMENTS
            );
            $property->details = $details ?: null;
        }
        $property->never_expired = (bool) Arr::get($data, 'never_expired', false);

        // "Feature this listing" is hidden from the wizard for now (see
        // steps/media.blade.php) - restore together with the checkbox, its
        // validation rule and the admin-only filter in
        // PropertyWizardController::saveMedia().
        // if (array_key_exists('is_featured', $data)) {
        //     $property->is_featured = (bool) $data['is_featured'];
        // }

        // Moderation status is deliberately not set from this step - see
        // PropertyWizardController::updateModerationStatus().

        return $this->markStepComplete($property, 2);
    }

    /**
     * Reached the Review sub-step (nothing to persist beyond the cursor).
     */
    public function markReviewReached(Property $property): Property
    {
        return $this->markStepComplete($property, 3);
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
        $property->wizard_step = 4;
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
