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
    $selectedType = in_array(request('type'), ['sale', 'rent', 'sold'], true) ? request('type') : '';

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
    // A boundary drawn on the map (?boundary=lat,lng|...) replaces the
    // typed location - the box just says "Custom Boundary" (see
    // properties-map.js, which draws the shape back on load).
    $boundary = is_string(request('boundary')) ? (string) request('boundary') : '';

    if ($locationValue === '' && $boundary === '' && ! request()->hasAny(['location', 'city_id', 'keyword'])) {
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

    // Shared with the home page search card (theme functions.php), so a
    // search started there arrives here with the same options selected.
    $priceOptions = gem_search_price_options();
    $bedOptions = gem_search_room_options('bed');
    $bathOptions = gem_search_room_options('bath');

    // Home-page search fields this bar doesn't show (yet) - passed through.
    // category_id lives in the Filters modal (properties/filters-modal).
    $passThrough = ['city_id', 'floor', 'min_unit', 'max_unit', 'selected-unit'];
@endphp

<section class="properties-search">
    <div class="properties-search__inner">
        <form id="properties-search-form" class="properties-search__bar" action="{{ route('public.properties') }}" method="GET" role="search">
            <label class="properties-search__location">
                <svg class="properties-search__pin" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5z"/></svg>
                <span class="sr-only">{{ __('Location') }}</span>
                <input type="text" name="location" id="properties-search-location"
                    value="{{ $boundary !== '' ? __('Custom Boundary') : $locationValue }}"
                    placeholder="{{ __('City, Neighborhood, Address or MLS Number') }}" autocomplete="off"
                    data-boundary-label="{{ __('Custom Boundary') }}"
                    role="combobox" aria-autocomplete="list" aria-expanded="false"
                    aria-controls="properties-location-suggestions"
                    @if ($boundary !== '') class="is-boundary" disabled @endif>
                {{-- Typing suggestions - filled by properties-map.js from public.ajax.location-suggestions. --}}
                <ul class="properties-search__suggest" id="properties-location-suggestions" role="listbox" hidden
                    aria-label="{{ __('Location suggestions') }}"
                    data-url="{{ route('public.ajax.location-suggestions') }}"
                    data-label-cities="{{ __('Cities') }}"
                    data-label-areas="{{ __('Neighbourhoods') }}"
                    data-label-addresses="{{ __('Addresses') }}"
                    data-label-listings="{{ __('Listings') }}"
                    data-label-listing="{{ __('Listing #:number') }}"
                    data-label-count="{{ __(':count listings') }}"
                    data-label-count-one="{{ __('1 listing') }}"
                    data-label-empty="{{ __('No matching places') }}"
                    data-label-history="{{ __('Recent searches') }}"
                    data-label-history-clear="{{ __('Clear all') }}"
                    data-label-history-remove="{{ __('Remove from history') }}"></ul>
                <button type="button" class="properties-search__clear" id="properties-boundary-clear"
                    aria-label="{{ __('Clear location') }}" @if ($boundary === '' && trim($locationValue) === '') hidden @endif>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                </button>
                <input type="hidden" name="boundary" id="properties-boundary-input" value="{{ $boundary }}">
            </label>

            <div class="properties-search__controls">
                <label class="properties-search__select">
                    <span class="sr-only">{{ __('Transaction Type') }}</span>
                    <select name="type">
                        <option value="">{{ __('Transaction Type') }}</option>
                        <option value="sale" @selected($selectedType === 'sale')>{{ __('For Sale') }}</option>
                        <option value="rent" @selected($selectedType === 'rent')>{{ __('For Rent') }}</option>
                        <option value="sold" @selected($selectedType === 'sold')>{{ __('Sold') }}</option>
                    </select>
                </label>

                <label class="properties-search__select">
                    <span class="sr-only">{{ __('Min Price') }}</span>
                    <select name="min_price">
                        <option value="">{{ __('Min Price') }}</option>
                        @foreach ($priceOptions as $step => $label)
                            <option value="{{ $step }}" @selected((string) request('min_price') === (string) $step)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="properties-search__select">
                    <span class="sr-only">{{ __('Max Price') }}</span>
                    <select name="max_price">
                        <option value="">{{ __('Max Price') }}</option>
                        @foreach ($priceOptions as $step => $label)
                            <option value="{{ $step }}" @selected((string) request('max_price') === (string) $step)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="properties-search__select">
                    <span class="sr-only">{{ __('Beds') }}</span>
                    <select name="bedroom">
                        <option value="">{{ __('Beds') }}</option>
                        @foreach ($bedOptions as $value => $label)
                            <option value="{{ $value }}" @selected((string) request('bedroom') === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="properties-search__select">
                    <span class="sr-only">{{ __('Baths') }}</span>
                    <select name="bathroom">
                        <option value="">{{ __('Baths') }}</option>
                        @foreach ($bathOptions as $value => $label)
                            <option value="{{ $value }}" @selected((string) request('bathroom') === (string) $value)>{{ $label }}</option>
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
                    <span class="properties-search__filters-badge" id="properties-filters-badge" hidden></span>
                </button>
            </div>

            @foreach ($passThrough as $field)
                @if (filled($searchInput[$field] ?? null) && ! is_array($searchInput[$field]) && ! ($boundary !== '' && $field === 'city_id'))
                    <input type="hidden" name="{{ $field }}" value="{{ $searchInput[$field] }}" data-passthrough="{{ $field }}">
                @endif
            @endforeach
            @foreach ($boundary !== '' ? [] : (array) request('keyword', []) as $areaId)
                @if (is_scalar($areaId) && ctype_digit((string) $areaId))
                    <input type="hidden" name="keyword[]" value="{{ $areaId }}" data-passthrough="keyword">
                @endif
            @endforeach
        </form>
    </div>
</section>

{!! Theme::partial('properties/filters-modal') !!}
