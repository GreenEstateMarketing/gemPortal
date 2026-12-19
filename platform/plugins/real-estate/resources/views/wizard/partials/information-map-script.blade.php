{{--
    SCRUM-119 - Step 1 map. The location is typed in (Country, Province,
    District, City, Project, Sector, Sub Sector, Street) and the map follows:
    each field geocodes the filled parts, narrowest first ("Street 5, Sector C,
    DHA Phase 6, Lahore, Punjab, Pakistan"), so every new field zooms in
    further, and the pin follows. Latitude/longitude are always wherever the
    pin is. Dragging or clicking the pin fine-tunes it; reverse geocoding then
    only fills location fields that are still empty, never what the user typed.
    A compass (N/E/S/W) sits in the bottom-left corner.
--}}
<script src="https://maps.googleapis.com/maps/api/js?key={{ setting('google_map_api_key') }}&libraries=places,geometry"></script>
<script>
(function () {
    // Deferred to 'load': the theme mounts a Vue instance on #app in a
    // footer script, which replaces everything inside it - listeners
    // attached earlier would be on discarded nodes.
    window.addEventListener('load', function () {
        if (!window.google || !google.maps || !document.getElementById('wizard-map')) {
            return;
        }

        var latInput = document.getElementById('wizard-latitude');
        var lngInput = document.getElementById('wizard-longitude');
        var mapNotice = document.getElementById('wizard-map-notice');

        // Broadest first. zoom = used when Google returns no viewport;
        // Every level moves the pin: latitude/longitude are wherever the pin is.
        var LEVELS = [
            { key: 'loc_country', zoom: 5 },
            { key: 'loc_province', zoom: 7 },
            { key: 'loc_district', zoom: 9 },
            { key: 'loc_city', zoom: 11 },
            { key: 'loc_project', zoom: 13 },
            { key: 'loc_sector', zoom: 14 },
            { key: 'loc_sub_sector', zoom: 15 },
            { key: 'loc_street', zoom: 17 }
        ];

        function inputFor(key) {
            return document.querySelector('[data-field="details.' + key + '"]');
        }

        function valueOf(key) {
            var input = inputFor(key);
            return input ? input.value.trim() : '';
        }

        // Islamabad - only when there is no saved pin, no typed location and
        // the browser's geolocation can't be used.
        var fallback = { lat: 33.6844, lng: 73.0479 };
        var hasSavedPosition = latInput.value !== '' && lngInput.value !== '';
        var start = hasSavedPosition
            ? { lat: parseFloat(latInput.value), lng: parseFloat(lngInput.value) }
            : fallback;
        var locationCommitted = hasSavedPosition;

        var map = new google.maps.Map(document.getElementById('wizard-map'), { zoom: hasSavedPosition ? 15 : 6, center: start });
        var marker = new google.maps.Marker({ position: start, map: map, draggable: true });
        var areaCircle = new google.maps.Circle({
            map: map,
            center: start,
            radius: 1000,
            strokeColor: '#1f7a55',
            strokeOpacity: 0.8,
            strokeWeight: 1,
            fillColor: '#1f7a55',
            fillOpacity: 0.1,
            clickable: false
        });
        var geocoder = new google.maps.Geocoder();

        // Compass in the bottom-left corner (the map is always north-up).
        var compass = document.createElement('div');
        compass.className = 'wizard-map-compass';
        compass.setAttribute('aria-hidden', 'true');
        compass.innerHTML = '<svg viewBox="0 0 64 64" width="64" height="64">'
            + '<circle cx="32" cy="32" r="30" fill="#fff" stroke="#d6dde3"/>'
            + '<polygon points="32,14 36.5,32 27.5,32" fill="#c0392b"/>'
            + '<polygon points="32,50 36.5,32 27.5,32" fill="#9aa3ab"/>'
            + '<circle cx="32" cy="32" r="2.5" fill="#1b2a3a"/>'
            + '<text x="32" y="11" text-anchor="middle" font-size="9" font-weight="700" fill="#1b2a3a">N</text>'
            + '<text x="32" y="60" text-anchor="middle" font-size="8" font-weight="600" fill="#1b2a3a">S</text>'
            + '<text x="57" y="35" text-anchor="middle" font-size="8" font-weight="600" fill="#1b2a3a">E</text>'
            + '<text x="7" y="35" text-anchor="middle" font-size="8" font-weight="600" fill="#1b2a3a">W</text>'
            + '</svg>';
        map.controls[google.maps.ControlPosition.LEFT_BOTTOM].push(compass);

        requestAnimationFrame(function () {
            google.maps.event.trigger(map, 'resize');
            map.setCenter(marker.getPosition());
        });

        function showNotice(message) {
            if (mapNotice) {
                mapNotice.textContent = message;
                mapNotice.style.display = 'block';
            }
        }

        function hideNotice() {
            if (mapNotice) {
                mapNotice.style.display = 'none';
            }
        }

        // ---- Nearby Facilities auto-fill (types that use facilities only) ----
        var facilitiesBlock = document.querySelector('[data-facilities-block]');
        var facilitiesContainer = document.querySelector('[data-facility-rows]');
        var facilityOptionsForPlaces = [];
        try {
            facilityOptionsForPlaces = JSON.parse((facilitiesContainer && facilitiesContainer.getAttribute('data-facility-options')) || '[]')
                .filter(function (option) { return option.googlePlaceType || option.googlePlaceKeyword; });
        } catch (e) {
            facilityOptionsForPlaces = [];
        }
        var placesService = facilityOptionsForPlaces.length ? new google.maps.places.PlacesService(map) : null;
        var autoFillTimer = null;
        var NOISE_PLACE_TYPES = ['travel_agency', 'insurance_agency', 'lodging', 'car_rental', 'real_estate_agency', 'lawyer', 'health', 'courier_service', 'moving_company'];
        var NOISE_NAME_PATTERN = /travel agenc|travel and tours?\b|\btours?\b|chauffeur|meet\s*(&|and)\s*greet|consultanc|visa services|\bcargo\b|freight|logistics/i;

        function facilitiesActive() {
            return placesService && window.PropertyWizardFacilities && facilitiesBlock && facilitiesBlock.style.display !== 'none';
        }

        function formatFacilityDistance(meters) {
            return meters < 1000 ? Math.round(meters) + 'm' : (Math.round(meters / 100) / 10) + 'km';
        }

        function searchNearestForFacility(position, facility) {
            return new Promise(function (resolve) {
                var request = { location: position, radius: facility.googlePlaceRadius || 3000 };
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
                    var nearest = null;
                    results.forEach(function (place) {
                        if (!place.geometry || !place.geometry.location) {
                            return;
                        }
                        if ((place.types || []).some(function (t) { return NOISE_PLACE_TYPES.indexOf(t) !== -1; }) || NOISE_NAME_PATTERN.test(place.name || '')) {
                            return;
                        }
                        var distance = google.maps.geometry.spherical.computeDistanceBetween(position, place.geometry.location);
                        if (nearest === null || distance < nearest) {
                            nearest = distance;
                        }
                    });
                    resolve(nearest === null ? null : { distance: nearest });
                });
            });
        }

        function runAutoFillFacilities(lat, lng) {
            if (!facilitiesActive()) {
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
            autoFillTimer = setTimeout(function () { runAutoFillFacilities(lat, lng); }, 600);
        }

        var facilityRefreshButton = document.getElementById('wizard-facility-refresh');
        if (facilityRefreshButton) {
            var facilityRefreshButtonHtml = facilityRefreshButton.innerHTML;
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
                    facilityRefreshButton.innerHTML = facilityRefreshButtonHtml;
                });
            });
        }

        // ---- Pin ----
        function setPin(latLng, opts) {
            opts = opts || {};
            locationCommitted = true;
            marker.setPosition(latLng);
            areaCircle.setCenter(latLng);
            latInput.value = typeof latLng.lat === 'function' ? latLng.lat() : latLng.lat;
            lngInput.value = typeof latLng.lng === 'function' ? latLng.lng() : latLng.lng;
            if (opts.reverse) {
                reverseGeocode(latLng);
            }
            scheduleAutoFillFacilities(parseFloat(latInput.value), parseFloat(lngInput.value));
        }

        // Google address component type => our field. Only empty fields are filled.
        var COMPONENT_FIELDS = [
            ['country', 'loc_country'],
            ['administrative_area_level_1', 'loc_province'],
            ['administrative_area_level_2', 'loc_district'],
            ['locality', 'loc_city'],
            ['sublocality_level_1', 'loc_sector'],
            ['sublocality_level_2', 'loc_sub_sector'],
            ['route', 'loc_street']
        ];

        function reverseGeocode(latLng) {
            geocoder.geocode({ location: latLng }, function (results, status) {
                if (status !== 'OK' || !results[0]) {
                    return;
                }
                var components = results[0].address_components || [];
                COMPONENT_FIELDS.forEach(function (pair) {
                    var input = inputFor(pair[1]);
                    if (!input || input.value.trim() !== '') {
                        return;
                    }
                    var match = components.filter(function (c) { return c.types.indexOf(pair[0]) !== -1; })[0];
                    if (match) {
                        input.value = match.long_name;
                        input.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                });
            });
        }

        marker.addListener('dragend', function () {
            hideNotice();
            setPin(marker.getPosition(), { reverse: true });
        });

        map.addListener('click', function (event) {
            hideNotice();
            setPin(event.latLng, { reverse: true });
        });

        // ---- Typed location drives the map ----
        var geocodeSeq = 0;

        function narrowestLevel() {
            for (var i = LEVELS.length - 1; i >= 0; i--) {
                if (valueOf(LEVELS[i].key)) {
                    return LEVELS[i];
                }
            }
            return null;
        }

        function followTypedLocation() {
            var level = narrowestLevel();
            if (!level) {
                return;
            }
            var query = LEVELS.slice().reverse().map(function (l) { return valueOf(l.key); }).filter(Boolean).join(', ');
            var seq = ++geocodeSeq;

            geocoder.geocode({ address: query }, function (results, status) {
                if (seq !== geocodeSeq || status !== 'OK' || !results[0]) {
                    return;
                }
                hideNotice();
                var geometry = results[0].geometry;
                if (geometry.viewport && level.zoom < 17) {
                    map.fitBounds(geometry.viewport);
                } else {
                    map.setCenter(geometry.location);
                    map.setZoom(level.zoom);
                }
                setPin(geometry.location);
            });
        }

        var typingTimer = null;
        LEVELS.forEach(function (level) {
            var input = inputFor(level.key);
            if (!input) {
                return;
            }
            input.addEventListener('input', function () {
                clearTimeout(typingTimer);
                typingTimer = setTimeout(followTypedLocation, 800);
            });
            input.addEventListener('change', function (event) {
                // Reverse-geocode fills fire 'change' too - those must not re-center.
                if (!event.isTrusted) {
                    return;
                }
                clearTimeout(typingTimer);
                followTypedLocation();
            });
        });

        // Reset Form clears the inputs; put the map back where it started.
        document.addEventListener('wizard:step-reset', function () {
            map.setCenter(fallback);
            map.setZoom(6);
            setPin(fallback);
        });

        if (hasSavedPosition) {
            return;
        }

        // The pin is on the map, so its position counts until the typed
        // location or the browser's position moves it.
        setPin(fallback);
        locationCommitted = false;

        if (narrowestLevel()) {
            // A new draft pre-filled from the visitor's location.
            followTypedLocation();
            return;
        }

        if (!navigator.geolocation) {
            showNotice('{{ __('Type the location above or click the map to set it.') }}');
            return;
        }

        navigator.geolocation.getCurrentPosition(
            function (position) {
                if (locationCommitted) {
                    return;
                }
                hideNotice();
                var pos = { lat: position.coords.latitude, lng: position.coords.longitude };
                map.setCenter(pos);
                map.setZoom(14);
                setPin(pos, { reverse: true });
            },
            function (error) {
                if (locationCommitted) {
                    return;
                }
                showNotice(error.code === error.PERMISSION_DENIED
                    ? '{{ __('Location access is turned off. Type the location above or click the map to set it.') }}'
                    : '{{ __('Could not detect your current location. Type the location above or click the map to set it.') }}');
            },
            { timeout: 8000 }
        );
    });
})();
</script>
