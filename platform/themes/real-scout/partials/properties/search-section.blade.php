{{--
    /properties search bar (Green Properties redesign, phase 2).

    One-row bar: free-text location, Transaction Type, Min/Max Price,
    Beds, Baths, Search and a "Filters" button that opens an (for now
    empty) modal - the modal's contents come in a later phase.

    Submitted via AJAX by js/new-home-page/properties-map.js (same
    public.ajax.properties "mapsearch" endpoint as before) and also works
    as a plain GET to this page, which is how the home page's search hands
    over: its extra fields (area chips, category, area range, floor) are
    carried as hidden inputs below so those searches still apply here.

    Price presets are in the visitor's display currency - the backend's
    applyPriceRange() reads min_price/max_price in that currency too.
--}}
@php
    $searchInput = request()->input();
    $selectedType = in_array(request('type'), ['sale', 'rent'], true) ? request('type') : '';

    // Location box prefill: what the visitor typed, else the city the home
    // page search handed over (city_id stays as a hidden input until the
    // visitor edits this box - see properties-map.js).
    $locationValue = (string) request('location', '');
    if ($locationValue === '' && request('city_id')) {
        $locationValue = (string) \Illuminate\Support\Facades\DB::table('cities')
            ->where('id', (int) request('city_id'))
            ->value('name');
    }

    // Fresh visit with no location in the URL: start from the visitor's
    // detected city (session visitor_location, from browser/IP) - shown in
    // the box so it's clear what's being filtered, and clearing the box
    // searches all properties. Only when that city actually has listings,
    // so nobody lands on an empty page.
    if ($locationValue === '' && ! request()->hasAny(['location', 'city_id', 'keyword'])) {
        $visitorLocation = session('visitor_location', []);
        $visitorCityId = ($visitorLocation['source'] ?? 'default') !== 'default' ? ($visitorLocation['city_id'] ?? null) : null;

        if ($visitorCityId) {
            $hasListings = app(\Botble\RealEstate\Repositories\Interfaces\PropertyInterface::class)
                ->getPropertiesByMap(['city_id' => $visitorCityId], ['paginate' => ['per_page' => 1, 'current_paged' => 1]])
                ->total() > 0;

            if ($hasListings) {
                $locationValue = (string) \Illuminate\Support\Facades\DB::table('cities')->where('id', $visitorCityId)->value('name');
            }
        }
    }

    // Price steps in USD, converted to the visitor's currency and rounded
    // to two significant figures so they read as round numbers.
    $currency = function_exists('get_application_currency') ? get_application_currency() : null;
    $currencyTitle = $currency ? $currency->title : '';
    $rate = function_exists('get_current_exchange_rate') ? get_current_exchange_rate() : 1;
    $usdSteps = [100, 250, 500, 1000, 2500, 5000, 10000, 25000, 50000, 100000, 250000, 500000, 1000000, 2500000, 5000000];
    $priceSteps = [];
    foreach ($usdSteps as $usd) {
        $value = $usd * $rate;
        $magnitude = 10 ** max(0, (int) floor(log10($value)) - 1);
        $priceSteps[] = (int) (round($value / $magnitude) * $magnitude);
    }
    $priceSteps = array_values(array_unique($priceSteps));
    $compactPrice = function ($value) use ($currencyTitle) {
        foreach ([1e9 => 'B', 1e6 => 'M', 1e3 => 'K'] as $size => $suffix) {
            if ($value >= $size) {
                return trim($currencyTitle . ' ' . rtrim(rtrim(number_format($value / $size, 1), '0'), '.') . $suffix);
            }
        }

        return trim($currencyTitle . ' ' . number_format($value));
    };

    $roomOptions = ['1' => '1', '2' => '2', '3' => '3', '4' => '4', '5' => '5+'];

    // Home-page search fields this bar doesn't show (yet) - passed through.
    $passThrough = ['city_id', 'category_id', 'floor', 'min_unit', 'max_unit', 'selected-unit'];
@endphp

<section class="properties-search">
    <div class="properties-search__inner">
        <form id="properties-search-form" class="properties-search__bar" action="{{ route('public.properties') }}" method="GET" role="search">
            <label class="properties-search__location">
                <svg class="properties-search__pin" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5z"/></svg>
                <span class="sr-only">{{ __('Location') }}</span>
                <input type="text" name="location" id="properties-search-location" value="{{ $locationValue }}"
                    placeholder="{{ __('City, Neighborhood, Address or MLS Number') }}" autocomplete="off">
            </label>

            <div class="properties-search__controls">
                <label class="properties-search__select">
                    <span class="sr-only">{{ __('Transaction Type') }}</span>
                    <select name="type">
                        <option value="">{{ __('Transaction Type') }}</option>
                        <option value="sale" @selected($selectedType === 'sale')>{{ __('For Sale') }}</option>
                        <option value="rent" @selected($selectedType === 'rent')>{{ __('For Rent') }}</option>
                    </select>
                </label>

                <label class="properties-search__select">
                    <span class="sr-only">{{ __('Min Price') }}</span>
                    <select name="min_price">
                        <option value="">{{ __('Min Price') }}</option>
                        @foreach ($priceSteps as $step)
                            <option value="{{ $step }}" @selected((string) request('min_price') === (string) $step)>{{ $compactPrice($step) }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="properties-search__select">
                    <span class="sr-only">{{ __('Max Price') }}</span>
                    <select name="max_price">
                        <option value="">{{ __('Max Price') }}</option>
                        @foreach ($priceSteps as $step)
                            <option value="{{ $step }}" @selected((string) request('max_price') === (string) $step)>{{ $compactPrice($step) }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="properties-search__select">
                    <span class="sr-only">{{ __('Beds') }}</span>
                    <select name="bedroom">
                        <option value="">{{ __('Beds') }}</option>
                        @foreach ($roomOptions as $value => $label)
                            <option value="{{ $value }}" @selected((string) request('bedroom') === (string) $value)>{{ $label }} {{ (string) $value === '1' ? __('Bed') : __('Beds') }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="properties-search__select">
                    <span class="sr-only">{{ __('Baths') }}</span>
                    <select name="bathroom">
                        <option value="">{{ __('Baths') }}</option>
                        @foreach ($roomOptions as $value => $label)
                            <option value="{{ $value }}" @selected((string) request('bathroom') === (string) $value)>{{ $label }} {{ (string) $value === '1' ? __('Bath') : __('Baths') }}</option>
                        @endforeach
                    </select>
                </label>

                <button type="submit" class="properties-search__submit" aria-label="{{ __('Search') }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                </button>

                <button type="button" class="properties-search__filters" id="properties-filters-open"
                    aria-haspopup="dialog" aria-controls="properties-filters-modal">
                    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3 4h18l-7 8.5V19l-4 2v-8.5z"/></svg>
                    {{ __('Filters') }}
                </button>
            </div>

            @foreach ($passThrough as $field)
                @if (filled($searchInput[$field] ?? null) && ! is_array($searchInput[$field]))
                    <input type="hidden" name="{{ $field }}" value="{{ $searchInput[$field] }}" data-passthrough="{{ $field }}">
                @endif
            @endforeach
            @foreach ((array) request('keyword', []) as $areaId)
                @if (is_scalar($areaId) && ctype_digit((string) $areaId))
                    <input type="hidden" name="keyword[]" value="{{ $areaId }}" data-passthrough="keyword">
                @endif
            @endforeach
        </form>
    </div>
</section>

{{-- Filters modal - intentionally empty for now (filled in a later phase). --}}
<div class="properties-filters-modal" id="properties-filters-modal" hidden>
    <div class="properties-filters-modal__overlay" data-filters-close></div>
    <div class="properties-filters-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="properties-filters-title" tabindex="-1">
        <div class="properties-filters-modal__header">
            <h2 class="properties-filters-modal__title" id="properties-filters-title">{{ __('Filters') }}</h2>
            <button type="button" class="properties-filters-modal__close" data-filters-close aria-label="{{ __('Close') }}">&times;</button>
        </div>
        <div class="properties-filters-modal__body"></div>
    </div>
</div>
