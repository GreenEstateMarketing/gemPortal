{{--
    The re_properties.square input + its unit select (Area / Plot Area).
    Stored in sq ft; shown in the form's area unit. The select is the one
    area unit for the whole form: changing it only relabels (a typed 20
    stays 20), and also switches every details area field and the
    site-wide unit - see initAreaUnitSync in property-wizard.js.

    Expects: $p (property). Optional: $label, $required (default true),
    $areaUnit (ascii code, e.g. 'marla' - defaults to the visitor's unit).
--}}
@php
    $displayToAsciiAreaUnit = ['ft²' => 'ft2', 'm²' => 'm2', 'marla' => 'marla', 'yards' => 'yards'];
    $areaUnitLabels = area_unit_labels();
    $formAreaUnit = isset($areaUnit) && array_key_exists($areaUnit, $areaUnitLabels)
        ? $areaUnit
        : ($displayToAsciiAreaUnit[area_unit()] ?? 'ft2');
    $currentDisplayUnit = array_search($formAreaUnit, $displayToAsciiAreaUnit, true) ?: 'ft²';
    $selectedAreaUnit = old('area_units', $formAreaUnit);
    $squareValue = old('square', $p->square ? getDefaultAreaByUnit($p->square, $currentDisplayUnit) : $p->square);
    // Unit labels for the details area fields' "(unit)" hints, which follow this select.
    $detailsUnitLabels = collect(\Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::AREA_INPUT_UNITS)->map(fn ($unitLabel) => __($unitLabel));
@endphp
<div class="wizard-field">
    <label class="{{ ($required ?? true) ? 'required' : '' }}" for="wizard-square">{{ __($label ?? 'Area') }}</label>
    <div class="wizard-input-group">
        <input type="number" step="0.01" min="0" class="wizard-input" data-field="square" id="wizard-square" value="{{ $squareValue }}" placeholder="{{ __('Enter :label', ['label' => __($label ?? 'Area')]) }}">
        <select class="wizard-select wizard-select--unit" data-field="area_units" id="wizard-area-units" data-unit-labels="{{ json_encode($detailsUnitLabels, JSON_UNESCAPED_UNICODE) }}">
            @foreach ($areaUnitLabels as $unitCode => $unitLabel)
                <option value="{{ $unitCode }}" {{ $selectedAreaUnit === $unitCode ? 'selected' : '' }}>{{ __($unitLabel) }}</option>
            @endforeach
        </select>
    </div>
    <div class="wizard-error" data-error-for="square"></div>
</div>
