{{--
    /properties results: scrolling list of matching properties on the left,
    clustered map on the right (Green Properties redesign, phase 3).

    Both are filled client-side by js/new-home-page/properties-map.js from
    the same public.ajax.properties ("mapsearch") response. The divider
    between them can be dragged (or moved with the arrow keys) to widen
    the list; the chosen width is remembered per browser.

    Map | List toggle (top right of the map): "list" hides the map and the
    divider and shows the results as a full-width grid of photo cards. The
    view is kept in ?view=list (so shared links open it) and remembered per
    browser; the hidden "view" input keeps it in the URL on every search.
--}}
@php $view = request('view') === 'list' ? 'list' : 'map'; @endphp
<section class="properties-split" id="properties-split" data-view="{{ $view }}">
    <div class="properties-view-toggle" role="group" aria-label="{{ __('Results view') }}">
        <button type="button" class="properties-view-toggle__btn" data-view="map" aria-pressed="{{ $view === 'map' ? 'true' : 'false' }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 6 6-3 6 3 6-3v15l-6 3-6-3-6 3z"/><path d="M9 3v15M15 6v15"/></svg>
            <span>{{ __('Map') }}</span>
        </button>
        <button type="button" class="properties-view-toggle__btn" data-view="list" aria-pressed="{{ $view === 'list' ? 'true' : 'false' }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 6h13M8 12h13M8 18h13"/><path d="M3 6h.01M3 12h.01M3 18h.01"/></svg>
            <span>{{ __('List') }}</span>
        </button>
    </div>
    <input type="hidden" name="view" id="properties-view-input" form="properties-search-form" value="{{ $view === 'list' ? 'list' : '' }}">

    <div class="properties-split__list" id="properties-split-list">
        <div class="properties-split__head">
            <p class="properties-split__total">{{ __('Results:') }} <strong id="properties-results-total">…</strong> {{ __('Listings') }}
                {{-- "in this map area · Show all N" while the map hides some matches (properties-map.js) --}}
                <span class="properties-split__scope" id="properties-results-scope" hidden></span>
            </p>
            <label class="properties-split__sort" for="properties-sort">
                <span>{{ __('Sort By') }}</span>
                @php $sortBy = in_array(request('sort_by'), ['date_desc', 'date_asc', 'price_asc', 'price_desc'], true) ? request('sort_by') : 'date_desc'; @endphp
                <select id="properties-sort" name="sort_by" form="properties-search-form">
                    <option value="date_desc" @selected($sortBy === 'date_desc')>{{ __('Newest') }}</option>
                    <option value="date_asc" @selected($sortBy === 'date_asc')>{{ __('Oldest') }}</option>
                    <option value="price_asc" @selected($sortBy === 'price_asc')>{{ __('Lowest Price') }}</option>
                    <option value="price_desc" @selected($sortBy === 'price_desc')>{{ __('Highest Price') }}</option>
                </select>
            </label>
        </div>
        <div class="properties-split__scroll" id="properties-split-scroll">
            <div id="properties-search-results" class="properties-split__results" aria-live="polite">
                <p class="properties-split__empty">{{ __('Loading properties...') }}</p>
            </div>

        </div>

        {{-- Pager for the list (10 per page in map view, 12 in list view) - filled by properties-map.js.
             The map always shows every matching property regardless. --}}
        <nav class="properties-pager" id="properties-pager" aria-label="{{ __('Results pages') }}" hidden
            data-label-prev="{{ __('Prev') }}" data-label-next="{{ __('Next') }}"
            data-label-page="{{ __('Page :current of :last') }}"
            data-label-page-n="{{ __('Page :number') }}"
            data-label-summary="{{ __('Showing :from–:to of :total properties') }}"
            data-label-summary-one="{{ __('Showing 1 property') }}"
            data-label-jump="{{ __('Go to page') }}" data-label-of="{{ __('of :last') }}"></nav>
    </div>

    <div class="properties-split__resizer" id="properties-split-resizer" role="separator"
        aria-orientation="vertical" aria-controls="properties-split-list" tabindex="0"
        aria-label="{{ __('Resize results list') }}">
        <span class="properties-split__grip" aria-hidden="true"></span>
    </div>

    <div class="properties-split__map">
        <div id="properties-map-canvas" class="properties-map-canvas"
            data-ajax-url="{{ route('public.ajax.properties') }}"
            data-login-url="{{ url('/member-login') }}"
            data-visitor-lat="{{ session('visitor_location.lat') }}"
            data-visitor-lng="{{ session('visitor_location.lng') }}"
            data-visitor-source="{{ session('visitor_location.source') }}"
            data-label-draw="{{ __('Draw boundary') }}"
            data-label-redraw="{{ __('Redraw boundary') }}"
            data-label-draw-hint="{{ __('Click on the map to add points. Click the first point to finish.') }}"
            data-label-draw-undo="{{ __('Undo point') }}"
            data-label-draw-finish="{{ __('Finish') }}"
            data-label-draw-cancel="{{ __('Cancel') }}"
            data-label-in-view="{{ __('in this map area') }}"
            data-label-show-all="{{ __('Show all :count') }}"
            data-label-empty-view="{{ __('No properties in this part of the map. Zoom out or move the map to see more.') }}"
            data-label-for-sale="{{ __('For Sale') }}" data-label-for-rent="{{ __('For Rent') }}"
            data-label-sold="{{ __('Sold') }}" data-label-rented="{{ __('Rented') }}" data-label-closed="{{ __('Closed') }}"
            data-label-bedrooms="{{ __('Bedrooms') }}" data-label-bathrooms="{{ __('Bathrooms') }}" data-label-area="{{ __('Area') }}"
            data-label-beds="{{ __(':count Beds') }}" data-label-baths="{{ __(':count Baths') }}"
            data-label-save-wishlist="{{ __('Save to wishlist') }}"
            data-label-no-results="{{ __('No properties found matching your search criteria.') }}"
            data-label-see-similar="{{ __('See similar properties below') }}"
            data-label-searching="{{ __('Searching...') }}"
            data-label-zoom-in="{{ __('Zoom in') }}" data-label-zoom-out="{{ __('Zoom out') }}"></div>
    </div>
</section>

{{-- "You might also be interested in" - full width under the map, shown
     only when a search comes back empty: the same search progressively
     broadened (area, then city removed) by FlexHomeController::ajaxGetProperties. --}}
<section class="properties-suggestions" id="properties-search-suggestions" style="display:none"
    aria-labelledby="properties-suggestions-heading">
    <div class="properties-suggestions__inner">
        <h2 class="properties-suggestions__heading" id="properties-suggestions-heading">{{ __('You might also be interested in') }}</h2>
        <p class="properties-suggestions__text"></p>
        <div class="properties-suggestions__grid"></div>
    </div>
</section>
