{{--
    Demand Price + currency (+ the rent-only Price Unit), rendered by
    details-fields where the type's schema puts the `price` field - after Plot
    Direction for Plots, first in Price Details for House / Commercial - so
    Step 1 follows the mockups. Types with no form get the same partial in the
    fixed spot of steps/information.

    Expects: $property. Optional: $definition (the `price` field; its
    `currency_label` labels the currency pills, as House / Commercial do).
--}}
@php
    $currencies = \Illuminate\Support\Facades\Cache::remember('wizard_ref_currencies', now()->addMinutes(30), function () {
        return \Botble\RealEstate\Models\Currency::orderBy('order')->get(['id', 'title', 'symbol', 'is_default']);
    });
    // Currency: PKR / USD (the ticket's choice), plus the listing's own if it has another.
    $selectedCurrencyId = old('currency_id', $property->currency_id ?: optional($currencies->firstWhere('is_default', 1))->id);
    $currencyChoices = $currencies->filter(fn ($c) => in_array(strtoupper($c->title), ['PKR', 'USD'], true) || $c->id == $selectedCurrencyId)->values();
    $currencyLabel = $definition['currency_label'] ?? null;
    $isRent = ($property->type ?: 'sale') === 'rent';
@endphp

<div class="wizard-field" data-details-key="price">
    <label class="required" for="wizard-price">{{ __('Demand Price') }}</label>
    <input type="number" step="0.01" min="0" class="wizard-input" id="wizard-price" data-field="price" value="{{ $property->price }}" placeholder="{{ __('Enter demand price') }}">
    <div class="wizard-error" data-error-for="price"></div>
</div>

<div class="wizard-field {{ $currencyLabel ? '' : 'wizard-field--span2' }}">
    @if ($currencyLabel)
        <label>{{ __($currencyLabel) }}</label>
    @endif
    <div class="wizard-pill-group {{ $currencyLabel ? '' : 'wizard-pill-group--plain' }}">
        @foreach ($currencyChoices as $currency)
            <label class="wizard-pill {{ $currencyLabel ? '' : 'wizard-pill--plain' }}">
                <input type="radio" name="wizard-currency" data-field="currency_id" value="{{ $currency->id }}" {{ $selectedCurrencyId == $currency->id ? 'checked' : '' }}>
                <span>{{ strtoupper($currency->title) }}</span>
            </label>
        @endforeach
    </div>
    <div class="wizard-error" data-error-for="currency_id"></div>
</div>

<div class="wizard-field" data-rent-only-field style="{{ $isRent ? '' : 'display:none;' }}">
    <label>{{ __('Price Unit') }} <span class="wizard-hint">({{ __('optional') }})</span></label>
    <input type="text" class="wizard-input" data-field="price_unit" value="{{ $property->price_unit }}" placeholder="{{ __('e.g. /month') }}">
</div>
