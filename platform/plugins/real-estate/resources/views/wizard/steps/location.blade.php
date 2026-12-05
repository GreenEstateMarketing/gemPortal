@php
    $p = $property;
    $selectedState = $p->state_id ? \Botble\Location\Models\State::find($p->state_id) : null;
    // SCRUM-116 - per-type detail sections for the category chosen in Step 1.
    $detailsSections = \Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::inputSections(
        \Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::codeForProperty($p)
    );
    $locationDetails = $detailsSections['location_details'] ?? null;
    unset($detailsSections['location_details']);
    $details = $p->details ?: [];
    // Area inputs start in the visitor's area unit (same default as Step 1's Area field).
    $detailsAreaUnit = ['ft²' => 'ft2', 'm²' => 'm2', 'marla' => 'marla', 'yards' => 'yards', 'kanal' => 'kanal'][area_unit()] ?? 'ft2';
    $hasAreaFields = collect($detailsSections)->contains(fn ($section) => collect($section['fields'])->contains('type', 'area'));
    $selectedFacilities = $p->facilities->map(function ($facility) {
        return ['id' => $facility->id, 'distance' => $facility->pivot->distance];
    })->all();
@endphp

<div class="wizard-panel">
    <h2 class="wizard-panel__heading">{{ __('Location & Details') }}</h2>
    <p class="wizard-panel__description">{{ __('Where is the property, and what does it offer? Only Location is required - fill in as many details as you can, empty ones are simply not shown on your listing.') }}</p>

    <form {{ ($isLocked ?? false) ? '' : 'data-step-form' }} data-collect-facilities action="{{ $stepUrls['location'] }}" method="post">
        <fieldset {{ ($isLocked ?? false) ? 'disabled' : '' }} style="border:0; padding:0; margin:0;">
        <div class="wizard-accordion" data-wizard-accordion>
        <section class="wizard-section wizard-section--open" data-wizard-section>
            <div role="button" tabindex="0" class="wizard-section__header" data-wizard-section-toggle aria-expanded="true">
                <span class="wizard-section__title"><i class="fas fa-map-marker-alt"></i> {{ __('Location') }}</span>
                <i class="fas fa-chevron-down wizard-section__chevron"></i>
            </div>
            <div class="wizard-section__body">
        <div class="wizard-field-grid">
            <div class="wizard-field">
                <label class="required">{{ __('Country') }}</label>
                <div class="wizard-combobox" data-combobox="country" data-combobox-options="{{ $countries->map(function ($c) { return ['id' => $c->id, 'name' => $c->name]; })->toJson() }}">
                    <input type="text" class="wizard-input" data-combobox-input autocomplete="off" placeholder="{{ __('Search country...') }}" value="{{ optional($countries->firstWhere('id', $p->country_id))->name }}">
                    <input type="hidden" data-field="country_id" data-combobox-value value="{{ $p->country_id }}">
                    <div class="wizard-combobox__menu" data-combobox-menu></div>
                </div>
                <div class="wizard-error" data-error-for="country_id"></div>
            </div>

            <div class="wizard-field">
                <label class="required">{{ __('State') }}</label>
                <div class="wizard-combobox" data-combobox="state">
                    <input type="text" class="wizard-input" data-combobox-input autocomplete="off" placeholder="{{ __('Search state...') }}" value="{{ optional($selectedState)->name }}">
                    <input type="hidden" data-field="state_id" data-combobox-value value="{{ $p->state_id }}">
                    <div class="wizard-combobox__menu" data-combobox-menu></div>
                </div>
                <div class="wizard-error" data-error-for="state_id"></div>
            </div>

            <div class="wizard-field">
                <label class="required">{{ __('City') }}</label>
                <div class="wizard-combobox" data-combobox="city">
                    <input type="text" class="wizard-input" data-combobox-input autocomplete="off" placeholder="{{ __('Search city...') }}" value="{{ optional($p->city)->name }}">
                    <input type="hidden" data-field="city_id" data-combobox-value value="{{ $p->city_id }}">
                    <div class="wizard-combobox__menu" data-combobox-menu></div>
                </div>
                <div class="wizard-error" data-error-for="city_id"></div>
            </div>

            <div class="wizard-field">
                <label class="required">{{ __('City Area') }}</label>
                <div class="wizard-combobox" data-combobox="city_area">
                    <input type="text" class="wizard-input" data-combobox-input autocomplete="off" placeholder="{{ __('Search city area...') }}" value="{{ optional($p->cityArea)->city_area_name }}">
                    <input type="hidden" data-field="city_area_id" data-combobox-value value="{{ $p->city_area_id }}">
                    <div class="wizard-combobox__menu" data-combobox-menu></div>
                </div>
                <div class="wizard-error" data-error-for="city_area_id"></div>
            </div>

            <div class="wizard-field wizard-field--span2">
                <label class="required">{{ __('Address') }}</label>
                <input type="text" class="wizard-input" data-field="location" id="wizard-location-input" value="{{ $p->location }}" placeholder="{{ __('Search for an address...') }}">
                <div class="wizard-error" data-error-for="location"></div>
            </div>

            <div class="wizard-field wizard-field--span2">
                <div class="wizard-map-notice" id="wizard-map-notice" style="display:none;"></div>
                <div id="wizard-map" style="width:100%;height:320px;border-radius:12px;overflow:hidden;border:1px solid var(--pw-border);{{ ($isLocked ?? false) ? ' pointer-events:none; opacity:0.7;' : '' }}"></div>
                <span class="wizard-hint">{{ __('Drag the pin, click the map, or search above to fine-tune the exact location.') }}</span>
                <input type="hidden" data-field="latitude" id="wizard-latitude" value="{{ $p->latitude }}">
                <input type="hidden" data-field="longitude" id="wizard-longitude" value="{{ $p->longitude }}">
            </div>
        </div>

        @if ($locationDetails)
            <div style="margin-top:20px;">
                @include('plugins/real-estate::wizard.partials.details-fields', ['fields' => $locationDetails['fields'], 'details' => $details, 'areaUnit' => $detailsAreaUnit])
            </div>
        @endif
            </div>
        </section>

        @if ($hasAreaFields)
            <div class="wizard-details-unit">
                <label for="wizard-details-area-unit">{{ __('Enter areas below in') }}</label>
                <select class="wizard-select" id="wizard-details-area-unit" data-field="details_area_unit" data-previous-unit="{{ $detailsAreaUnit }}" data-area-factors="{{ json_encode(['ft2' => 1, 'm2' => (float) setting('real_estate_square_meter_to_sq_ft'), 'marla' => (float) setting('real_estate_marla_to_square_ft'), 'yards' => (float) setting('real_estate_yards_to_sq_ft'), 'kanal' => (float) setting('real_estate_kanal_to_sq_ft')]) }}" data-unit-labels="{{ json_encode(\Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::AREA_INPUT_UNITS) }}">
                    @foreach (\Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::AREA_INPUT_UNITS as $unitCode => $unitLabel)
                        <option value="{{ $unitCode }}" {{ $detailsAreaUnit === $unitCode ? 'selected' : '' }}>{{ __($unitLabel) }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        @foreach ($detailsSections as $slug => $section)
            <section class="wizard-section" data-wizard-section data-section="{{ $slug }}">
                <div role="button" tabindex="0" class="wizard-section__header" data-wizard-section-toggle aria-expanded="false">
                    <span class="wizard-section__title">{{ __($section['label']) }}</span>
                    <span class="wizard-section__count" data-section-count data-filled-label="{{ __('filled') }}"></span>
                    <i class="fas fa-chevron-down wizard-section__chevron"></i>
                </div>
                <div class="wizard-section__body">
                    @include('plugins/real-estate::wizard.partials.details-fields', ['fields' => $section['fields'], 'details' => $details, 'areaUnit' => $detailsAreaUnit])
                </div>
            </section>
        @endforeach

        @if (! $detailsSections && ! $p->category_id)
            <p class="wizard-hint" style="margin:6px 0 16px;">{{ __('Choose a category in Step 1 to see the details you can add for this property type.') }}</p>
        @endif

        <section class="wizard-section" data-wizard-section>
            <div role="button" tabindex="0" class="wizard-section__header" data-wizard-section-toggle aria-expanded="false">
                <span class="wizard-section__title">{{ __('Nearby Facilities') }}</span>
                <span class="wizard-section__count" data-section-count data-filled-label="{{ __('filled') }}"></span>
                <i class="fas fa-chevron-down wizard-section__chevron"></i>
            </div>
            <div class="wizard-section__body">
        <p class="wizard-hint" style="margin-bottom:14px;">
            {{ __('Add any facilities near this property and how far away they are. Matching facilities are found automatically once a location is set.') }}
        </p>
        <button type="button" class="wizard-btn wizard-btn--ghost" id="wizard-facility-refresh" style="margin-bottom:14px;">
            <i class="fas fa-sync-alt"></i> {{ __('Refresh nearby facilities') }}
        </button>
        <div data-facility-rows data-facility-options="{{ $facilities->map(function ($option) {
                return [
                    'id' => $option->id,
                    'name' => $option->name,
                    'googlePlaceType' => $option->google_place_type,
                    'googlePlaceKeyword' => $option->google_place_keyword,
                    'googlePlaceRadius' => $option->google_place_radius,
                ];
            })->toJson() }}">
            @forelse ($selectedFacilities as $facility)
                <div class="wizard-facility-row" data-facility-row>
                    <select class="wizard-select" data-facility-id>
                        <option value="">{{ __('Select facility') }}</option>
                        @foreach ($facilities as $option)
                            <option value="{{ $option->id }}" {{ ($facility['id'] == $option->id) ? 'selected' : '' }}>{{ $option->name }}</option>
                        @endforeach
                    </select>
                    <input type="text" class="wizard-input" data-facility-distance value="{{ $facility['distance'] }}" placeholder="{{ __('e.g. 2km') }}">
                    <button type="button" class="wizard-btn wizard-btn--danger" data-facility-remove>{{ __('Remove') }}</button>
                </div>
            @empty
            @endforelse
        </div>
        <button type="button" class="wizard-btn wizard-btn--ghost" data-facility-add>
            <i class="fas fa-plus"></i> {{ __('Add Nearby Facility') }}
        </button>
            </div>
        </section>
        </div>
        </fieldset>

        <div class="wizard-panel__actions">
            <a href="{{ $showBaseUrl }}?step=1" class="wizard-btn wizard-btn--ghost"><i class="fas fa-arrow-left"></i> {{ __('Back') }}</a>
            @if ($isLocked ?? false)
                <a href="{{ $showBaseUrl }}?step=3" class="wizard-btn wizard-btn--primary">
                    {{ __('Next') }} <i class="fas fa-arrow-right"></i>
                </a>
            @else
                <button type="submit" class="wizard-btn wizard-btn--primary" data-step-submit data-loading-text="{{ __('Saving...') }}">
                    {{ __('Save & Continue') }} <i class="fas fa-arrow-right"></i>
                </button>
            @endif
        </div>
    </form>
</div>

<script src="https://maps.googleapis.com/maps/api/js?key={{ setting('google_map_api_key') }}&libraries=places,geometry"></script>
<script>
(function () {
    // Minimal dependency-free searchable dropdown: a text input + hidden
    // value input + a filtered results menu, backed by a plain in-memory
    // options array. Used for country/state/city/city-area since a native
    // <select> with 250 countries is unusable, and the site doesn't
    // consistently load Select2's JS across all 4 wizard layouts.
    function createCombobox(container) {
        var input = container.querySelector('[data-combobox-input]');
        var hidden = container.querySelector('[data-combobox-value]');
        var menu = container.querySelector('[data-combobox-menu]');
        var options = [];
        var selectedLabel = input.value || '';

        try {
            var preset = container.getAttribute('data-combobox-options');
            if (preset) {
                options = JSON.parse(preset);
            }
        } catch (e) {
            options = [];
        }

        function close() {
            menu.classList.remove('wizard-combobox__menu--open');
            menu.innerHTML = '';
        }

        function render(filterText) {
            var term = (filterText || '').trim().toLowerCase();
            var matches = term
                ? options.filter(function (o) { return o.name.toLowerCase().indexOf(term) !== -1; })
                : options;

            menu.innerHTML = '';

            if (matches.length === 0) {
                var empty = document.createElement('div');
                empty.className = 'wizard-combobox__empty';
                empty.textContent = options.length === 0 ? '{{ __('Select the field above first') }}' : '{{ __('No matches') }}';
                menu.appendChild(empty);
            } else {
                matches.slice(0, 100).forEach(function (option) {
                    var item = document.createElement('div');
                    item.className = 'wizard-combobox__option';
                    item.textContent = option.name;
                    item.setAttribute('data-combobox-option-id', option.id);
                    menu.appendChild(item);
                });
            }

            menu.classList.add('wizard-combobox__menu--open');
        }

        menu.addEventListener('mousedown', function (event) {
            // mousedown (not click) so this fires before the input's blur.
            var item = event.target.closest('[data-combobox-option-id]');
            if (!item) {
                return;
            }
            var id = item.getAttribute('data-combobox-option-id');
            var option = options.filter(function (o) { return String(o.id) === String(id); })[0];
            selectOption(id, option ? option.name : item.textContent);
        });

        input.addEventListener('focus', function () {
            render(input.value === selectedLabel ? '' : input.value);
        });

        input.addEventListener('input', function () {
            render(input.value);
        });

        input.addEventListener('blur', function () {
            setTimeout(function () {
                // Revert stray typed text that was never actually selected.
                if (input.value !== selectedLabel) {
                    input.value = selectedLabel;
                }
                close();
            }, 150);
        });

        function selectOption(id, name) {
            hidden.value = id;
            input.value = name;
            selectedLabel = name;
            close();
            hidden.dispatchEvent(new Event('change'));
        }

        return {
            setOptions: function (newOptions) {
                options = newOptions;
            },
            clear: function () {
                options = [];
                selectedLabel = '';
                hidden.value = '';
                input.value = '';
                hidden.dispatchEvent(new Event('change'));
            }
        };
    }

    // Deferred to 'load': the theme mounts a Vue instance on #app in a
    // footer script (components.js), which recompiles and replaces
    // everything inside it - including this whole form. Wiring anything up
    // earlier attaches listeners to nodes that Vue then discards, so
    // nothing below can run until that mount has already happened.
    window.addEventListener('load', function () {

    var comboboxes = {};
    document.querySelectorAll('[data-combobox]').forEach(function (el) {
        comboboxes[el.getAttribute('data-combobox')] = createCombobox(el);
    });

    var countryHidden = document.querySelector('[data-combobox="country"] [data-combobox-value]');
    var stateHidden = document.querySelector('[data-combobox="state"] [data-combobox-value]');
    var cityHidden = document.querySelector('[data-combobox="city"] [data-combobox-value]');
    var cityAreaHidden = document.querySelector('[data-combobox="city_area"] [data-combobox-value]');

    // Set by initMap() once Google Maps is ready, so picking a city/city
    // area can recenter the map even though that logic lives inside
    // initMap()'s own closure.
    var mapController = null;

    function comboboxLabel(name) {
        return document.querySelector('[data-combobox="' + name + '"] [data-combobox-input]').value;
    }

    // Country/State/City only pan+zoom the map to that region - they're too
    // coarse to place the actual pin at. Only City Area (the finest level
    // city areas exist for) commits an actual point, via recenterOnAreaSelection.
    function focusMapOnSelection(levelNames, zoom) {
        if (!mapController) {
            return;
        }
        var address = levelNames.map(comboboxLabel).filter(Boolean).join(', ');
        if (address) {
            mapController.focusOnAddress(address, zoom);
        }
    }

    function recenterOnAreaSelection() {
        if (!mapController) {
            return;
        }
        var address = ['city_area', 'city'].map(comboboxLabel).filter(Boolean).join(', ');
        if (address) {
            mapController.recenterOnAddress(address);
        }
    }

    function fetchOptions(url, params, labelKey) {
        var query = new URLSearchParams(params).toString();
        return fetch(url + '?' + query, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (json) {
                var items = json.data || json;
                return items.map(function (item) {
                    return { id: item.id, name: item[labelKey] };
                });
            });
    }

    function loadStates(countryId) {
        return fetchOptions('{{ route('ajax.states') }}', { country_id: countryId }, 'name')
            .then(function (options) { comboboxes.state.setOptions(options); });
    }

    function loadCities(stateId) {
        return fetchOptions('{{ route('ajax.property-cities') }}', { state_id: stateId }, 'name')
            .then(function (options) { comboboxes.city.setOptions(options); });
    }

    function loadCityAreas(cityId) {
        return fetchOptions('/ajax/get-city-areas', { city_id: cityId }, 'city_area_name')
            .then(function (options) { comboboxes.city_area.setOptions(options); });
    }

    countryHidden.addEventListener('change', function () {
        comboboxes.state.clear();
        comboboxes.city.clear();
        comboboxes.city_area.clear();
        if (this.value) {
            loadStates(this.value);
            focusMapOnSelection(['country'], 6);
        }
    });

    stateHidden.addEventListener('change', function () {
        comboboxes.city.clear();
        comboboxes.city_area.clear();
        if (this.value) {
            loadCities(this.value);
            focusMapOnSelection(['state', 'country'], 8);
        }
    });

    cityHidden.addEventListener('change', function () {
        comboboxes.city_area.clear();
        if (this.value) {
            loadCityAreas(this.value);
            focusMapOnSelection(['city', 'state', 'country'], 11);
        }
    });

    cityAreaHidden.addEventListener('change', function () {
        if (this.value) {
            recenterOnAreaSelection();
        }
    });

    // On load (resuming a draft), pre-populate each level's search options
    // for its already-selected parent, without touching the selected value.
    if (countryHidden.value) {
        loadStates(countryHidden.value);
    }
    if (stateHidden.value) {
        loadCities(stateHidden.value);
    }
    if (cityHidden.value) {
        loadCityAreas(cityHidden.value);
    }

    function initMap() {
        var latInput = document.getElementById('wizard-latitude');
        var lngInput = document.getElementById('wizard-longitude');
        var locationInput = document.getElementById('wizard-location-input');
        var mapNotice = document.getElementById('wizard-map-notice');

        // Islamabad, Pakistan - used only if there's no saved position yet
        // and the browser's geolocation can't be used either.
        var fallbackLat = 33.6844;
        var fallbackLng = 73.0479;

        var hasSavedPosition = latInput.value !== '' && lngInput.value !== '';
        var startLat = hasSavedPosition ? parseFloat(latInput.value) : fallbackLat;
        var startLng = hasSavedPosition ? parseFloat(lngInput.value) : fallbackLng;

        // Set the instant the user commits a point by any means (search,
        // click, drag, city-area pick) - guards against the browser's async
        // geolocation lookup below resolving late and silently overwriting
        // a location the user already picked in the meantime.
        var locationCommitted = hasSavedPosition;

        var map = new google.maps.Map(document.getElementById('wizard-map'), {
            zoom: 14,
            center: { lat: startLat, lng: startLng }
        });

        // Google's default marker is already a red pin.
        var marker = new google.maps.Marker({
            position: { lat: startLat, lng: startLng },
            map: map,
            draggable: true
        });

        // Maps sometimes measures #wizard-map before the surrounding
        // wizard layout has taken its final width (e.g. while fonts/icons
        // are still settling), leaving the map stuck rendered at a sliver
        // of its real size. Nudging it once on the next frame forces a
        // remeasure without a visible flash, and re-centering after undoes
        // the recentring `resize` itself triggers.
        requestAnimationFrame(function () {
            google.maps.event.trigger(map, 'resize');
            map.setCenter(marker.getPosition());
        });

        // Visualizes the property's general vicinity - a fixed 1km radius
        // around whatever point is currently selected, since city areas
        // don't carry their own boundary/radius data to draw from instead.
        var areaRadiusMeters = 1000;
        var areaCircle = new google.maps.Circle({
            map: map,
            center: { lat: startLat, lng: startLng },
            radius: areaRadiusMeters,
            strokeColor: '#4285F4',
            strokeOpacity: 0.8,
            strokeWeight: 1,
            fillColor: '#4285F4',
            fillOpacity: 0.12,
            clickable: false
        });

        function moveAreaCircleTo(pos) {
            areaCircle.setCenter(pos);
        }

        var geocoder = new google.maps.Geocoder();

        // Nearby Facilities auto-fill: for every admin-curated facility that
        // has a Google Place type and/or search keyword configured, look up
        // the nearest matching place once the user commits a real point on
        // the map (drag/click/search/city-area - never on the initial
        // geolocation guess, so a brand new draft's very first render never
        // silently populates rows before the user has actually chosen
        // anything). Facilities without either field stay exactly as
        // manual-only as they are today.
        var facilitiesContainer = document.querySelector('[data-facility-rows]');
        var facilityOptionsForPlaces = [];
        try {
            var allFacilityOptions = JSON.parse((facilitiesContainer && facilitiesContainer.getAttribute('data-facility-options')) || '[]');
            facilityOptionsForPlaces = allFacilityOptions.filter(function (option) {
                return option.googlePlaceType || option.googlePlaceKeyword;
            });
        } catch (e) {
            facilityOptionsForPlaces = [];
        }

        var placesService = facilityOptionsForPlaces.length ? new google.maps.places.PlacesService(map) : null;
        var autoFillTimer = null;

        function formatFacilityDistance(meters) {
            if (meters < 1000) {
                return Math.round(meters) + 'm';
            }
            return (Math.round(meters / 100) / 10) + 'km';
        }

        // Some Google Places types are notoriously noisy - most visibly
        // "airport", which also matches travel agencies, insurance agents,
        // and airport "meet & greet"/chauffeur services in the same
        // nearbySearch results. These aren't what a facility search means by
        // "Airport" etc, so they're filtered out before picking the nearest
        // match, regardless of which facility triggered the search.
        var NOISE_PLACE_TYPES = ['travel_agency', 'insurance_agency', 'lodging', 'car_rental', 'real_estate_agency', 'lawyer', 'health', 'courier_service', 'moving_company'];
        var NOISE_NAME_PATTERN = /travel agenc|travel and tours?\b|\btours?\b|chauffeur|meet\s*(&|and)\s*greet|consultanc|visa services|\bcargo\b|freight|logistics/i;

        function isNoisyPlace(place) {
            if (place.types && place.types.some(function (t) { return NOISE_PLACE_TYPES.indexOf(t) !== -1; })) {
                return true;
            }
            return !!(place.name && NOISE_NAME_PATTERN.test(place.name));
        }

        // Nearby Search doesn't strictly guarantee distance-ordered results
        // (particularly for keyword-only searches), so the nearest result is
        // picked explicitly via computeDistanceBetween rather than trusting
        // results[0].
        function searchNearestForFacility(position, facility) {
            return new Promise(function (resolve) {
                var request = {
                    location: position,
                    radius: facility.googlePlaceRadius || 3000
                };
                if (facility.googlePlaceType) {
                    request.type = facility.googlePlaceType;
                }
                if (facility.googlePlaceKeyword) {
                    request.keyword = facility.googlePlaceKeyword;
                }

                placesService.nearbySearch(request, function (results, status) {
                    if (status !== google.maps.places.PlacesServiceStatus.OK || !results || !results.length) {
                        resolve(null);
                        return;
                    }

                    var nearestDistance = null;
                    results.forEach(function (place) {
                        if (!place.geometry || !place.geometry.location || isNoisyPlace(place)) {
                            return;
                        }
                        var distance = google.maps.geometry.spherical.computeDistanceBetween(position, place.geometry.location);
                        if (nearestDistance === null || distance < nearestDistance) {
                            nearestDistance = distance;
                        }
                    });

                    resolve(nearestDistance === null ? null : { distance: nearestDistance });
                });
            });
        }

        // Populates/updates the Nearby Facilities rows via the handoff object
        // property-wizard.js exposes (it initializes earlier, on
        // DOMContentLoaded, before this script's own 'load' listener runs) -
        // reusing its row-building/manual-edit-guard logic instead of
        // duplicating it here.
        function runAutoFillFacilities(lat, lng) {
            if (!placesService || !window.PropertyWizardFacilities) {
                return Promise.resolve();
            }

            var position = { lat: lat, lng: lng };

            return Promise.all(facilityOptionsForPlaces.map(function (facility) {
                return searchNearestForFacility(position, facility).then(function (nearest) {
                    return nearest ? { id: facility.id, distance: formatFacilityDistance(nearest.distance) } : null;
                });
            })).then(function (results) {
                window.PropertyWizardFacilities.applyAutoFill(results.filter(Boolean));
            });
        }

        function scheduleAutoFillFacilities(lat, lng) {
            clearTimeout(autoFillTimer);
            autoFillTimer = setTimeout(function () {
                runAutoFillFacilities(lat, lng);
            }, 600);
        }

        var facilityRefreshButton = document.getElementById('wizard-facility-refresh');
        if (facilityRefreshButton) {
            var facilityRefreshButtonDefaultHtml = facilityRefreshButton.innerHTML;

            facilityRefreshButton.addEventListener('click', function () {
                var lat = parseFloat(latInput.value);
                var lng = parseFloat(lngInput.value);
                if (isNaN(lat) || isNaN(lng)) {
                    window.alert('{{ __('Please set a location on the map first.') }}');
                    return;
                }

                facilityRefreshButton.disabled = true;
                facilityRefreshButton.innerHTML = '<i class="fas fa-sync-alt fa-spin"></i> {{ __('Refreshing...') }}';

                runAutoFillFacilities(lat, lng).finally(function () {
                    facilityRefreshButton.disabled = false;
                    facilityRefreshButton.innerHTML = facilityRefreshButtonDefaultHtml;
                });
            });
        }

        function showNotice(message) {
            if (!mapNotice) {
                return;
            }
            mapNotice.textContent = message;
            mapNotice.style.display = 'block';
        }

        function hideNotice() {
            if (mapNotice) {
                mapNotice.style.display = 'none';
            }
        }

        function reverseGeocode(latLng) {
            geocoder.geocode({ location: latLng }, function (results, status) {
                if (status === 'OK' && results[0]) {
                    locationInput.value = results[0].formatted_address;
                }
            });
        }

        // Lets picking Country/State/City/City Area above drive the map,
        // even though none of them carry their own coordinates to jump to
        // directly - geocoding the picked name(s) as a search string is
        // the same fallback the admin's agent-coverage map already uses
        // for this same gap.
        mapController = {
            // Country/State/City: just pan+zoom to that region so the user
            // can get their bearings - doesn't move the pin or the circle,
            // since a whole city isn't a specific point yet. A fixed zoom
            // per level (rather than fitBounds on the geocoded viewport)
            // keeps the zoom-in progression consistent regardless of how
            // large the matched country/state/city happens to be.
            focusOnAddress: function (address, zoom) {
                geocoder.geocode({ address: address }, function (results, status) {
                    if (status === 'OK' && results[0]) {
                        map.setCenter(results[0].geometry.location);
                        map.setZoom(zoom);
                    }
                });
            },
            // City Area: fine enough to commit as the actual selected
            // point - moves the pin and circle, same as a drag/click/search.
            recenterOnAddress: function (address) {
                geocoder.geocode({ address: address }, function (results, status) {
                    if (status === 'OK' && results[0]) {
                        var loc = results[0].geometry.location;
                        placeMarkerAt(loc.lat(), loc.lng(), false);
                        locationInput.value = results[0].formatted_address;
                        scheduleAutoFillFacilities(loc.lat(), loc.lng());
                    }
                });
            }
        };

        function placeMarkerAt(lat, lng, shouldReverseGeocode) {
            locationCommitted = true;
            var pos = { lat: lat, lng: lng };
            map.setCenter(pos);
            map.setZoom(15);
            marker.setPosition(pos);
            moveAreaCircleTo(pos);
            latInput.value = lat;
            lngInput.value = lng;
            if (shouldReverseGeocode) {
                reverseGeocode(pos);
            }
        }

        marker.addListener('dragend', function () {
            locationCommitted = true;
            var pos = marker.getPosition();
            moveAreaCircleTo(pos);
            latInput.value = pos.lat();
            lngInput.value = pos.lng();
            reverseGeocode(pos);
            scheduleAutoFillFacilities(pos.lat(), pos.lng());
        });

        map.addListener('click', function (event) {
            locationCommitted = true;
            marker.setPosition(event.latLng);
            moveAreaCircleTo(event.latLng);
            latInput.value = event.latLng.lat();
            lngInput.value = event.latLng.lng();
            reverseGeocode(event.latLng);
            scheduleAutoFillFacilities(event.latLng.lat(), event.latLng.lng());
        });

        var searchBox = new google.maps.places.SearchBox(locationInput);
        searchBox.addListener('places_changed', function () {
            var places = searchBox.getPlaces();
            if (!places.length || !places[0].geometry) return;
            locationCommitted = true;
            hideNotice();
            var loc = places[0].geometry.location;
            map.setCenter(loc);
            map.setZoom(15);
            marker.setPosition(loc);
            moveAreaCircleTo(loc);
            latInput.value = loc.lat();
            lngInput.value = loc.lng();
            scheduleAutoFillFacilities(loc.lat(), loc.lng());
        });

        // Only auto-detect the visitor's current position for a brand new
        // draft - never override a location that was already picked/saved.
        if (hasSavedPosition) {
            return;
        }

        if (!navigator.geolocation) {
            showNotice('{{ __('Your browser doesn\'t support location detection. Search for an address above or click the map to set your location.') }}');
            return;
        }

        navigator.geolocation.getCurrentPosition(
            function (position) {
                if (locationCommitted) return;
                hideNotice();
                placeMarkerAt(position.coords.latitude, position.coords.longitude, true);
            },
            function (error) {
                if (locationCommitted) return;
                if (error.code === error.PERMISSION_DENIED) {
                    showNotice('{{ __('Location access is turned off. Please enable location permissions for this site in your browser settings so we can pinpoint your property automatically, or search for an address above / click the map to set it manually.') }}');
                } else {
                    showNotice('{{ __('Could not detect your current location. Search for an address above or click the map to set your location.') }}');
                }
            },
            { timeout: 8000 }
        );
    }

    // The Maps script tag above is a plain, blocking <script src> that runs
    // well before 'load' fires, so google.maps is already available here.
    initMap();

    }); // end window 'load' listener
})();
</script>
