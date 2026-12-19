{{--
    SCRUM-119 - Step 1 "Property Information": what is being listed (type,
    category, title, project, description), the free-text location, the
    type's specifications, price, the map and the type's details. Replaces
    the old Basics & Price + Location & Details steps.
--}}
@php
    use Botble\RealEstate\Supports\PropertyAttributes\PropertySchema;
    use Botble\RealEstate\Supports\PropertyAttributes\TypeSchemas;

    $p = $property;
    $isLocked = $isLocked ?? false;

    $effectiveType = $p->type ?: 'sale';
    $typeFlag = $effectiveType === 'rent' ? 'for_rent' : 'for_sale';

    $currentCategory = $categories->firstWhere('id', $p->category_id);

    // SCRUM-116 - a listing still in a retired category (Room, Upper/Lower
    // Portion - now draft) must not be silently moved: pre-select its parent
    // only and ask the user to pick a sub-category.
    $retiredCategory = ($p->category_id && ! $currentCategory)
        ? \Botble\RealEstate\Models\Category::find($p->category_id)
        : null;
    if ($retiredCategory && (int) $retiredCategory->parent_id !== 0) {
        $currentCategory = $categories->firstWhere('id', $retiredCategory->parent_id);
    }
    $currentParentId = $currentCategory
        ? ((int) $currentCategory->parent_id === 0 ? $currentCategory->id : $currentCategory->parent_id)
        : null;

    // SCRUM-119 - only the wizard's groups (Plots for now) are offered, plus
    // whatever group this listing is already in so it never loses its category.
    $wizardParentIds = $categories->where('parent_id', 0)
        ->filter(fn ($c) => in_array($c->code, TypeSchemas::WIZARD_GROUPS, true) || $c->id == $currentParentId)
        ->pluck('id')
        ->all();
    $wizardCategories = $categories->filter(fn ($c) => in_array((int) $c->parent_id === 0 ? $c->id : (int) $c->parent_id, $wizardParentIds));

    // Only categories tied to the active Listing Type - except the
    // listing's own saved category/parent.
    $topCategories = $wizardCategories->where('parent_id', 0)
        ->filter(fn ($c) => $c->{$typeFlag} || $c->id == $currentParentId)
        ->values();

    $selectedParentId = null;
    $selectedSubId = null;

    if ($currentCategory) {
        if ((int) $currentCategory->parent_id === 0) {
            $selectedParentId = $currentCategory->id;
        } else {
            $selectedParentId = $currentCategory->parent_id;
            $selectedSubId = $currentCategory->id;
        }
    } else {
        $selectedParentId = optional($topCategories->first())->id;
    }

    $subcategories = $selectedParentId
        ? $wizardCategories->where('parent_id', $selectedParentId)
            ->filter(fn ($c) => $c->{$typeFlag} || $c->id == $selectedSubId)
            ->values()
        : collect();

    if (! $selectedSubId && $subcategories->isNotEmpty() && ! $retiredCategory) {
        $selectedSubId = $subcategories->first()->id;
    }

    $effectiveCategoryId = $retiredCategory ? null : ($selectedSubId ?: $selectedParentId);
    $effectiveCategory = $categories->firstWhere('id', $effectiveCategoryId);
    $categoryNameValue = optional($effectiveCategory)->name;
    $code = $effectiveCategory && in_array($effectiveCategory->code, TypeSchemas::codes(), true) ? $effectiveCategory->code : null;

    $details = $p->details ?: [];

    // A brand new listing starts from wherever the visitor is (GeoIpService);
    // the site's bare "couldn't tell" fallback isn't worth pre-filling.
    if (! $p->exists && ! $details) {
        $visitor = session('visitor_location', []);
        if (($visitor['source'] ?? 'default') !== 'default') {
            $details['loc_country'] = $visitor['country_name'] ?? null;
            $details['loc_city'] = $visitor['city_name'] ?? null;
            if (! empty($visitor['state_id'])) {
                $details['loc_province'] = optional(\Botble\Location\Models\State::find($visitor['state_id']))->name;
            }
            $details = array_filter($details);
        }
    }

    // Area inputs start in the visitor's area unit (same default as Plot Area).
    $detailsAreaUnit = ['ft²' => 'ft2', 'm²' => 'm2', 'marla' => 'marla', 'yards' => 'yards', 'kanal' => 'kanal'][area_unit()] ?? 'ft2';

    // Currency: PKR / USD (the ticket's choice), plus the listing's own if it has another.
    $selectedCurrencyId = old('currency_id', $p->currency_id ?: optional($currencies->firstWhere('is_default', 1))->id);
    $currencyChoices = $currencies->filter(fn ($c) => in_array(strtoupper($c->title), ['PKR', 'USD'], true) || $c->id == $selectedCurrencyId)->values();

    $showFacilities = ! $code || TypeSchemas::usesFacilities($code);
    $selectedFacilities = $p->exists ? $p->facilities->map(function ($facility) {
        return ['id' => $facility->id, 'distance' => $facility->pivot->distance];
    })->all() : [];

    $categoryTree = $wizardCategories->map(function ($c) {
        return ['id' => $c->id, 'name' => $c->name, 'code' => $c->code, 'parent_id' => (int) $c->parent_id, 'for_sale' => (bool) $c->for_sale, 'for_rent' => (bool) $c->for_rent];
    })->values();
@endphp

<div class="wizard-panel">
    <h2 class="wizard-panel__heading">{{ __('Property Information') }}</h2>
    <p class="wizard-panel__description">{{ __('Enter location, property specifications, price and building details.') }}</p>

    <form {{ $isLocked ? '' : 'data-step-form' }} data-collect-facilities data-printable action="{{ $stepUrls['information'] }}" method="post"
          data-category-tree="{{ $categoryTree->toJson() }}"
          data-details-form-url="{{ $stepUrls['details_form'] ?? '' }}">
        <fieldset {{ $isLocked ? 'disabled' : '' }} style="border:0; padding:0; margin:0;">
        <div class="wizard-field-grid">
            <div class="wizard-field wizard-field--span2">
                <label class="required">{{ __('Listing Type') }}</label>
                <div class="wizard-toggle-group" data-type-toggle>
                    <button type="button" class="wizard-toggle-btn {{ $effectiveType == 'sale' ? 'wizard-toggle-btn--active' : '' }}" data-type-value="sale">
                        <i class="fas fa-tag"></i> {{ __('For Sale') }}
                    </button>
                    <button type="button" class="wizard-toggle-btn {{ $effectiveType == 'rent' ? 'wizard-toggle-btn--active' : '' }}" data-type-value="rent">
                        <i class="fas fa-key"></i> {{ __('For Rent') }}
                    </button>
                </div>
                <input type="hidden" data-field="type" id="wizard-type" value="{{ $effectiveType }}">
                <div class="wizard-error" data-error-for="type"></div>
            </div>

            <div class="wizard-field wizard-field--span2">
                <label class="required">{{ __('Category') }}</label>
                <div class="wizard-chip-row" data-category-row data-empty-label="{{ __('No property types are available for rent yet.') }}">
                    @forelse ($topCategories as $category)
                        <button type="button" class="wizard-chip-btn {{ $selectedParentId == $category->id ? 'wizard-chip-btn--active' : '' }}" data-category-option="{{ $category->id }}">{{ $category->name }}</button>
                    @empty
                        <span class="wizard-hint">{{ __('No property types are available for rent yet.') }}</span>
                    @endforelse
                </div>
            </div>

            <div class="wizard-field wizard-field--span2">
                <label>{{ __('Sub-category') }}</label>
                <div class="wizard-chip-row" data-subcategory-row data-empty-label="{{ __('This category has no sub-categories') }}">
                    @foreach ($subcategories as $subcategory)
                        <button type="button" class="wizard-chip-btn {{ $selectedSubId == $subcategory->id ? 'wizard-chip-btn--active' : '' }}" data-subcategory-option="{{ $subcategory->id }}">{{ $subcategory->name }}</button>
                    @endforeach
                </div>
                @if ($retiredCategory)
                    <div class="wizard-notice wizard-notice--warning" style="margin-top:8px;">
                        {{ __('":category" is no longer offered as a property type. Please choose the type that best matches this listing.', ['category' => $retiredCategory->name]) }}
                    </div>
                @endif
                <div class="wizard-error" data-error-for="category_id"></div>
            </div>

            <input type="hidden" data-field="category_id" id="wizard-category-id" value="{{ $effectiveCategoryId }}">
            <input type="hidden" id="wizard-category-name" value="{{ $categoryNameValue }}">

            <div class="wizard-field wizard-field--span2">
                <label class="required">{{ __('Ad Title') }} <span class="wizard-hint">({{ __('be clear and specific - this is the first thing buyers see') }})</span></label>
                <input type="text" class="wizard-input" data-field="name" value="{{ $p->name === 'Untitled draft' ? '' : $p->name }}" placeholder="{{ __('e.g. 10 Marla Residential Plot in DHA Phase 6') }}">
                <div class="wizard-error" data-error-for="name"></div>
            </div>

            <div class="wizard-field wizard-field--span2">
                <label>{{ __('Project') }} <span class="wizard-hint">({{ __('optional') }})</span></label>
                <select class="wizard-select" data-field="project_id">
                    <option value="">{{ __('No project - standalone listing') }}</option>
                    @foreach ($projects as $project)
                        <option value="{{ $project->id }}" {{ ($p->project_id == $project->id) ? 'selected' : '' }}>{{ $project->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="wizard-field wizard-field--span2">
                <label>{{ __('Description') }}</label>
                <textarea class="wizard-textarea" data-field="description" id="wizard-description" data-preview-url="{{ $stepUrls['description_preview'] ?? '' }}" data-description-custom="{{ $p->description_custom ? '1' : '0' }}" data-description-editable="{{ ($descriptionEditable ?? false) ? '1' : '0' }}" {{ ($descriptionEditable ?? false) ? '' : 'readonly' }} placeholder="{{ __('Generated automatically from the details you enter below.') }}">{{ $p->description }}</textarea>
                <span class="wizard-hint">{{ ($descriptionEditable ?? false) ? __('Generated from the template for this property type - feel free to edit it. Clear it to go back to the generated text.') : __('Generated from the template for this property type as you fill in the form.') }}</span>
                <input type="hidden" data-field="description_edited" id="wizard-description-edited" value="{{ $p->description_custom ? '1' : '0' }}">
            </div>
        </div>

        <div class="wizard-block">
            <h3 class="wizard-block__title">{{ __('Location') }}</h3>
            <div data-location-fields>
                @include('plugins/real-estate::wizard.partials.details-fields', ['fields' => PropertySchema::locationFields(), 'details' => $details, 'areaUnit' => $detailsAreaUnit])
            </div>
            <div class="wizard-error" data-error-for="location"></div>
        </div>

        <div class="wizard-block" data-info-specs>
            @include('plugins/real-estate::wizard.partials.information-dynamic', ['part' => 'specs', 'code' => $code, 'p' => $p, 'details' => $details, 'detailsAreaUnit' => $detailsAreaUnit])
        </div>

        <div class="wizard-field-grid">
            <div class="wizard-field">
                <label class="required" for="wizard-price">{{ __('Demand Price') }}</label>
                <input type="number" step="0.01" min="0" class="wizard-input" id="wizard-price" data-field="price" value="{{ $p->price }}" placeholder="{{ __('Enter demand price') }}">
                <div class="wizard-error" data-error-for="price"></div>
            </div>

            <div class="wizard-field" data-rent-only-field style="{{ $effectiveType == 'rent' ? '' : 'display:none;' }}">
                <label>{{ __('Price Unit') }} <span class="wizard-hint">({{ __('optional') }})</span></label>
                <input type="text" class="wizard-input" data-field="price_unit" value="{{ $p->price_unit }}" placeholder="{{ __('e.g. /month') }}">
            </div>

            <div class="wizard-field wizard-field--span2">
                <div class="wizard-pill-group wizard-pill-group--plain">
                    @foreach ($currencyChoices as $currency)
                        <label class="wizard-pill wizard-pill--plain">
                            <input type="radio" name="wizard-currency" data-field="currency_id" value="{{ $currency->id }}" {{ $selectedCurrencyId == $currency->id ? 'checked' : '' }}>
                            <span>{{ strtoupper($currency->title) }}</span>
                        </label>
                    @endforeach
                </div>
                <div class="wizard-error" data-error-for="currency_id"></div>
            </div>
        </div>

        <div class="wizard-block">
            <div class="wizard-map-notice" id="wizard-map-notice" style="display:none;"></div>
            <div id="wizard-map" class="wizard-map" style="{{ $isLocked ? 'pointer-events:none; opacity:0.7;' : '' }}"></div>
            <span class="wizard-hint">{{ __('The map follows the location you type. Drag the pin or click the map to set the exact spot.') }}</span>
            <input type="hidden" data-field="latitude" id="wizard-latitude" value="{{ $p->latitude }}">
            <input type="hidden" data-field="longitude" id="wizard-longitude" value="{{ $p->longitude }}">
            <div class="wizard-error" data-error-for="latitude"></div>
        </div>

        <div data-info-sections>
            @include('plugins/real-estate::wizard.partials.information-dynamic', ['part' => 'sections', 'code' => $code, 'p' => $p, 'details' => $details, 'detailsAreaUnit' => $detailsAreaUnit])
        </div>

        <div class="wizard-block" data-facilities-block style="{{ $showFacilities ? '' : 'display:none;' }}">
            <h3 class="wizard-block__title">{{ __('Nearby Facilities') }}</h3>
            <p class="wizard-hint" style="margin-bottom:14px;">
                {{ __('Add any facilities near this property and how far away they are. Matching facilities are found automatically once a location is set.') }}
            </p>
            <button type="button" class="wizard-btn wizard-btn--ghost" id="wizard-facility-refresh" style="margin-bottom:14px;">
                <i class="fas fa-sync-alt"></i> {{ __('Refresh nearby facilities') }}
            </button>
            <div data-facility-rows data-facility-options="{{ $facilities->map(function ($option) {
                    return [
                        'id' => $option->id,
                        'name' => $option->name,
                        'googlePlaceType' => $option->google_place_type,
                        'googlePlaceKeyword' => $option->google_place_keyword,
                        'googlePlaceRadius' => $option->google_place_radius,
                    ];
                })->toJson() }}">
                @foreach ($selectedFacilities as $facility)
                    <div class="wizard-facility-row" data-facility-row>
                        <select class="wizard-select" data-facility-id>
                            <option value="">{{ __('Select facility') }}</option>
                            @foreach ($facilities as $option)
                                <option value="{{ $option->id }}" {{ ($facility['id'] == $option->id) ? 'selected' : '' }}>{{ $option->name }}</option>
                            @endforeach
                        </select>
                        <input type="text" class="wizard-input" data-facility-distance value="{{ $facility['distance'] }}" placeholder="{{ __('e.g. 2km') }}">
                        <button type="button" class="wizard-btn wizard-btn--danger" data-facility-remove>{{ __('Remove') }}</button>
                    </div>
                @endforeach
            </div>
            <button type="button" class="wizard-btn wizard-btn--ghost" data-facility-add>
                <i class="fas fa-plus"></i> {{ __('Add Nearby Facility') }}
            </button>
        </div>
        </fieldset>

        @include('plugins/real-estate::wizard.partials.step-actions', ['previousUrl' => null, 'nextUrl' => $showBaseUrl . '?step=2'])
    </form>
</div>

@include('plugins/real-estate::wizard.partials.information-map-script')
