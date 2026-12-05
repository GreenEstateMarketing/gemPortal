@php
    $p = $property;

    // The visitor's area unit (area_unit(): their app_area_unit cookie, else
    // the admin default - see Property::square_text) uses ft²/m² unicode
    // symbols; the wizard's own <select> uses plain ft2/m2 since that's
    // what getSqFeet() expects. Auto-select whichever one matches rather
    // than always defaulting to the first option.
    $displayToAsciiAreaUnit = ['ft²' => 'ft2', 'm²' => 'm2', 'marla' => 'marla', 'yards' => 'yards', 'kanal' => 'kanal'];
    $currentDisplayUnit = area_unit();
    $selectedAreaUnit = old('area_units', $displayToAsciiAreaUnit[$currentDisplayUnit] ?? 'ft2');

    // Property::square is always stored in sq ft (see PropertySubmissionService::saveBasics());
    // convert it to match whichever unit is pre-selected above rather than
    // showing the raw sq-ft number next to a different unit label.
    $squareValue = old('square', $p->square ? getDefaultAreaByUnit($p->square, $currentDisplayUnit) : $p->square);

    // Conversion factors for the JS live-recompute below, keyed the same
    // way as the <select>'s option values - each is "how many sq ft is 1 of
    // this unit" (ft2's is trivially 1), matching getSqFeet()'s own factors
    // so the round trip stays consistent with what actually gets saved.
    $areaUnitToSqFtFactor = [
        'ft2' => 1,
        'm2' => setting('real_estate_square_meter_to_sq_ft'),
        'marla' => setting('real_estate_marla_to_square_ft'),
        'yards' => setting('real_estate_yards_to_sq_ft'),
        'kanal' => setting('real_estate_kanal_to_sq_ft'),
    ];

    // Same idea for currency - default to whichever one is flagged
    // is_default rather than leaving the dropdown on its blank placeholder
    // (which the browser then silently submits as an empty currency_id).
    $selectedCurrencyId = old('currency_id', $p->currency_id ?: optional($currencies->firstWhere('is_default', 1))->id);

    $effectiveType = $p->type ?: 'sale';
    $typeFlag = $effectiveType === 'rent' ? 'for_rent' : 'for_sale';

    $currentCategory = $categories->firstWhere('id', $p->category_id);

    // SCRUM-116 - a listing still in a retired category (Room, Upper/Lower
    // Portion - now draft, so not in the published list above) must not be
    // silently moved to some other category on save: pre-select its parent
    // only, leave the sub-category empty and ask the user to pick one.
    $retiredCategory = ($p->category_id && ! $currentCategory)
        ? \Botble\RealEstate\Models\Category::find($p->category_id)
        : null;
    if ($retiredCategory && (int) $retiredCategory->parent_id !== 0) {
        $currentCategory = $categories->firstWhere('id', $retiredCategory->parent_id);
    }
    $currentParentId = $currentCategory
        ? ((int) $currentCategory->parent_id === 0 ? $currentCategory->id : $currentCategory->parent_id)
        : null;

    // Only offer categories tied to the active Listing Type - except the
    // property's own already-saved category/parent (if any), which keeps
    // showing even if it no longer matches (e.g. an admin unchecked its
    // for_sale/for_rent flag after this property was created), so an
    // existing listing never appears to have silently lost its category.
    $topCategories = $categories->where('parent_id', 0)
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
        // Nothing chosen yet (brand new draft) - default to the first
        // category and its first sub-category rather than leaving it empty.
        $selectedParentId = optional($topCategories->first())->id;
    }

    $subcategories = $selectedParentId
        ? $categories->where('parent_id', $selectedParentId)
            ->filter(fn ($c) => $c->{$typeFlag} || $c->id == $selectedSubId)
            ->values()
        : collect();

    if (! $selectedSubId && $subcategories->isNotEmpty() && ! $retiredCategory) {
        $selectedSubId = $subcategories->first()->id;
    }

    $effectiveCategoryId = $retiredCategory ? null : ($selectedSubId ?: $selectedParentId);
    $categoryNameValue = optional($categories->firstWhere('id', $effectiveCategoryId))->name;

    // "Industry Type" only applies to the Commercial > Industrial category -
    // matched by its stable code (SCRUM-116), not its name or id.
    $isIndustrialCategory = optional($categories->firstWhere('id', $effectiveCategoryId))->code === 'INDUSTRIAL';
    $industryTypeOptions = [
        'Agriculture & Farming', 'Automotive & Transportation', 'Banking & Finance',
        'Construction & Engineering', 'Education & Training', 'Energy & Power',
        'Entertainment & Media', 'Fashion & Apparel', 'Food & Beverage',
        'Healthcare & Medical', 'Hospitality & Tourism', 'Information Technology (IT)',
        'Manufacturing & Production', 'Real Estate & Property', 'Retail & Wholesale',
        'Telecommunications', 'Logistics & Supply Chain', 'Legal Services',
        'Marketing & Advertising', 'E-commerce', 'Beauty & Personal Care',
        'Sports & Fitness', 'Chemicals & Pharmaceuticals', 'Mining & Minerals',
        'Oil & Gas', 'Environmental Services', 'Government & Public Administration',
        'Security & Defense', 'Architecture & Interior Design', 'Consulting & Professional Services',
        'Human Resources & Recruitment', 'Insurance', 'Textile & Garments',
        'Printing & Publishing', 'Electronics & Electrical', 'Furniture & Home Decor',
        'Travel & Transportation', 'Non-Profit & NGO', 'Research & Development',
        'Marine & Shipping', 'Aviation & Aerospace', 'Event Management',
        'Digital Services', 'Renewable Energy', 'Waste Management & Recycling',
        'Water Supply & Sanitation', 'Beauty Salon & Spa', 'Photography & Videography',
        'Home Improvement & Maintenance',
    ];
    $selectedIndustryType = old('industry_type', $p->industry_type);
@endphp

<div class="wizard-panel">
    <h2 class="wizard-panel__heading">{{ __('Basics & Price') }}</h2>
    <p class="wizard-panel__description">{{ __('Tell us what you are listing and how much it costs.') }}</p>

    <form {{ ($isLocked ?? false) ? '' : 'data-step-form' }} action="{{ $stepUrls['basics'] }}" method="post" data-category-tree="{{ $categories->map(function ($c) { return ['id' => $c->id, 'name' => $c->name, 'code' => $c->code, 'parent_id' => (int) $c->parent_id, 'for_sale' => (bool) $c->for_sale, 'for_rent' => (bool) $c->for_rent]; })->toJson() }}">
        <fieldset {{ ($isLocked ?? false) ? 'disabled' : '' }} style="border:0; padding:0; margin:0;">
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
                <div class="wizard-chip-row" data-category-row>
                    @foreach ($topCategories as $category)
                        <button type="button" class="wizard-chip-btn {{ $selectedParentId == $category->id ? 'wizard-chip-btn--active' : '' }}" data-category-option="{{ $category->id }}">{{ $category->name }}</button>
                    @endforeach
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
                <input type="text" class="wizard-input" data-field="name" value="{{ $p->name === 'Untitled draft' ? '' : $p->name }}" placeholder="{{ __('e.g. Modern 3 Bedroom Apartment in Downtown') }}">
                <div class="wizard-error" data-error-for="name"></div>
            </div>

            <div class="wizard-field">
                <label>{{ __('Project') }} <span class="wizard-hint">({{ __('optional') }})</span></label>
                <select class="wizard-select" data-field="project_id">
                    <option value="">{{ __('No project - standalone listing') }}</option>
                    @foreach ($projects as $project)
                        <option value="{{ $project->id }}" {{ ($p->project_id == $project->id) ? 'selected' : '' }}>{{ $project->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="wizard-field">
                <label>{{ __('Built In') }} <span class="wizard-hint">({{ __('optional') }})</span></label>
                <input type="text" class="wizard-input" data-field="built_in" value="{{ $p->built_in }}" placeholder="{{ __('e.g. 2019') }}">
            </div>

            <div class="wizard-field wizard-field--span2">
                <label>{{ __('Description') }}</label>
                <textarea class="wizard-textarea" data-field="description" id="wizard-description" data-preview-url="{{ $stepUrls['description_preview'] ?? '' }}" data-description-custom="{{ $p->description_custom ? '1' : '0' }}" data-description-editable="{{ ($descriptionEditable ?? false) ? '1' : '0' }}" {{ ($descriptionEditable ?? false) ? '' : 'readonly' }} placeholder="{{ ($descriptionEditable ?? false) ? __('Select a category above to generate a description automatically - you can then edit it.') : __('Select a category above to generate a description automatically.') }}">{{ $p->description }}</textarea>
                <span class="wizard-hint">{{ ($descriptionEditable ?? false) ? __('Generated from the template for this property type - feel free to edit it. Clear it to go back to the generated text.') : __('Generated from the template for this property type. Details from the next step are added when you save it.') }}</span>
                <input type="hidden" data-field="description_edited" id="wizard-description-edited" value="{{ $p->description_custom ? '1' : '0' }}">
            </div>

            <div class="wizard-field">
                <label class="required">{{ __('Price') }}</label>
                <div class="wizard-input-group">
                    <input type="number" step="0.01" min="0" class="wizard-input" data-field="price" value="{{ $p->price }}" placeholder="{{ __('e.g. 150000') }}">
                    <select class="wizard-select" data-field="currency_id" style="max-width: 110px;">
                        <option value="">{{ __('Currency') }}</option>
                        @foreach ($currencies as $currency)
                            <option value="{{ $currency->id }}" {{ $selectedCurrencyId == $currency->id ? 'selected' : '' }}>{{ $currency->symbol ?: $currency->title }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="wizard-error" data-error-for="price"></div>
            </div>

            <div class="wizard-field" data-rent-only-field style="{{ $effectiveType == 'rent' ? '' : 'display:none;' }}">
                <label>{{ __('Price Unit') }} <span class="wizard-hint">({{ __('optional') }})</span></label>
                <input type="text" class="wizard-input" data-field="price_unit" value="{{ $p->price_unit }}" placeholder="{{ __('e.g. /month') }}">
            </div>

            <div class="wizard-field">
                <label class="required">{{ __('Area') }}</label>
                <div class="wizard-input-group">
                    <input type="number" step="0.01" min="0" class="wizard-input" data-field="square" id="wizard-square" value="{{ $squareValue }}" placeholder="{{ __('e.g. 1200') }}">
                    <select class="wizard-select" data-field="area_units" id="wizard-area-units" style="max-width: 110px;" data-area-factors="{{ json_encode($areaUnitToSqFtFactor) }}" data-previous-unit="{{ $selectedAreaUnit }}">
                        <option value="ft2" {{ $selectedAreaUnit === 'ft2' ? 'selected' : '' }}>{{ __('sq ft') }}</option>
                        <option value="m2" {{ $selectedAreaUnit === 'm2' ? 'selected' : '' }}>{{ __('sq m') }}</option>
                        <option value="marla" {{ $selectedAreaUnit === 'marla' ? 'selected' : '' }}>{{ __('marla') }}</option>
                        <option value="yards" {{ $selectedAreaUnit === 'yards' ? 'selected' : '' }}>{{ __('yards') }}</option>
                        <option value="kanal" {{ $selectedAreaUnit === 'kanal' ? 'selected' : '' }}>{{ __('kanal') }}</option>
                    </select>
                </div>
                <div class="wizard-error" data-error-for="square"></div>
            </div>

            <div class="wizard-field">
                <label>{{ __('Bedrooms') }}</label>
                <input type="number" min="0" class="wizard-input" data-field="number_bedroom" id="wizard-number-bedroom" value="{{ $p->number_bedroom }}" placeholder="{{ __('e.g. 3') }}">
            </div>

            <div class="wizard-field">
                <label>{{ __('Bathrooms') }}</label>
                <input type="number" min="0" class="wizard-input" data-field="number_bathroom" id="wizard-number-bathroom" value="{{ $p->number_bathroom }}" placeholder="{{ __('e.g. 2') }}">
            </div>

            <div class="wizard-field">
                <label>{{ __('Floors') }}</label>
                <input type="number" min="0" class="wizard-input" data-field="number_floor" id="wizard-number-floor" value="{{ $p->number_floor }}" placeholder="{{ __('e.g. 1') }}">
            </div>

            <div class="wizard-field" data-industry-type-field style="{{ $isIndustrialCategory ? '' : 'display:none;' }}">
                <label class="required">{{ __('Industry Type') }}</label>
                <select class="wizard-select" data-field="industry_type">
                    <option value="">{{ __('Select an industry') }}</option>
                    @foreach ($industryTypeOptions as $industryTypeOption)
                        <option value="{{ $industryTypeOption }}" {{ $selectedIndustryType == $industryTypeOption ? 'selected' : '' }}>{{ $industryTypeOption }}</option>
                    @endforeach
                </select>
                <div class="wizard-error" data-error-for="industry_type"></div>
            </div>
        </div>
        </fieldset>

        <div class="wizard-panel__actions">
            <span></span>
            @if ($isLocked ?? false)
                <a href="{{ $showBaseUrl }}?step=2" class="wizard-btn wizard-btn--primary">
                    {{ __('Next') }} <i class="fas fa-arrow-right"></i>
                </a>
            @else
                <button type="submit" class="wizard-btn wizard-btn--primary" data-step-submit data-loading-text="{{ __('Saving...') }}">
                    {{ __('Save & Continue') }} <i class="fas fa-arrow-right"></i>
                </button>
            @endif
        </div>
    </form>
</div>
