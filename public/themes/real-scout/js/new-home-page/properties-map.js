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
    var loginUrl = canvas.getAttribute('data-login-url') || '/member-login';
    var visitorLat = parseFloat(canvas.getAttribute('data-visitor-lat'));
    var visitorLng = parseFloat(canvas.getAttribute('data-visitor-lng'));
    var visitorSource = canvas.getAttribute('data-visitor-source');
    var searchForm = document.getElementById('properties-search-form');
    var split = document.getElementById('properties-split');
    var listPane = document.getElementById('properties-split-list');
    var resizer = document.getElementById('properties-split-resizer');
    var resultsList = document.getElementById('properties-search-results');
    var suggestionsSection = document.getElementById('properties-search-suggestions');
    var suggestionsList = suggestionsSection ? suggestionsSection.querySelector('.properties-split__results') : null;
    var suggestionsText = suggestionsSection ? suggestionsSection.querySelector('.properties-split__suggestions-text') : null;
    var isRtl = document.documentElement.dir === 'rtl' || document.body.dir === 'rtl';

    // ---------------------------------------------------------------
    // Map
    // ---------------------------------------------------------------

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

    // Teardrop pins (dark slate, white count) - a rotated rounded square
    // whose sharp corner is the tip. Its tip sits ~1.21x its side below the
    // icon's top-left, hence the anchor maths.
    function pinIcon(size, html, extraClass) {
        return L.divIcon({
            className: 'gp-pin-wrapper',
            html: '<div class="gp-pin ' + extraClass + '" style="width:' + size + 'px;height:' + size + 'px">' + html + '</div>',
            iconSize: [size, size],
            iconAnchor: [size / 2, Math.round(size * 1.21)],
            popupAnchor: [0, -Math.round(size * 1.21)]
        });
    }

    var singleIcon = pinIcon(26, '<span class="gp-pin__dot"></span>', 'gp-pin--single');
    var singleIconActive = pinIcon(30, '<span class="gp-pin__dot"></span>', 'gp-pin--single is-active');

    function clusterIcon(cluster) {
        var count = cluster.getChildCount();
        var size = count < 10 ? 38 : (count < 100 ? 44 : 52);
        var tier = count < 10 ? 'sm' : (count < 100 ? 'md' : 'lg');
        return pinIcon(size, '<span class="gp-pin__count">' + count + '</span>', 'gp-pin--cluster gp-pin--' + tier);
    }

    // Nearby properties merge into one count pin when zoomed out and split
    // apart again as you zoom in; identical coordinates fan out
    // ("spiderfy") when clicked at the deepest zoom.
    var clusterGroup = (typeof L.markerClusterGroup === 'function')
        ? L.markerClusterGroup({
            showCoverageOnHover: false,
            spiderfyOnMaxZoom: true,
            maxClusterRadius: 60,
            iconCreateFunction: clusterIcon
        })
        : L.featureGroup();
    clusterGroup.addTo(map);

    var markersById = {};
    var activeId = null;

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

        var place = property.address || property.location;
        var location = place
            ? '<p class="properties-map-popup__location"><i class="fas fa-map-marker-alt"></i> ' + escapeHtml(place) + '</p>'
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
            // base rule (margin: 18px 0) - a <div> avoids fighting that.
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

    // ---------------------------------------------------------------
    // Result cards (left list)
    // ---------------------------------------------------------------

    // Keyed by PropertyStatusEnum values - a property that's moved on to
    // sold/rented/closed says so instead of still reading "For Sale".
    var STATUS_BADGES = {
        sold: 'Sold',
        rented: 'Rented',
        closed: 'Closed'
    };

    var favouriteIds = {};

    var ICONS = {
        bed: '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3 6a1 1 0 0 1 2 0v6h6V8h7a3 3 0 0 1 3 3v7a1 1 0 0 1-2 0v-2H5v2a1 1 0 0 1-2 0V6zm4 1.5A2 2 0 1 1 7 11.5a2 2 0 0 1 0-4z"/></svg>',
        bath: '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 4a2 2 0 0 0-2 2v5H3v2c0 2.2 1.3 4.1 3.2 4.8L5.5 20h2l.6-2h7.8l.6 2h2l-.7-2.2A5.1 5.1 0 0 0 21 13v-2H7V6h2V5a1 1 0 0 0-1-1H7z"/></svg>',
        area: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="m12 3 9 5-9 5-9-5 9-5z"/><path d="m3 13 9 5 9-5"/></svg>',
        heart: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7.5-4.6-10-9.3C.4 8.6 2.3 4.5 6.2 4.5c2.2 0 3.6 1.2 4.3 2.4h3c.7-1.2 2.1-2.4 4.3-2.4 3.9 0 5.8 4.1 4.2 7.2C19.5 16.4 12 21 12 21z"/></svg>'
    };

    function buildResultCardHtml(property) {
        var id = escapeHtml(property.id);
        var image = property.image
            ? '<img src="' + escapeHtml(property.image) + '" alt="" loading="lazy">'
            : '';
        var badge = STATUS_BADGES[property.status] || (property.type === 'rent' ? 'For Rent' : 'For Sale');
        var badgeMod = STATUS_BADGES[property.status] ? ' property-row__badge--closed' : '';
        var address = property.address || property.location || property.name;

        var meta = '';
        if (property.number_bedroom) {
            meta += '<span title="Bedrooms">' + ICONS.bed + escapeHtml(property.number_bedroom) + '</span>';
        }
        if (property.number_bathroom) {
            meta += '<span title="Bathrooms">' + ICONS.bath + escapeHtml(property.number_bathroom) + '</span>';
        }
        if (property.square_text) {
            meta += '<span title="Area">' + ICONS.area + escapeHtml(property.square_text) + '</span>';
        }

        var isFav = !!favouriteIds[property.id];

        return (
            '<article class="property-row" data-id="' + id + '">' +
            '<a class="property-row__link" href="' + escapeHtml(property.url) + '" title="' + escapeHtml(property.name) + '">' +
            '<span class="property-row__thumb">' + image + '</span>' +
            '<span class="property-row__body">' +
            '<span class="property-row__badge' + badgeMod + '">' + badge + '</span>' +
            '<span class="property-row__price"><span' + priceTooltipAttrs(property) + '>' + escapeHtml(property.price) + '</span></span>' +
            '<span class="property-row__address">' + escapeHtml(address) + '</span>' +
            (meta ? '<span class="property-row__meta">' + meta + '</span>' : '') +
            '</span>' +
            '</a>' +
            '<button type="button" class="property-row__fav' + (isFav ? ' is-active' : '') + '" data-id="' + id + '"' +
            ' aria-pressed="' + (isFav ? 'true' : 'false') + '" aria-label="Save to wishlist">' + ICONS.heart + '</button>' +
            '</article>'
        );
    }

    function showListMessage(text) {
        if (resultsList) {
            resultsList.innerHTML = '<p class="properties-split__empty">' + escapeHtml(text) + '</p>';
        }
    }

    function renderResultsList(properties, suggestions) {
        if (!resultsList) {
            return;
        }

        if (!properties.length) {
            showListMessage('No properties found matching your search criteria.');
            renderSuggestions(suggestions);
            return;
        }

        resultsList.innerHTML = properties.map(buildResultCardHtml).join('');
        renderSuggestions(null);
    }

    // "suggestions" is the progressively-broadened result set the server
    // sends only when the exact search came back empty.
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
        if (suggestionsList) {
            suggestionsList.innerHTML = suggestions.data.map(buildResultCardHtml).join('');
        }

        suggestionsSection.style.display = '';
    }

    // ---------------------------------------------------------------
    // Pins <-> cards
    // ---------------------------------------------------------------

    function cardFor(id) {
        return listPane ? listPane.querySelector('.property-row[data-id="' + id + '"]') : null;
    }

    function setPinActive(id, on) {
        var marker = markersById[id];
        if (marker) {
            marker.setIcon(on ? singleIconActive : singleIcon);
            marker.setZIndexOffset(on ? 1000 : 0);
        }
    }

    function setActive(id, scrollIntoView) {
        if (activeId !== null && activeId !== id) {
            setPinActive(activeId, false);
            var previous = cardFor(activeId);
            if (previous) {
                previous.classList.remove('is-active');
            }
        }

        activeId = id;
        setPinActive(id, true);

        var card = cardFor(id);
        if (card) {
            card.classList.add('is-active');
            if (scrollIntoView && listPane) {
                // Scroll the list pane only (not the page).
                var top = Math.max(0, listPane.scrollTop + card.getBoundingClientRect().top - listPane.getBoundingClientRect().top - 12);
                var startTop = listPane.scrollTop;
                listPane.scrollTo({ top: top, behavior: 'smooth' });
                // Some browsers/settings skip smooth scrolling entirely -
                // jump there if it hasn't started moving.
                setTimeout(function () {
                    if (listPane.scrollTop === startTop && startTop !== top) {
                        listPane.scrollTop = top;
                    }
                }, 400);
            }
        }
    }

    function renderPins(properties) {
        clusterGroup.clearLayers();
        markersById = {};
        activeId = null;

        var markers = [];

        (properties || []).forEach(function (property) {
            var lat = parseFloat(property.latitude);
            var lng = parseFloat(property.longitude);

            if (!lat || !lng) {
                return;
            }

            var marker = L.marker([lat, lng], { icon: singleIcon, keyboard: true, title: property.name || '' })
                .bindPopup(buildPopupHtml(property), {
                    minWidth: 230,
                    maxWidth: 230,
                    // Scopes the popup-width override in properties-map.css
                    // (style.css forces a global .leaflet-popup width).
                    className: 'properties-map-popup-leaflet'
                });

            marker.on('click', function () {
                setActive(property.id, true);
            });

            markersById[property.id] = marker;
            markers.push(marker);
        });

        if (clusterGroup.addLayers) {
            clusterGroup.addLayers(markers);
        } else {
            markers.forEach(function (m) { clusterGroup.addLayer(m); });
        }

        if (markers.length > 0) {
            map.fitBounds(clusterGroup.getBounds(), { maxZoom: 13, padding: [40, 40] });
        }
    }

    if (listPane) {
        // Hovering a card lights up its pin (only visible if that pin isn't
        // currently merged into a cluster - no auto-zoom).
        listPane.addEventListener('mouseover', function (event) {
            var card = event.target.closest('.property-row');
            if (!card || (event.relatedTarget && card.contains(event.relatedTarget))) {
                return;
            }
            card.classList.add('is-hover');
            setPinActive(card.getAttribute('data-id'), true);
        });

        listPane.addEventListener('mouseout', function (event) {
            var card = event.target.closest('.property-row');
            if (!card || (event.relatedTarget && card.contains(event.relatedTarget))) {
                return;
            }
            card.classList.remove('is-hover');
            var id = card.getAttribute('data-id');
            if (String(activeId) !== id) {
                setPinActive(id, false);
            }
        });

        // Wishlist hearts - same endpoint/contract as the property detail
        // page's handler (property.blade.php).
        listPane.addEventListener('click', function (event) {
            var button = event.target.closest('.property-row__fav');
            if (!button || button.dataset.loading) {
                return;
            }
            event.preventDefault();

            var id = button.getAttribute('data-id');
            var newState = !button.classList.contains('is-active');
            button.dataset.loading = '1';

            fetch('/ajax/toggle-favourite-property/' + encodeURIComponent(id) + '?is_favourite=' + newState, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                credentials: 'same-origin'
            })
                .then(function (res) { return res.json(); })
                .then(function (json) {
                    if (json && json.error && json.message === 'UserNotAuthenticated') {
                        window.location.href = loginUrl;
                        return;
                    }
                    if (json && json.error) {
                        return;
                    }
                    if (newState) {
                        favouriteIds[id] = true;
                    } else {
                        delete favouriteIds[id];
                    }
                    listPane.querySelectorAll('.property-row__fav[data-id="' + id + '"]').forEach(function (el) {
                        el.classList.toggle('is-active', newState);
                        el.setAttribute('aria-pressed', newState ? 'true' : 'false');
                    });
                })
                .catch(function () {})
                .then(function () {
                    delete button.dataset.loading;
                });
        });
    }

    function fetchAndRenderPins(params) {
        var query = new URLSearchParams(params);

        showListMessage('Searching...');
        if (suggestionsSection) {
            suggestionsSection.style.display = 'none';
        }

        fetch(ajaxUrl + '?' + query.toString(), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (res) { return res.json(); })
            .then(function (json) {
                var data = json && Array.isArray(json.data) ? json.data : [];
                favouriteIds = {};
                ((json && json.favourite_ids) || []).forEach(function (fid) {
                    favouriteIds[fid] = true;
                });
                renderResultsList(data, json && json.suggestions);
                renderPins(data);
                if (listPane) {
                    listPane.scrollTop = 0;
                }
            })
            .catch(function () {
                renderResultsList([]);
                renderPins([]);
            });
    }

    // ---------------------------------------------------------------
    // Drag-to-resize the list
    // ---------------------------------------------------------------
    (function initResizer() {
        if (!split || !listPane || !resizer) {
            return;
        }

        var STORAGE_KEY = 'gp.propertiesListWidth';
        var MIN_WIDTH = 320;
        var desktop = window.matchMedia('(min-width: 992px)');
        var frame = null;
        var dragging = false;
        var startX = 0;
        var startWidth = 0;

        function maxWidth() {
            return Math.max(MIN_WIDTH, Math.round(split.clientWidth * 0.65));
        }

        function refreshMap() {
            if (frame) {
                return;
            }
            frame = window.requestAnimationFrame(function () {
                frame = null;
                map.invalidateSize({ pan: false });
            });
        }

        function apply(width, save) {
            var clamped = Math.max(MIN_WIDTH, Math.min(maxWidth(), Math.round(width)));
            split.style.setProperty('--list-width', clamped + 'px');
            resizer.setAttribute('aria-valuenow', clamped);
            resizer.setAttribute('aria-valuemin', MIN_WIDTH);
            resizer.setAttribute('aria-valuemax', maxWidth());
            refreshMap();
            if (save) {
                try {
                    window.localStorage.setItem(STORAGE_KEY, String(clamped));
                } catch (e) { /* storage unavailable - width just isn't remembered */ }
            }
            return clamped;
        }

        function currentWidth() {
            return listPane.getBoundingClientRect().width;
        }

        var saved = null;
        try {
            saved = parseInt(window.localStorage.getItem(STORAGE_KEY), 10);
        } catch (e) { /* ignore */ }
        apply(saved > 0 ? saved : currentWidth(), false);

        resizer.addEventListener('pointerdown', function (event) {
            if (!desktop.matches || (event.pointerType === 'mouse' && event.button !== 0)) {
                return;
            }
            event.preventDefault();
            dragging = true;
            startX = event.clientX;
            startWidth = currentWidth();
            resizer.setPointerCapture(event.pointerId);
            split.classList.add('is-resizing');
        });

        resizer.addEventListener('pointermove', function (event) {
            if (!dragging) {
                return;
            }
            // In RTL the list sits on the right, so dragging left widens it.
            var delta = isRtl ? startX - event.clientX : event.clientX - startX;
            apply(startWidth + delta, false);
        });

        function endDrag(event) {
            if (!dragging) {
                return;
            }
            dragging = false;
            if (resizer.hasPointerCapture(event.pointerId)) {
                resizer.releasePointerCapture(event.pointerId);
            }
            split.classList.remove('is-resizing');
            apply(currentWidth(), true);
            map.invalidateSize({ pan: false });
        }

        resizer.addEventListener('pointerup', endDrag);
        resizer.addEventListener('pointercancel', endDrag);

        resizer.addEventListener('keydown', function (event) {
            var step = 24;
            var grow = isRtl ? 'ArrowLeft' : 'ArrowRight';
            var shrink = isRtl ? 'ArrowRight' : 'ArrowLeft';
            var width = currentWidth();

            if (event.key === grow) {
                width += step;
            } else if (event.key === shrink) {
                width -= step;
            } else if (event.key === 'Home') {
                width = MIN_WIDTH;
            } else if (event.key === 'End') {
                width = maxWidth();
            } else {
                return;
            }
            event.preventDefault();
            apply(width, true);
        });

        // Keep the saved width inside the limits when the window changes size.
        window.addEventListener('resize', function () {
            if (desktop.matches) {
                apply(currentWidth(), false);
            } else {
                refreshMap();
            }
        });
    })();

    // ---------------------------------------------------------------
    // Search
    // ---------------------------------------------------------------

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
})();
