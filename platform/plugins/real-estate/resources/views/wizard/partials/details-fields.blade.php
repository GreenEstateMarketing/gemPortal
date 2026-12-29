{{--
    SCRUM-116 / SCRUM-119 - inputs for one property-details section, generated
    from PropertySchema. Every input posts as details.<key> (see collectFormData
    in property-wizard.js); yes/no attributes are grouped as a checkbox grid
    after the other inputs, except `inline` ones (shown beside the previous
    field's label, e.g. CAA next to Height of the Building). An inline bool with
    `fills` writes its text into that field's input while ticked (CAA ->
    "CAA (Civil Aviation Authority)"); see initInlineFills in property-wizard.js.

    Expects: $fields (key => definition), $details (stored values), $areaUnit (ascii code).
    Optional: $subheadings (field key => sub-header shown before it),
              $property (needed when the section holds the `square` column).
--}}
@php
    $subheadings = $subheadings ?? [];
    // A `yes_no` bool (SCRUM-122 Lift) is its own Yes / No pill field, in order.
    $isYesNo = fn ($d) => $d['type'] === 'bool' && ($d['display'] ?? null) === 'yes_no';
    $boolFields = array_filter($fields, fn ($d) => $d['type'] === 'bool' && empty($d['inline']) && ! $isYesNo($d));
    $valueFields = array_diff_key($fields, $boolFields);

    // Inline bools attach to the value field right before them.
    $inlineFor = [];
    $previousKey = null;
    foreach ($valueFields as $key => $definition) {
        if ($definition['type'] === 'bool' && ! $isYesNo($definition)) {
            if ($previousKey) {
                $inlineFor[$previousKey][$key] = $definition;
            }
            unset($valueFields[$key]);
            continue;
        }
        $previousKey = $key;
    }
@endphp

@if ($valueFields)
    <div class="wizard-field-grid">
        @foreach ($valueFields as $key => $definition)
            @if (isset($subheadings[$key]))
                <div class="wizard-subheading wizard-field--span2">{{ __($subheadings[$key]) }}</div>
            @endif

            @if ($definition['type'] === 'column')
                @if (($definition['display'] ?? null) === 'price' && isset($property))
                    @include('plugins/real-estate::wizard.partials.price-fields', ['property' => $property, 'definition' => $definition])
                @elseif (($definition['column'] ?? null) === 'square' && isset($property))
                    @include('plugins/real-estate::wizard.partials.square-input', ['p' => $property, 'areaUnit' => $areaUnit, 'label' => $definition['label']])
                @elseif (! empty($definition['choices']) && isset($property))
                    {{-- SCRUM-122 - a column picked from pills (House Bedrooms 1..5+). --}}
                    @php $columnValue = $property->getAttribute($definition['column']); @endphp
                    <div class="wizard-field" data-details-key="{{ $key }}">
                        <label>{{ __($definition['label']) }}</label>
                        <div class="wizard-pill-group" data-pill-single>
                            @foreach ($definition['choices'] as $choiceValue => $choiceLabel)
                                <label class="wizard-pill">
                                    <input type="radio" name="wizard-pill-{{ $key }}" data-field="{{ $definition['column'] }}" value="{{ $choiceValue }}" {{ $columnValue !== null && $columnValue !== '' && (int) $columnValue === (int) $choiceValue ? 'checked' : '' }}>
                                    <span>{{ __($choiceLabel) }}</span>
                                </label>
                            @endforeach
                        </div>
                        <div class="wizard-error" data-error-for="{{ $definition['column'] }}"></div>
                    </div>
                @elseif (! empty($definition['input']) && isset($property))
                    {{-- SCRUM-123 - a column typed in (Apartment Bedrooms / Bathrooms). --}}
                    <div class="wizard-field" data-details-key="{{ $key }}">
                        <label for="wizard-column-{{ $key }}">{{ __($definition['label']) }}</label>
                        <input type="number" min="0" step="1" class="wizard-input" id="wizard-column-{{ $key }}" data-field="{{ $definition['column'] }}"
                               value="{{ $property->getAttribute($definition['column']) }}" placeholder="{{ isset($definition['placeholder']) ? __($definition['placeholder']) : '' }}">
                        <div class="wizard-error" data-error-for="{{ $definition['column'] }}"></div>
                    </div>
                @endif
                @continue
            @endif

            @php
                $value = \Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::inputValue($details, $key, $definition, $areaUnit);
                $fieldName = 'details.' . $key;
                $pills = ($definition['display'] ?? null) === 'pills';
                $wide = ! $pills && in_array($definition['type'], ['textarea', 'multiselect'], true);
                $addon = $definition['addon'] ?? null;
                $placeholder = isset($definition['placeholder']) ? __($definition['placeholder']) : '';
                $fillText = null;
                $fillActive = false;
                foreach ($inlineFor[$key] ?? [] as $inlineKey => $inlineDefinition) {
                    if (! empty($inlineDefinition['fills'])) {
                        $fillText = __($inlineDefinition['fills']);
                        $fillActive = ! empty($details[$inlineKey]);
                    }
                }
            @endphp
            <div class="wizard-field {{ $wide || ! empty($definition['bare']) ? 'wizard-field--span2' : '' }}" data-details-key="{{ $key }}">
                <div class="wizard-field__label-row" @if (! empty($definition['bare'])) style="display:none;" @endif>
                    <label for="wizard-details-{{ $key }}" class="{{ ! empty($definition['required']) ? 'required' : '' }}">
                        {{ __($definition['label']) }}
                        @if (! $addon)
                            @if ($definition['type'] === 'area')
                                <span class="wizard-hint" data-details-area-unit-label>({{ __(\Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::AREA_INPUT_UNITS[$areaUnit] ?? $areaUnit) }})</span>
                            @elseif ($definition['type'] === 'length')
                                <span class="wizard-hint">({{ __('ft') }})</span>
                            @elseif (! empty($definition['suffix']))
                                <span class="wizard-hint">({{ __($definition['suffix']) }})</span>
                            @endif
                        @endif
                    </label>
                    @foreach ($inlineFor[$key] ?? [] as $inlineKey => $inlineDefinition)
                        <label class="wizard-pill wizard-pill--inline">
                            <input type="checkbox" data-field="details.{{ $inlineKey }}" value="1" {{ ! empty($details[$inlineKey]) ? 'checked' : '' }} @if (! empty($inlineDefinition['fills'])) data-inline-fills @endif>
                            <span>{{ __($inlineDefinition['label']) }}</span>
                        </label>
                    @endforeach
                </div>

                @if ($addon)
                    <div class="wizard-input-group">
                @endif

                @if ($isYesNo($definition))
                    <div class="wizard-pill-group" data-pill-single>
                        @foreach (['1' => 'Yes', '0' => 'No'] as $choiceValue => $choiceLabel)
                            <label class="wizard-pill">
                                <input type="radio" name="wizard-pill-{{ $key }}" data-field="{{ $fieldName }}" value="{{ $choiceValue }}" {{ (string) $choiceValue === '1' && ! empty($details[$key]) ? 'checked' : '' }}>
                                <span>{{ __($choiceLabel) }}</span>
                            </label>
                        @endforeach
                    </div>
                @elseif ($definition['type'] === 'int' && ! empty($definition['choices']))
                    <div class="wizard-pill-group" data-pill-single>
                        @foreach ($definition['choices'] as $choiceValue => $choiceLabel)
                            <label class="wizard-pill">
                                <input type="radio" name="wizard-pill-{{ $key }}" data-field="{{ $fieldName }}" value="{{ $choiceValue }}" {{ $value !== null && (int) $value === (int) $choiceValue ? 'checked' : '' }}>
                                <span>{{ __($choiceLabel) }}</span>
                            </label>
                        @endforeach
                    </div>
                @elseif ($definition['type'] === 'int' && ! empty($definition['none_option']))
                    {{-- SCRUM-122 - a count, or "No" (stored as 0); see initNoneToggles in property-wizard.js. --}}
                    @php $isNone = $value !== null && (int) $value === 0; @endphp
                    <div class="wizard-count-none" data-none-group>
                        <input type="number" class="wizard-input" id="wizard-details-{{ $key }}" data-field="{{ $fieldName }}" value="{{ $isNone ? '' : $value }}" min="0" step="1"
                               @if (isset($definition['max'])) max="{{ $definition['max'] }}" @endif
                               placeholder="{{ $placeholder }}" {{ $isNone ? 'readonly' : '' }} @if ($isNone) data-none-active @endif>
                        <label class="wizard-pill">
                            <input type="checkbox" data-none-toggle {{ $isNone ? 'checked' : '' }}>
                            <span>{{ __('No') }}</span>
                        </label>
                    </div>
                @else
                @switch($definition['type'])
                    @case('select')
                        @if ($pills)
                            <div class="wizard-pill-group" data-pill-single>
                                @foreach (\Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::options($definition) as $optionValue => $optionLabel)
                                    <label class="wizard-pill">
                                        <input type="radio" name="wizard-pill-{{ $key }}" data-field="{{ $fieldName }}" value="{{ $optionValue }}" {{ (string) $value === (string) $optionValue ? 'checked' : '' }}>
                                        <span>{{ __($optionLabel) }}</span>
                                    </label>
                                @endforeach
                            </div>
                        @else
                            <select class="wizard-select" id="wizard-details-{{ $key }}" data-field="{{ $fieldName }}">
                                <option value="">{{ __('Select :label', ['label' => __($definition['label'])]) }}</option>
                                @foreach (\Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::options($definition) as $optionValue => $optionLabel)
                                    <option value="{{ $optionValue }}" {{ (string) $value === (string) $optionValue ? 'selected' : '' }}>{{ __($optionLabel) }}</option>
                                @endforeach
                            </select>
                        @endif
                        @break

                    @case('multiselect')
                        <div class="{{ $pills ? 'wizard-pill-group' : 'wizard-checkbox-grid' }}">
                            @foreach (\Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::options($definition) as $optionValue => $optionLabel)
                                <label class="{{ $pills ? 'wizard-pill' : 'wizard-checkbox' }}">
                                    <input type="checkbox" data-field="{{ $fieldName }}" data-multiple="true" value="{{ $optionValue }}" {{ in_array($optionValue, (array) $value, true) ? 'checked' : '' }}>
                                    <span>{{ __($optionLabel) }}</span>
                                </label>
                            @endforeach
                        </div>
                        @break

                    @case('textarea')
                        <textarea class="wizard-textarea" id="wizard-details-{{ $key }}" data-field="{{ $fieldName }}" rows="3" maxlength="{{ $definition['max'] ?? 1000 }}" placeholder="{{ $placeholder }}">{{ $value }}</textarea>
                        @break

                    @case('date')
                        <input type="date" class="wizard-input" id="wizard-details-{{ $key }}" data-field="{{ $fieldName }}" value="{{ $value }}">
                        @break

                    @case('url')
                        <input type="url" class="wizard-input" id="wizard-details-{{ $key }}" data-field="{{ $fieldName }}" value="{{ $value }}" placeholder="https://" maxlength="{{ $definition['max'] ?? 500 }}">
                        @break

                    @case('text')
                        <input type="text" class="wizard-input" id="wizard-details-{{ $key }}" data-field="{{ $fieldName }}" value="{{ $value }}" maxlength="{{ $definition['max'] ?? 255 }}" placeholder="{{ $placeholder }}">
                        @break

                    @default
                        {{-- int / year / decimal / money / area / length --}}
                        @if ($fillActive)
                            <input type="text" class="wizard-input" id="wizard-details-{{ $key }}" data-field="{{ $fieldName }}" value="{{ $fillText }}" data-fill-text="{{ $fillText }}">
                            @break
                        @endif
                        <input type="number" class="wizard-input" id="wizard-details-{{ $key }}" data-field="{{ $fieldName }}" value="{{ $value }}" min="{{ $definition['type'] === 'year' ? 1800 : 0 }}"
                               step="{{ in_array($definition['type'], ['int', 'year'], true) ? 1 : '0.01' }}"
                               @if (isset($definition['max']) && $definition['type'] !== 'text') max="{{ $definition['max'] }}" @endif
                               @if ($definition['type'] === 'area') data-details-area @endif
                               @if ($fillText) data-fill-text="{{ $fillText }}" @endif
                               placeholder="{{ $definition['type'] === 'year' ? __('e.g. 2019') : $placeholder }}">
                @endswitch
                @endif

                @if ($addon)
                        <span class="wizard-input-addon">{{ __($addon) }}</span>
                    </div>
                @endif


                <div class="wizard-error" data-error-for="{{ $fieldName }}"></div>
            </div>
        @endforeach
    </div>
@endif

@if ($boolFields)
    <div class="wizard-checkbox-grid" @if ($valueFields) style="margin-top:20px;" @endif>
        @foreach ($boolFields as $key => $definition)
            <label class="wizard-checkbox">
                <input type="checkbox" data-field="details.{{ $key }}" value="1" {{ ! empty($details[$key]) ? 'checked' : '' }}>
                {{ __($definition['label']) }}
            </label>
        @endforeach
    </div>
@endif
