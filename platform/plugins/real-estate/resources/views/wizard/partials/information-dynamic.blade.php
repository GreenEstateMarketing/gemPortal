{{--
    SCRUM-119 - the parts of Step 1 (Property Information) that depend on the
    chosen sub-category. Rendered on page load and again by the details-form
    endpoint when the sub-category changes (property-wizard.js swaps them in
    place, keeping values for fields both forms share).

    Expects: $part ('basic' | 'specs' | 'sections'), $code (category code or null),
             $p (property), $details (stored details), $detailsAreaUnit.

    Step 1 follows the mockups: 'basic' (Property Status) sits above the
    Location block, 'specs' (the specifications + any `lead` sections) right
    after it, then Description and the map, then 'sections' (the rest).
--}}
@php
    $stepSections = \Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::stepSections($code);
    $basicSections = array_filter($stepSections, fn ($section) => $section['slot'] === 'basic');
    $specsSection = collect($stepSections)->first(fn ($section) => $section['slot'] === 'specs');
    $leadSections = array_filter($stepSections, fn ($section) => ! $section['slot'] && $section['lead']);
    $otherSections = array_filter($stepSections, fn ($section) => ! $section['slot'] && ! $section['lead']);
    $sectionHasArea = fn ($section) => collect($section['fields'])->contains('type', 'area');
    // The "Enter areas below in" unit select goes with the first part that
    // has area inputs (SCRUM-123: a Commercial Building's specs carry
    // Covered Area); there is only ever one.
    $specsHasArea = ($specsSection && $sectionHasArea($specsSection)) || collect($leadSections)->contains($sectionHasArea);
    // Group headings (SCRUM-123) print when the group changes, counting
    // through the parts in page order: basic, specs + lead, the rest.
    $groupBefore = [
        'specs' => collect($basicSections)->last()['group'] ?? null,
    ];
    $groupBefore['sections'] = collect($leadSections)->last()['group'] ?? ($specsSection['group'] ?? $groupBefore['specs']);
@endphp

@php
    // The details area fields are typed in the unit chosen next to Plot Area
    // / Area (square-input.blade.php) - there's no second unit select; this
    // hidden field mirrors that select (initAreaUnitSync) so the details are
    // still converted to sq ft from the right unit on save.
    $renderAreaUnit = function () use ($detailsAreaUnit) {
        return '<input type="hidden" data-field="details_area_unit" value="' . e($detailsAreaUnit) . '">';
    };
@endphp

@php
    $renderSections = function (array $sections, ?string $currentGroup) use ($details, $detailsAreaUnit, $p) {
        $html = '';
        foreach ($sections as $slug => $section) {
            if ($section['group'] && $section['group'] !== $currentGroup) {
                $html .= '<h2 class="wizard-group-title">' . e(__($section['group'])) . '</h2>';
            }
            $currentGroup = $section['group'];
            $html .= '<div class="wizard-block" data-section="' . e($slug) . '">'
                . '<h3 class="wizard-block__title">' . e(__($section['label'])) . '</h3>'
                . view('plugins/real-estate::wizard.partials.details-fields', [
                    'fields' => $section['fields'],
                    'details' => $details,
                    'areaUnit' => $detailsAreaUnit,
                    'subheadings' => $section['subheadings'],
                    'property' => $p,
                ])->render()
                . '</div>';
        }

        return $html;
    };
@endphp

@if ($part === 'price')
    {{-- The fixed Demand Price spot, for types whose schema doesn't place
         the `price` field itself (no mockup form / no sub-category yet). --}}
    @unless (collect($stepSections)->contains(fn ($section) => isset($section['fields']['price'])))
        <div class="wizard-field-grid">
            @include('plugins/real-estate::wizard.partials.price-fields', ['property' => $p])
        </div>
    @endunless
@elseif ($part === 'basic')
    @php $currentGroup = null; @endphp
    @foreach ($basicSections as $slug => $section)
        @if ($section['group'] && $section['group'] !== $currentGroup)
            <h2 class="wizard-group-title">{{ __($section['group']) }}</h2>
        @endif
        @php $currentGroup = $section['group']; @endphp
        <div class="wizard-block" data-section="{{ $slug }}">
            @include('plugins/real-estate::wizard.partials.details-fields', [
                'fields' => $section['fields'],
                'details' => $details,
                'areaUnit' => $detailsAreaUnit,
                'subheadings' => $section['subheadings'],
                'property' => $p,
            ])
        </div>
    @endforeach
@elseif ($part === 'specs')
    @if ($specsSection)
        @if ($specsSection['group'] && $specsSection['group'] !== $groupBefore['specs'])
            <h2 class="wizard-group-title">{{ __($specsSection['group']) }}</h2>
        @endif
        @if ($specsHasArea)
            {!! $renderAreaUnit() !!}
        @endif
        @include('plugins/real-estate::wizard.partials.details-fields', [
            'fields' => $specsSection['fields'],
            'details' => $details,
            'areaUnit' => $detailsAreaUnit,
            'subheadings' => $specsSection['subheadings'],
            'property' => $p,
        ])
        {!! $renderSections($leadSections, $specsSection['group']) !!}
    @else
        @php
            // Non-plot types keep the Step 1 measurement columns they had before SCRUM-119.
            $isIndustrialCategory = $code === 'INDUSTRIAL';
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
        <div class="wizard-field-grid">
            @include('plugins/real-estate::wizard.partials.square-input', ['p' => $p, 'label' => 'Area', 'areaUnit' => $detailsAreaUnit])

            <div class="wizard-field">
                <label>{{ __('Built In') }} <span class="wizard-hint">({{ __('optional') }})</span></label>
                <input type="text" class="wizard-input" data-field="built_in" value="{{ $p->built_in }}" placeholder="{{ __('e.g. 2019') }}">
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

            @if ($isIndustrialCategory)
                <div class="wizard-field" data-industry-type-field>
                    <label class="required">{{ __('Industry Type') }}</label>
                    <select class="wizard-select" data-field="industry_type">
                        <option value="">{{ __('Select an industry') }}</option>
                        @foreach ($industryTypeOptions as $industryTypeOption)
                            <option value="{{ $industryTypeOption }}" {{ $selectedIndustryType == $industryTypeOption ? 'selected' : '' }}>{{ $industryTypeOption }}</option>
                        @endforeach
                    </select>
                    <div class="wizard-error" data-error-for="industry_type"></div>
                </div>
            @endif
        </div>
    @endif
@else
    @php
        $hasAreaFields = ! $specsHasArea && collect($otherSections)->contains($sectionHasArea);
    @endphp

    @if ($hasAreaFields)
        {!! $renderAreaUnit() !!}
    @endif

    {!! $renderSections($otherSections, $groupBefore['sections']) !!}
@endif
