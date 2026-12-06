/*
    Path in theme: platform/themes/real-scout/public/js/new-home-page/properties-map.js
    Loaded via:    config.php's beforeRenderTheme, gated on route name "public.properties"
                    (footer container, after the Leaflet CDN script).

    Drives the /properties search bar (partials/properties/search-section.blade.php,
    #properties-search-form): AJAX search against public.ajax.properties
    ("mapsearch"), map pins and the results grid. Also opens/closes the
    (for now empty) Filters modal.
*/

// Filters modal - independent of the map so it still works if Leaflet
// fails to load.
(function () {
    'use strict';

    var modal = document.getElementById('properties-filters-modal');
    var openBtn = document.getElementById('properties-filters-open');
    if (!modal || !openBtn) {
        return;
    }

    var dialog = modal.querySelector('[role="dialog"]');

    function openModal() {
        modal.hidden = false;
        document.body.classList.add('properties-filters-open');
        openBtn.setAttribute('aria-expanded', 'true');
        if (dialog) {
            dialog.focus();
        }
    }

    function closeModal() {
        if (modal.hidden) {
            return;
        }
        modal.hidden = true;
        document.body.classList.remove('properties-filters-open');
        openBtn.setAttribute('aria-expanded', 'false');
        openBtn.focus();
    }

    openBtn.addEventListener('click', openModal);

    modal.querySelectorAll('[data-filters-close]').forEach(function (el) {
        el.addEventListener('click', closeModal);
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeModal();
        }
    });
})();

(function () {
    'use strict';

    var canvas = document.getElementById('properties-map-canvas');
    if (!canvas || typeof L === 'undefined') {
        return;
    }

    var ajaxUrl = canvas.getAttribute('data-ajax-url');
    var visitorLat = parseFloat(canvas.getAttribute('data-visitor-lat'));
    var visitorLng = parseFloat(canvas.getAttribute('data-visitor-lng'));
    var visitorSource = canvas.getAttribute('data-visitor-source');
    var countBadge = document.getElementById('properties-map-count');
    var searchForm = document.getElementById('properties-search-form');
    var locationBtn = document.getElementById('propertiesMyLocationBtn');
    var resultsGrid = document.getElementById('properties-search-results');
    var suggestionsSection = document.getElementById('properties-search-suggestions');
    var suggestionsGrid = suggestionsSection ? suggestionsSection.querySelector('.properties-highlights__grid') : null;
    var suggestionsText = suggestionsSection ? suggestionsSection.querySelector('.properties-highlights__suggestions-text') : null;

    // Pakistan-wide fallback, used whenever the visitor's location couldn't be
    // resolved to anything better than the app's hardcoded default (source "default").
    var initialCenter = [30.3753, 69.3451];
    var initialZoom = 6;

    var hasVisitorCoords = (visitorSource === 'ip' || visitorSource === 'browser') &&
        !isNaN(visitorLat) && !isNaN(visitorLng) && (visitorLat !== 0 || visitorLng !== 0);

    if (hasVisitorCoords) {
        initialCenter = [visitorLat, visitorLng];
        initialZoom = 11; // city-level zoom, since ip/browser coords are city-precision
    }

    var map = L.map(canvas, { scrollWheelZoom: true }).setView(initialCenter, initialZoom);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
        maxZoom: 19
    }).addTo(map);

    var markersLayer = L.layerGroup().addTo(map);

    var goldPinIcon = L.divIcon({
        className: 'properties-map-pin-wrapper',
        html: '<div class="properties-map-pin"><span>G</span></div>',
        iconSize: [34, 34],
        iconAnchor: [17, 34],
        popupAnchor: [0, -34]
    });

    function escapeHtml(value) {
        var div = document.createElement('div');
        div.textContent = value == null ? '' : String(value);
        return div.innerHTML;
    }

    // Attributes for the "price in other currencies" tooltip
    // (js/price-tooltip.js), from PropertyResource's price_alternatives.
    function priceTooltipAttrs(property) {
        var rows = property.price_alternatives;
        if (!rows || !rows.length) {
            return '';
        }
        var json = JSON.stringify(rows)
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
        return ' data-price-alt="' + json + '" tabindex="0"';
    }

    function buildPopupHtml(property) {
        var image = property.image
            ? '<img class="properties-map-popup__image" src="' + escapeHtml(property.image) + '" alt="' + escapeHtml(property.name) + '">'
            : '';

        var location = property.location
            ? '<p class="properties-map-popup__location"><i class="fas fa-map-marker-alt"></i> ' + escapeHtml(property.location) + '</p>'
            : '';

        var meta = '';
        if (property.number_bedroom) {
            meta += '<span><i class="fas fa-bed"></i> ' + escapeHtml(property.number_bedroom) + ' Beds</span>';
        }
        if (property.number_bathroom) {
            meta += '<span><i class="fas fa-bath"></i> ' + escapeHtml(property.number_bathroom) + ' Baths</span>';
        }
        if (property.square_text) {
            meta += '<span><i class="fas fa-ruler-combined"></i> ' + escapeHtml(property.square_text) + '</span>';
        }
        var metaHtml = meta ? '<div class="properties-map-popup__meta">' + meta + '</div>' : '';

        return (
            '<div class="properties-map-popup">' +
            image +
            // A <p> here collides with Leaflet's own ".leaflet-popup-content p"
            // base rule (margin: 18px 0), which outranks a single-class
            // selector on specificity - using <div> avoids fighting that.
            '<div class="properties-map-popup__price"><span' + priceTooltipAttrs(property) + '>' + escapeHtml(property.price) + '</span></div>' +
            '<a class="properties-map-popup__title" href="' + escapeHtml(property.url) + '">' +
            '<span class="properties-map-popup__title-text">' + escapeHtml(property.name_short || property.name) + '</span>' +
            '<i class="fas fa-arrow-right properties-map-popup__title-arrow"></i>' +
            '</a>' +
            location +
            metaHtml +
            '</div>'
        );
    }

    // Keyed by Botble\RealEstate\Enums\PropertyStatusEnum values - selling/
    // renting/building keep the plain "For Sale"/"For Rent" phrasing (the
    // common case, unchanged from before), but a property that's moved on to
    // sold/rented/closed needs the card to say so instead of still reading
    // "For Sale" forever once nothing about its type has changed.
    var STATUS_BADGES = {
        sold: 'Sold',
        rented: 'Rented',
        closed: 'Closed'
    };

    // Statuses with a matching --modifier color in properties-highlights.css,
    // resolved to the same colors as the detail page's status-label badge
    // (PropertyStatusEnum::toHtml()) - anything else (no valid status, or one
    // this page can never actually show) just keeps the default gold badge.
    var STATUS_BADGE_COLOR_CLASSES = ['selling', 'renting', 'sold', 'rented', 'building', 'closed', 'unpublished'];

    function buildResultCardHtml(property) {
        var image = property.image
            ? '<img src="' + escapeHtml(property.image) + '" alt="' + escapeHtml(property.name) + '" class="properties-highlights__card-image" loading="lazy">'
            : '';
        var badge = STATUS_BADGES[property.status] || (property.type === 'rent' ? 'For Rent' : 'For Sale');
        var badgeColorClass = STATUS_BADGE_COLOR_CLASSES.indexOf(property.status) !== -1
            ? ' properties-highlights__card-badge--' + property.status
            : '';

        var meta = '';
        if (property.number_bedroom) {
            meta += '<span><i class="fas fa-bed"></i> ' + escapeHtml(property.number_bedroom) + ' Beds</span>';
        }
        if (property.number_bathroom) {
            meta += '<span><i class="fas fa-bath"></i> ' + escapeHtml(property.number_bathroom) + ' Baths</span>';
        }
        if (property.square_text) {
            meta += '<span><i class="fas fa-ruler-combined"></i> ' + escapeHtml(property.square_text) + '</span>';
        }

        var location = property.location
            ? '<p class="properties-highlights__card-location"><i class="fas fa-map-marker-alt"></i> ' + escapeHtml(property.location) + '</p>'
            : '';

        return (
            '<a href="' + escapeHtml(property.url) + '" title="' + escapeHtml(property.name) + '" class="properties-highlights__card">' +
            '<div class="properties-highlights__card-image-wrap">' + image +
            '<span class="properties-highlights__card-badge' + badgeColorClass + '">' + badge + '</span>' +
            '</div>' +
            '<div class="properties-highlights__card-body">' +
            '<p class="properties-highlights__card-price"><span' + priceTooltipAttrs(property) + '>' + escapeHtml(property.price) + '</span></p>' +
            '<h3 class="properties-highlights__card-title">' + escapeHtml(property.name_short || property.name) + '</h3>' +
            location +
            '<div class="properties-highlights__card-meta">' + meta + '</div>' +
            '</div>' +
            '</a>'
        );
    }

    function renderResultsGrid(properties, suggestions) {
        if (!resultsGrid) {
            return;
        }

        if (!properties.length) {
            resultsGrid.innerHTML = '<p class="properties-highlights__empty">No properties found matching your search criteria.</p>';
            renderSuggestions(suggestions);
            return;
        }

        resultsGrid.innerHTML = properties.map(buildResultCardHtml).join('');
        // Only ever relevant as a "nothing matched, here's something close"
        // fallback - hide it the moment there IS a real result set, even if
        // the response happened to carry suggestions from an earlier filter
        // state.
        renderSuggestions(null);
    }

    // "suggestions" (added by FlexHomeController::ajaxGetProperties's
    // mapsearch branch) is the progressively-broadened result set - area
    // removed, then city removed too - used only when the exact search came
    // back empty, so the visitor isn't just left looking at "no properties".
    function renderSuggestions(suggestions) {
        if (!suggestionsSection) {
            return;
        }

        if (!suggestions || !suggestions.data || !suggestions.data.length) {
            suggestionsSection.style.display = 'none';
            return;
        }

        if (suggestionsText) {
            suggestionsText.textContent = suggestions.text;
        }
        if (suggestionsGrid) {
            suggestionsGrid.innerHTML = suggestions.data.map(buildResultCardHtml).join('');
        }

        suggestionsSection.style.display = '';
    }

    function renderPins(properties) {
        markersLayer.clearLayers();

        var bounds = [];
        var coordGroups = {};

        // Some listings share identical lat/lng (e.g. several properties
        // saved against the same unvalidated city-center point) - stacking
        // them exactly on top of each other makes the map show fewer
        // visible pins than there are search results. Group by coordinate
        // and nudge duplicates into a small ring around the shared point so
        // every result still gets its own, clickable marker.
        (properties || []).forEach(function (property) {
            var lat = parseFloat(property.latitude);
            var lng = parseFloat(property.longitude);

            if (!lat || !lng) {
                return;
            }

            var key = lat.toFixed(5) + ',' + lng.toFixed(5);
            (coordGroups[key] = coordGroups[key] || []).push({ property: property, lat: lat, lng: lng });
        });

        Object.keys(coordGroups).forEach(function (key) {
            var group = coordGroups[key];

            group.forEach(function (entry, index) {
                var lat = entry.lat;
                var lng = entry.lng;

                if (group.length > 1) {
                    var angle = (2 * Math.PI * index) / group.length;
                    var radius = 0.0004; // ~40m - enough to visually separate pins at typical zoom
                    lat += radius * Math.cos(angle);
                    lng += (radius * Math.sin(angle)) / Math.cos((lat * Math.PI) / 180);
                }

                var marker = L.marker([lat, lng], { icon: goldPinIcon })
                    .bindPopup(buildPopupHtml(entry.property), {
                        minWidth: 230,
                        maxWidth: 230,
                        // style.css has a pre-existing global
                        // ".leaflet-popup-content-wrapper/-content { width: ... !important }"
                        // rule (left over from another map elsewhere in the
                        // theme) that overrides minWidth/maxWidth site-wide.
                        // This className scopes a matching-specificity
                        // override in properties-map.css to just this popup.
                        className: 'properties-map-popup-leaflet'
                    });
                markersLayer.addLayer(marker);
                bounds.push([lat, lng]);
            });
        });

        if (countBadge) {
            countBadge.textContent = bounds.length + (bounds.length === 1 ? ' Property Found' : ' Properties Found');
        }

        if (bounds.length > 0) {
            map.fitBounds(bounds, { maxZoom: 13, padding: [40, 40] });
        }
    }

    function fetchAndRenderPins(params) {
        var query = new URLSearchParams(params);

        if (resultsGrid) {
            resultsGrid.innerHTML = '<p class="properties-highlights__empty">Searching...</p>';
        }

        fetch(ajaxUrl + '?' + query.toString(), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (res) { return res.json(); })
            .then(function (json) {
                var data = json && Array.isArray(json.data) ? json.data : [];
                renderPins(data);
                renderResultsGrid(data, json && json.suggestions);
            })
            .catch(function () {
                if (countBadge) {
                    countBadge.textContent = '0 Properties Found';
                }
                renderResultsGrid([]);
            });
    }

    // The "Area" range inputs/hidden field use different names AND a
    // different value format than what PropertyRepository::getPropertiesByMap()
    // actually reads - the form was never wired to the real filter keys
    // (min_square/max_square/unit), so selecting e.g. "1 to 15 marla"
    // silently filtered nothing at all server-side and every property
    // leaked through regardless of size.
    var FIELD_REMAP = {
        'min_unit': 'min_square',
        'max_unit': 'max_square',
        'selected-unit': 'unit'
    };

    // #selected-unit's value is a human label from getDefaultAreaByUnitForNextPage()
    // ("Marla", "Square feet", ...) - the backend's unit-conversion switch
    // in getPropertiesByMap() matches on the short codes used by the Area
    // Unit modal's own <select> (m², ft², marla, yard, kanal) instead.
    var UNIT_LABEL_TO_CODE = {
        'Square meter': 'm²',
        'Square feet': 'ft²',
        'Marla': 'marla',
        'Yards': 'yard',
        'Kanal': 'kanal'
    };

    function buildSearchParams(form) {
        var formData = new FormData(form);
        var params = new URLSearchParams();

        formData.forEach(function (value, key) {
            if (value === '') {
                return;
            }
            // The form's "type" is the sale/rent choice; the endpoint wants
            // it as property_type, with type=mapsearch picking the branch.
            var realKey = key === 'type' ? 'property_type' : (FIELD_REMAP[key] || key);
            if (realKey === 'unit') {
                value = UNIT_LABEL_TO_CODE[value] || value;
            }
            params.append(realKey, value);
        });

        params.set('type', 'mapsearch');
        params.set('per_page', 300);

        return params;
    }

    // Same field names as the page's own GET query (and the home page's
    // search form), so the URL round-trips on reload/share.
    function buildRawQueryParams(form) {
        var params = new URLSearchParams();

        new FormData(form).forEach(function (value, key) {
            if (value !== '') {
                params.append(key, value);
            }
        });

        return params;
    }

    if (searchForm) {
        // The form is prefilled server-side from the query string, so the
        // first load is just a normal search with whatever it holds (no
        // filters = the server's visitor-location default, as before).
        fetchAndRenderPins(buildSearchParams(searchForm));

        // A city/area handed over from the home page sits in hidden inputs
        // and would win over anything typed (city_id beats location in the
        // backend) - drop them as soon as the visitor edits the location.
        var locationInput = searchForm.querySelector('[name="location"]');
        if (locationInput) {
            locationInput.addEventListener('input', function () {
                searchForm.querySelectorAll('[data-passthrough="city_id"], [data-passthrough="keyword"]').forEach(function (el) {
                    el.remove();
                });
            });
        }

        searchForm.addEventListener('submit', function (event) {
            event.preventDefault();

            var rawParams = buildRawQueryParams(searchForm);
            var newUrl = window.location.pathname + (rawParams.toString() ? '?' + rawParams.toString() : '');
            history.replaceState(null, '', newUrl);

            fetchAndRenderPins(buildSearchParams(searchForm));
        });
    }

    if (locationBtn) {
        locationBtn.addEventListener('click', function () {
            if (!navigator.geolocation) {
                alert('Geolocation is not supported by your browser.');
                return;
            }

            navigator.geolocation.getCurrentPosition(
                function (position) {
                    map.setView([position.coords.latitude, position.coords.longitude], 13);
                },
                function () {
                    alert('Unable to retrieve your location.');
                }
            );
        });
    }
})();
