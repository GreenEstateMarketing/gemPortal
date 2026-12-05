{{--
    SCRUM-116 - inputs for one property-details section, generated from
    PropertySchema. Every input posts as details.<key> (see collectFormData in
    property-wizard.js); yes/no attributes are grouped as a checkbox grid
    after the other inputs.

    Expects: $fields (key => definition), $details (stored values), $areaUnit (ascii code).
--}}
@php
    $boolFields = array_filter($fields, fn ($d) => $d['type'] === 'bool');
    $valueFields = array_diff_key($fields, $boolFields);
@endphp

@if ($valueFields)
    <div class="wizard-field-grid">
        @foreach ($valueFields as $key => $definition)
            @php
                $value = \Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::inputValue($details, $key, $definition, $areaUnit);
                $fieldName = 'details.' . $key;
                $wide = in_array($definition['type'], ['textarea', 'multiselect'], true);
            @endphp
            <div class="wizard-field {{ $wide ? 'wizard-field--span2' : '' }}">
                <label for="wizard-details-{{ $key }}">
                    {{ __($definition['label']) }}
                    @if ($definition['type'] === 'area')
                        <span class="wizard-hint" data-details-area-unit-label>({{ \Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::AREA_INPUT_UNITS[$areaUnit] ?? $areaUnit }})</span>
                    @elseif ($definition['type'] === 'length')
                        <span class="wizard-hint">({{ __('ft') }})</span>
                    @elseif (! empty($definition['suffix']))
                        <span class="wizard-hint">({{ __($definition['suffix']) }})</span>
                    @endif
                </label>

                @switch($definition['type'])
                    @case('select')
                        <select class="wizard-select" id="wizard-details-{{ $key }}" data-field="{{ $fieldName }}">
                            <option value="">{{ __('Select') }}</option>
                            @foreach (\Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::options($definition) as $optionValue => $optionLabel)
                                <option value="{{ $optionValue }}" {{ (string) $value === (string) $optionValue ? 'selected' : '' }}>{{ __($optionLabel) }}</option>
                            @endforeach
                        </select>
                        @break

                    @case('multiselect')
                        <div class="wizard-checkbox-grid">
                            @foreach (\Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::options($definition) as $optionValue => $optionLabel)
                                <label class="wizard-checkbox">
                                    <input type="checkbox" data-field="{{ $fieldName }}" data-multiple="true" value="{{ $optionValue }}" {{ in_array($optionValue, (array) $value, true) ? 'checked' : '' }}>
                                    {{ __($optionLabel) }}
                                </label>
                            @endforeach
                        </div>
                        @break

                    @case('textarea')
                        <textarea class="wizard-textarea" id="wizard-details-{{ $key }}" data-field="{{ $fieldName }}" rows="3" maxlength="{{ $definition['max'] ?? 1000 }}">{{ $value }}</textarea>
                        @break

                    @case('date')
                        <input type="date" class="wizard-input" id="wizard-details-{{ $key }}" data-field="{{ $fieldName }}" value="{{ $value }}">
                        @break

                    @case('url')
                        <input type="url" class="wizard-input" id="wizard-details-{{ $key }}" data-field="{{ $fieldName }}" value="{{ $value }}" placeholder="https://" maxlength="{{ $definition['max'] ?? 500 }}">
                        @break

                    @case('text')
                        <input type="text" class="wizard-input" id="wizard-details-{{ $key }}" data-field="{{ $fieldName }}" value="{{ $value }}" maxlength="{{ $definition['max'] ?? 255 }}">
                        @break

                    @default
                        {{-- int / year / decimal / money / area / length --}}
                        <input type="number" class="wizard-input" id="wizard-details-{{ $key }}" data-field="{{ $fieldName }}" value="{{ $value }}" min="{{ $definition['type'] === 'year' ? 1800 : 0 }}"
                               step="{{ in_array($definition['type'], ['int', 'year'], true) ? 1 : '0.01' }}"
                               @if ($definition['type'] === 'area') data-details-area @endif
                               @if ($definition['type'] === 'year') placeholder="{{ __('e.g. 2019') }}" @endif>
                @endswitch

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
