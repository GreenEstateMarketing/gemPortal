{{--
    The re_properties.square input + its unit select (Area / Plot Area).
    Stored in sq ft; shown in the visitor's area unit and converted live by
    initAreaUnitSync in property-wizard.js when the unit changes.

    Expects: $p (property). Optional: $label, $required (default true).
--}}
@php
    $displayToAsciiAreaUnit = ['ft²' => 'ft2', 'm²' => 'm2', 'marla' => 'marla', 'yards' => 'yards', 'kanal' => 'kanal'];
    $currentDisplayUnit = area_unit();
    $selectedAreaUnit = old('area_units', $displayToAsciiAreaUnit[$currentDisplayUnit] ?? 'ft2');
    $squareValue = old('square', $p->square ? getDefaultAreaByUnit($p->square, $currentDisplayUnit) : $p->square);
    // "How many sq ft is 1 of this unit", matching getSqFeet().
    $areaUnitToSqFtFactor = [
        'ft2' => 1,
        'm2' => setting('real_estate_square_meter_to_sq_ft'),
        'marla' => setting('real_estate_marla_to_square_ft'),
        'yards' => setting('real_estate_yards_to_sq_ft'),
        'kanal' => setting('real_estate_kanal_to_sq_ft'),
    ];
    $areaUnitLabels = ['ft2' => 'Sq.ft', 'm2' => 'Sq.m', 'marla' => 'Marla', 'yards' => 'Sq.yards', 'kanal' => 'Kanal'];
@endphp
<div class="wizard-field">
    <label class="{{ ($required ?? true) ? 'required' : '' }}" for="wizard-square">{{ __($label ?? 'Area') }}</label>
    <div class="wizard-input-group">
        <input type="number" step="0.01" min="0" class="wizard-input" data-field="square" id="wizard-square" value="{{ $squareValue }}" placeholder="{{ __('Enter :label', ['label' => __($label ?? 'Area')]) }}">
        <select class="wizard-select wizard-select--unit" data-field="area_units" id="wizard-area-units" data-area-factors="{{ json_encode($areaUnitToSqFtFactor) }}" data-previous-unit="{{ $selectedAreaUnit }}">
            @foreach ($areaUnitLabels as $unitCode => $unitLabel)
                <option value="{{ $unitCode }}" {{ $selectedAreaUnit === $unitCode ? 'selected' : '' }}>{{ __($unitLabel) }}</option>
            @endforeach
        </select>
    </div>
    <div class="wizard-error" data-error-for="square"></div>
</div>
