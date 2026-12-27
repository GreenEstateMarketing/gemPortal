{{--
    /properties advanced Filters modal ("Advanced Search Filters" spec).

    What it shows comes from SearchFilters (plugins/real-estate/.../PropertyAttributes):
      - a property-type picker (All + the offered groups and their subcategory chips, from OfferedCategories)
        writing the search's category_id,
      - the common filters (always; Property Status only for the
        types that record them),
      - the picked subcategory's own filters (every type's section is rendered
        here and hidden; js/new-home-page/properties-map.js shows the right one).

    Every field carries form="properties-search-form", so it's part of the
    search form: it goes into the AJAX search and the address bar (f[...]),
    and is prefilled from the request on reload.
--}}
@use('Botble\RealEstate\Supports\PropertyAttributes\PropertySchema')
@use('Botble\RealEstate\Supports\PropertyAttributes\SearchFilters')
@php
    $f = (array) request('f', []);
    $value = fn (string $name) => is_scalar($f[$name] ?? null) ? (string) $f[$name] : '';
    $formId = 'properties-search-form';

    // SCRUM-122 - the property types the site offers (OfferedCategories):
    // group code => [category, sub-category code => category].
    $offeredGroups = [];
    foreach (\Botble\RealEstate\Supports\OfferedCategories::tree() as $offeredGroup) {
        $offeredGroups[$offeredGroup->code] = [
            'category' => $offeredGroup,
            'children' => collect($offeredGroup->children)->keyBy('code')->all(),
        ];
    }
    $categories = collect(\Botble\RealEstate\Supports\OfferedCategories::flat())->keyBy('code');
    $offeredCodes = collect($offeredGroups)->flatMap(fn ($group) => array_keys($group['children']))->values()->all();

    $selectedCategoryId = (int) request('category_id');
    $selectedCode = optional($categories->firstWhere('id', $selectedCategoryId))->code;

    // Which group tab starts active: the picked group, or the group of the picked subcategory.
    $activeGroup = '';
    foreach ($offeredGroups as $group => $groupData) {
        if ($selectedCode === $group || isset($groupData['children'][$selectedCode])) {
            $activeGroup = $group;
        }
    }

    // Types that record a details-backed common filter (for showing/hiding it).
    $commonCodes = [];
    foreach (array_keys(SearchFilters::COMMON) as $key) {
        $commonCodes[$key] = array_values(array_filter(
            $offeredCodes,
            fn ($code) => isset(PropertySchema::inputFields($code)[$key])
        ));
    }

    $areaUnit = array_key_exists($value('area_unit'), PropertySchema::AREA_INPUT_UNITS) ? $value('area_unit') : 'marla';
    $areaUnits = array_map(fn ($label) => __($label), area_unit_labels());
@endphp

<div class="properties-filters-modal" id="properties-filters-modal" hidden>
    <div class="properties-filters-modal__overlay" data-filters-close></div>
    <div class="properties-filters-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="properties-filters-title" tabindex="-1">
        <div class="properties-filters-modal__header">
            <h2 class="properties-filters-modal__title" id="properties-filters-title">{{ __('Filters') }}</h2>
            <button type="button" class="properties-filters-modal__close" data-filters-close aria-label="{{ __('Close') }}">&times;</button>
        </div>

        <div class="properties-filters-modal__body">
            <input type="hidden" name="category_id" form="{{ $formId }}" id="properties-filter-category" value="{{ $selectedCategoryId ?: '' }}">

            {{-- Property type --}}
            <section class="pf-group">
                <h3 class="pf-group__title">{{ __('Property Type') }}</h3>
                <div class="pf-tabs" role="tablist">
                    <button type="button" class="pf-tab{{ $activeGroup === '' ? ' is-active' : '' }}" data-group="" role="tab"
                        aria-selected="{{ $activeGroup === '' ? 'true' : 'false' }}">{{ __('All') }}</button>
                    @foreach ($offeredGroups as $group => $groupData)
                        <button type="button" class="pf-tab{{ $activeGroup === $group ? ' is-active' : '' }}" role="tab"
                            data-group="{{ $group }}" data-category-id="{{ $groupData['category']->id }}"
                            aria-selected="{{ $activeGroup === $group ? 'true' : 'false' }}">{{ __($groupData['category']->name) }}</button>
                    @endforeach
                </div>

                @foreach ($offeredGroups as $group => $groupData)
                    <div class="pf-chips" data-group-chips="{{ $group }}" @if ($activeGroup !== $group) hidden @endif>
                        <button type="button" class="pf-chip{{ $selectedCode === $group ? ' is-active' : '' }}"
                            data-category-id="{{ $groupData['category']->id }}" data-code="{{ $group }}">{{ __('All :type', ['type' => __($groupData['category']->name)]) }}</button>
                        @foreach ($groupData['children'] as $code => $child)
                            <button type="button" class="pf-chip{{ $selectedCode === $code ? ' is-active' : '' }}"
                                data-category-id="{{ $child->id }}" data-code="{{ $code }}">{{ __($child->name) }}</button>
                        @endforeach
                    </div>
                @endforeach
            </section>

            {{-- Common filters --}}
            <section class="pf-group">
                <h3 class="pf-group__title">{{ __('General') }}</h3>
                <div class="pf-grid">
                    <label class="pf-field">
                        <span class="pf-field__label">{{ __('Listed Since') }}</span>
                        <select name="f[listed_since]" form="{{ $formId }}">
                            <option value="">{{ __('Any time') }}</option>
                            @foreach (SearchFilters::LISTED_SINCE as $days => $label)
                                <option value="{{ $days }}" @selected($value('listed_since') === (string) $days)>{{ __($label) }}</option>
                            @endforeach
                        </select>
                    </label>

                    @foreach (['construction_status'] as $key)
                        <label class="pf-field" data-common-codes="{{ implode(',', $commonCodes[$key]) }}">
                            <span class="pf-field__label">{{ __(SearchFilters::COMMON[$key][1]) }}</span>
                            <select name="f[{{ $key }}]" form="{{ $formId }}">
                                <option value="">{{ __('Any') }}</option>
                                @foreach (SearchFilters::optionsOf($key) as $option => $label)
                                    <option value="{{ $option }}" @selected($value($key) === (string) $option)>{{ __($label) }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach

                    <label class="pf-field pf-field--wide">
                        <span class="pf-field__label">{{ __('Keywords') }}</span>
                        <input type="text" name="f[keywords]" form="{{ $formId }}" value="{{ $value('keywords') }}" maxlength="100"
                            placeholder="{{ __('e.g. corner, furnished, near park') }}">
                    </label>
                </div>
            </section>

            {{-- Area unit, shared by every area range below --}}
            <div class="pf-unit" id="properties-filter-unit" @if (! $selectedCode || ! SearchFilters::forCode($selectedCode)) hidden @endif>
                <label>
                    <span class="pf-field__label">{{ __('Area unit') }}</span>
                    <select name="f[area_unit]" form="{{ $formId }}">
                        @foreach ($areaUnits as $unit => $label)
                            <option value="{{ $unit }}" @selected($areaUnit === $unit)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>

            {{-- Per-subcategory filters --}}
            @foreach (array_intersect_key(SearchFilters::byCode(), array_flip($offeredCodes)) as $code => $filters)
                @continue(! isset($categories[$code]))
                @php
                    // Only the picked type's section is filled in and enabled;
                    // the others are disabled so they're never submitted
                    // (several types share keys such as corner_plot).
                    $active = $selectedCode === $code;
                    $typeValue = fn (string $name) => $active ? $value($name) : '';
                @endphp
                <section class="pf-group pf-type" data-type-code="{{ $code }}" @if (! $active) hidden @endif>
                    <h3 class="pf-group__title">{{ __(':type Filters', ['type' => __($categories[$code]->name)]) }}</h3>
                    <div class="pf-grid">
                        @foreach ($filters as $key => $spec)
                            @php
                                $label = __(SearchFilters::labelOf($key, $spec));
                                $type = SearchFilters::typeOf($key);
                                $isArea = $type === 'area';
                                $suffix = match ($type) {
                                    'length' => __('ft'),
                                    'money' => get_application_currency()->title ?? '',
                                    'decimal' => $key === 'power_load' ? 'kW' : ($key === 'total_acres' ? __('acres') : ''),
                                    default => '',
                                };
                            @endphp

                            @switch($spec[0])
                                @case('range')
                                    <div class="pf-field">
                                        <span class="pf-field__label">{{ $label }}@if ($suffix) <small>({{ $suffix }})</small>@endif @if ($isArea) <small class="pf-unit-label"></small>@endif</span>
                                        <div class="pf-range">
                                            <input type="number" min="0" step="any" inputmode="decimal" name="f[{{ $key }}_min]" form="{{ $formId }}" @disabled(! $active)
                                                value="{{ $typeValue($key . '_min') }}" placeholder="{{ __('Min') }}" aria-label="{{ $label }} {{ __('Min') }}">
                                            <span class="pf-range__sep" aria-hidden="true">–</span>
                                            <input type="number" min="0" step="any" inputmode="decimal" name="f[{{ $key }}_max]" form="{{ $formId }}" @disabled(! $active)
                                                value="{{ $typeValue($key . '_max') }}" placeholder="{{ __('Max') }}" aria-label="{{ $label }} {{ __('Max') }}">
                                        </div>
                                    </div>
                                    @break

                                @case('min')
                                    <label class="pf-field">
                                        <span class="pf-field__label">{{ $label }}@if ($suffix) <small>({{ $suffix }})</small>@endif</span>
                                        <input type="number" min="0" step="any" inputmode="decimal" name="f[{{ $key }}_min]" form="{{ $formId }}" @disabled(! $active)
                                            value="{{ $typeValue($key . '_min') }}" placeholder="{{ __('At least') }}">
                                    </label>
                                    @break

                                @case('select')
                                    <label class="pf-field">
                                        <span class="pf-field__label">{{ $label }}</span>
                                        <select name="f[{{ $key }}]" form="{{ $formId }}" @disabled(! $active)>
                                            <option value="">{{ __('Any') }}</option>
                                            @foreach (SearchFilters::optionsOf($key) as $option => $optionLabel)
                                                <option value="{{ $option }}" @selected($typeValue($key) === (string) $option)>{{ __($optionLabel) }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    @break

                                @case('rooms')
                                    {{-- SCRUM-128 - Bedrooms / Bathrooms, same choices as the old search-bar dropdowns. --}}
                                    <label class="pf-field">
                                        <span class="pf-field__label">{{ $label }}</span>
                                        <select name="f[{{ $key }}]" form="{{ $formId }}" @disabled(! $active)>
                                            <option value="">{{ __('Any') }}</option>
                                            @foreach (gem_search_room_options($key === 'number_bathroom' ? 'bath' : 'bed') as $option => $optionLabel)
                                                <option value="{{ $option }}" @selected($typeValue($key) === (string) $option)>{{ $optionLabel }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    @break

                                @case('text')
                                    <label class="pf-field">
                                        <span class="pf-field__label">{{ $label }}</span>
                                        <input type="text" name="f[{{ $key }}]" form="{{ $formId }}" @disabled(! $active) value="{{ $typeValue($key) }}" maxlength="100"
                                            placeholder="{{ __('Contains...') }}">
                                    </label>
                                    @break

                                @case('bool')
                                    <label class="pf-check">
                                        <input type="checkbox" name="f[{{ $key }}]" value="1" form="{{ $formId }}" @disabled(! $active) @checked($typeValue($key) === '1')>
                                        <span>{{ $label }}</span>
                                    </label>
                                    @break
                            @endswitch
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>

        <div class="properties-filters-modal__footer">
            <button type="button" class="pf-reset" id="properties-filters-reset">{{ __('Reset') }}</button>
            <button type="button" class="pf-apply" id="properties-filters-apply"
                data-label="{{ __('Show :count properties') }}" data-label-one="{{ __('Show 1 property') }}"
                data-label-none="{{ __('No matching properties') }}">{{ __('Show properties') }}</button>
        </div>
    </div>
</div>
