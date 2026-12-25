{{--
    Path in theme:  platform/themes/real-scout/partials/home-page-new/search-bar.blade.php
    Rendered via:   {!! Theme::partial('home-page-new/search-bar') !!}
    Included from:  home-page-new/header.blade.php, inside the hero section

    Fields match the /properties search bar's basic filters (free-text
    location, Min/Max Price, Beds, Baths - shared option lists in theme
    functions.php) plus this card's own Buy/Rent/Projects tabs and Property
    Type picker. The tabs and the Property Type popover keep their original
    ids/classes because app.js / scripts.js drive them (tab switching,
    Projects routing the form to /projects, category filtering by type).
--}}
@if (is_plugin_active('real-estate'))
    <div class="hero-search-card">

        {{-- ============ TYPE TABS ============ --}}
        <div class="typesearch hero-search-card__tabs" id="hometypesearch">
            <a href="javascript:void(0)" class="active top-left-radius hero-search-card__tab" rel="sale"
                data-url="{{ route('public.properties') }}">{{ __('Buy') }}</a>
            <a href="javascript:void(0)" class="hero-search-card__tab" rel="rent"
                data-url="{{ route('public.properties') }}">{{ __('Rent') }}</a>
            <a href="javascript:void(0)" class="top-right-radius hero-search-card__tab" rel="project"
                data-url="{{ route('public.projects') }}">{{ __('Projects') }}</a>

            {{-- Plain link, not JS: request()->url() is always the current
                 path with no query string, so this works identically on
                 every page the shared search bar renders on (home,
                 /properties) without needing to know which one it's on. --}}
            <a href="{{ request()->url() }}" class="hero-search-card__search-label hero-search-card__reset-all"
                title="{{ __('Reset all filters') }}">
                <i class="far fa-times-circle"></i> {{ __('Reset Filters') }}
            </a>
        </div>

        <form action="{{ route('public.properties') }}" method="GET" id="frmhomesearch" class="hero-search-card__form">
            <input type="hidden" name="type" value="sale" id="txttypesearch">

            <div class="hero-search-card__fields">

                {{-- ============ LOCATION ============
                     Same free-text box as the /properties search bar: matches a
                     city, neighbourhood, address or listing number there. --}}
                <div class="hero-search-card__field hero-search-card__field--location">
                    <span class="hero-search-card__field-label">{{ __('Location') }}</span>
                    <div class="hero-search-card__location-row">
                        <input type="text" name="location" class="hero-search-card__input hero-search-card__location-text"
                            value="{{ request('location') }}" autocomplete="off"
                            placeholder="{{ __('City, Neighborhood, Address or MLS Number') }}"
                            aria-label="{{ __('Location') }}">
                    </div>
                </div>

                <div class="hero-search-card__divider"></div>

                {{-- ============ PROPERTY TYPE (relocated from the old "Advanced" panel) ============ --}}
                <div class="hero-search-card__field hero-search-card__field--type">
                    <span class="hero-search-card__field-label">{{ __('Property Type') }}</span>
                    <div class="form-control hero-search-card__dropdown-trigger">
                        <input type="hidden" name="category_id" class="category_id">
                        {{-- Real-estate plugin JS binds its click-to-open handler to this
                             exact id and writes the selected label into the sibling
                             ".category_id_text" span below. Left empty/zero-size on
                             purpose - home-page-new/header.js forwards clicks anywhere
                             on the trigger to this element so the visible label
                             (.category_id_text) and the arrow stay clickable too.
                             NOTE: no "dropdown-toggle" class here on purpose - that's
                             a bootstrap class whose own ::after CSS draws a second
                             caret glyph immediately after this (empty) span, to the
                             left of the label. This element doesn't use bootstrap's
                             dropdown JS at all (scripts.js binds its own plain click
                             handler by id), so the class was purely a leftover and
                             only the intentional caret on the trigger's right edge
                             (.hero-search-card__dropdown-trigger::after) should show. --}}
                        <span id="propertydropdownMenuLink"></span>
                        <span class="category_id_text hero-search-card__dropdown-toggle">{{ __('Any Type') }}</span>
                        <button type="button" class="hero-search-card__field-clear" data-clear-target="category"
                            title="{{ __('Clear property type') }}" aria-label="{{ __('Clear property type') }}">&times;</button>
                    </div>

                    {{-- Category popover -- unchanged markup, just relocated to sit near its trigger --}}
                    <div class="property-category-search-dropdown" style="display:none">
                        <div class="category-search-list" role="listbox">
                            <div>
                                <div>
                                    <ul class="category-ul" name="Category picker">
                                        <div>
                                            @foreach (theme_search_category_tree() as $category)
                                                @if ($loop->index == 0)
                                                    <li class="category-parent-active p-category"
                                                        data-id="{{ $category->id }}"
                                                        data-for-sale="{{ $category->for_sale ? 1 : 0 }}"
                                                        data-for-rent="{{ $category->for_rent ? 1 : 0 }}">{{ __($category->name) }}</li>
                                                @else
                                                    <li class="category-parent-inactive p-category"
                                                        data-id="{{ $category->id }}"
                                                        data-for-sale="{{ $category->for_sale ? 1 : 0 }}"
                                                        data-for-rent="{{ $category->for_rent ? 1 : 0 }}">{{ __($category->name) }}</li>
                                                @endif
                                                <div class="p{{ $category->id }}" style="display:none">
                                                    <div class="row">
                                                        @foreach ($category->children as $subcategory)
                                                            <div class="@if ($loop->count == 1) col-md-12 @else col-md-6 @endif">
                                                                <li class="category-li-item"
                                                                    parent-name="{{ $category->name }}"
                                                                    data-id="{{ $subcategory->id }}"
                                                                    data-for-sale="{{ $subcategory->for_sale ? 1 : 0 }}"
                                                                    data-for-rent="{{ $subcategory->for_rent ? 1 : 0 }}">
                                                                    {{ __($subcategory->name) }}</li>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                        <div class="category-li pcateory_data"></div>
                                    </ul>
                                </div>
                            </div>
                            <div class="ab3dd470"></div>
                        </div>
                    </div>
                </div>

                {{-- ============ SUBMIT ============ --}}
                <div class="input-group-append search-button-wrapper hero-search-card__submit-wrapper">
                    <button class="btn btn-orange hero-search-card__submit" id="submitBtn" type="submit">
                        <i class="fas fa-arrow-right"></i>
                    </button>
                </div>
            </div>

            {{-- ============ BASIC FILTERS ============
                 The same basic filters as the /properties search bar, with the
                 same option values (theme functions.php), so a search started
                 here arrives on /properties with them preselected. --}}
            @php
                $priceOptions = gem_search_price_options();
                $basicFilters = [
                    'min_price' => [__('Min Price'), $priceOptions],
                    'max_price' => [__('Max Price'), $priceOptions],
                    'bedroom' => [__('Beds'), gem_search_room_options('bed')],
                    'bathroom' => [__('Baths'), gem_search_room_options('bath')],
                ];
            @endphp
            <div class="hero-search-card__basic">
                @foreach ($basicFilters as $name => [$label, $options])
                    <label class="select--arrow hero-search-card__basic-field">
                        <span class="sr-only">{{ $label }}</span>
                        <select name="{{ $name }}" class="form-control">
                            <option value="">{{ $label }}</option>
                            @foreach ($options as $value => $optionLabel)
                                <option value="{{ $value }}" @selected((string) request($name) === (string) $value)>{{ $optionLabel }}</option>
                            @endforeach
                        </select>
                        <i class="fas fa-angle-down" aria-hidden="true"></i>
                    </label>
                @endforeach

                {{-- Site-wide display unit for areas (not a search filter) - the only
                     place visitors can change it, so it stays. --}}
                <a href="#" class="hero-search-card__advanced-bar-trigger area-unit hero-search-card__area-unit" id="changeAreaUnitlabel"
                    data-toggle="modal" data-target="#area_modal">{{ __('Area Unit') }}</a>
            </div>

            <div class="listsuggest"></div>
        </form>
    </div>

    {{-- ============ MODALS ============ --}}
    {{-- Currency is picked from the site header's dropdown (site-header.blade.php). --}}
    <div class="modal" id="area_modal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('Change Area Unit') }}</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <select class="form-control" id="area_units-val">
                        @foreach (area_unit_choices() as $areaUnitCode => $areaUnitLabel)
                            <option value="{{ $areaUnitCode }}" @selected(area_unit() === $areaUnitCode)>{{ __($areaUnitLabel) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" style="height:29px;"
                        data-dismiss="modal">{{ __('Close') }}</button>
                    <button type="button" id="update_area" class="btn btn-primary btn-sm">{{ __('Save changes') }}</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal" id="search_map_modal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('Search Location') }}</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div id="map-container">
                        <div id="map"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ __('Close') }}</button>
                    <button type="button" id="update_search" class="btn btn-primary">{{ __('Go!') }}</button>
                </div>
            </div>
        </div>
    </div>
@endif