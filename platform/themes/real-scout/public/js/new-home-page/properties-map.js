/*
    Path in theme: platform/themes/real-scout/public/js/new-home-page/properties-map.js
    Loaded via:    config.php's beforeRenderTheme, gated on route name "public.properties"
                    (footer container, after the Leaflet CDN script).

    Drives the /properties search bar (partials/properties/search-section.blade.php,
    #properties-search-form): AJAX search against public.ajax.properties
    ("mapsearch"), map pins and the results grid. Also opens/closes the
    (for now empty) Filters modal.
*/

// Shared by the search below and the Filters panel's live count: turns the
// search form (including Filters-modal fields attached to it with
// form="properties-search-form") into public.ajax.properties parameters.
(function () {
    'use strict';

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
    // Unit modal's own <select> (ft², yards, m², marla) instead.
    var UNIT_LABEL_TO_CODE = {
        'Sq.ft': 'ft²',
        'Sq.yards': 'yard',
        'Sq.meters': 'm²',
        'Marla': 'marla'
    };

    function buildSearchParams(form) {
        var formData = new FormData(form);
        var params = new URLSearchParams();

        formData.forEach(function (value, key) {
            // "view" (map/list) only picks the layout - not a filter.
            if (value === '' || key === 'view') {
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
        // The location box says exactly what's searched (the visitor's city
        // is prefilled there server-side) - so an empty box means everywhere,
        // not the session's detected city.
        params.set('no_location_default', 1);

        return params;
    }

    window.GPPropertySearch = { buildSearchParams: buildSearchParams };
})();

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

// Filters panel (inside the modal): property-type picker, showing the
// picked type's filters, live "Show N properties" count, Reset/Apply and
// the active-filter badge on the Filters button. Fields are part of the
// search form via form="properties-search-form", so applying = submitting.
(function () {
    'use strict';

    var modal = document.getElementById('properties-filters-modal');
    var form = document.getElementById('properties-search-form');
    if (!modal || !form || !window.GPPropertySearch) {
        return;
    }

    var categoryInput = document.getElementById('properties-filter-category');
    var applyBtn = document.getElementById('properties-filters-apply');
    var resetBtn = document.getElementById('properties-filters-reset');
    var badge = document.getElementById('properties-filters-badge');
    var canvas = document.getElementById('properties-map-canvas');
    var ajaxUrl = (canvas && canvas.getAttribute('data-ajax-url')) || '/ajax/properties';

    var tabs = modal.querySelectorAll('.pf-tab');
    var chipGroups = modal.querySelectorAll('[data-group-chips]');
    var chips = modal.querySelectorAll('.pf-chip');
    var typeSections = modal.querySelectorAll('[data-type-code]');
    var commonFields = modal.querySelectorAll('[data-common-codes]');

    function setDisabled(container, disabled) {
        container.querySelectorAll('input, select, textarea').forEach(function (el) {
            el.disabled = disabled;
        });
    }

    // Codes the current pick covers: a subcategory, a group's subcategories, or none (= all).
    function codesFor(chip) {
        if (!chip) {
            return [];
        }
        var group = chip.closest('[data-group-chips]');
        var code = chip.getAttribute('data-code');
        if (group && code === group.getAttribute('data-group-chips')) {
            return Array.prototype.map.call(group.querySelectorAll('.pf-chip'), function (c) {
                return c.getAttribute('data-code');
            }).filter(function (c) { return c !== code; });
        }
        return [code];
    }

    function select(group, chip) {
        categoryInput.value = chip ? chip.getAttribute('data-category-id') : '';

        tabs.forEach(function (tab) {
            var active = tab.getAttribute('data-group') === group;
            tab.classList.toggle('is-active', active);
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        chipGroups.forEach(function (box) {
            box.hidden = box.getAttribute('data-group-chips') !== group || !group;
        });
        chips.forEach(function (c) {
            c.classList.toggle('is-active', c === chip);
            c.setAttribute('aria-pressed', c === chip ? 'true' : 'false');
        });

        var codes = codesFor(chip);
        var typeCode = codes.length === 1 ? codes[0] : null;

        typeSections.forEach(function (section) {
            var active = section.getAttribute('data-type-code') === typeCode;
            section.hidden = !active;
            setDisabled(section, !active);
        });

        // Property Status only where the picked types record it.
        commonFields.forEach(function (field) {
            var recordedBy = (field.getAttribute('data-common-codes') || '').split(',');
            var show = !codes.length || codes.some(function (c) { return recordedBy.indexOf(c) !== -1; });
            field.hidden = !show;
            setDisabled(field, !show);
        });

        scheduleCount();
    }

    tabs.forEach(function (tab) {
        tab.addEventListener('click', function () {
            var group = tab.getAttribute('data-group');
            var groupChip = group ? modal.querySelector('[data-group-chips="' + group + '"] .pf-chip[data-code="' + group + '"]') : null;
            select(group, groupChip);
        });
    });

    chips.forEach(function (chip) {
        chip.addEventListener('click', function () {
            var box = chip.closest('[data-group-chips]');
            select(box ? box.getAttribute('data-group-chips') : '', chip);
        });
    });

    // Active filters = filled, enabled modal fields + a picked type. (SCRUM-129 -
    // area ranges are in the top bar's unit, labelled server-side.)
    function activeCount() {
        var count = categoryInput.value ? 1 : 0;
        modal.querySelectorAll('input[name^="f["], select[name^="f["]').forEach(function (el) {
            if (el.disabled) {
                return;
            }
            if (el.type === 'checkbox' ? el.checked : el.value !== '') {
                count++;
            }
        });
        return count;
    }

    function refreshBadge() {
        if (!badge) {
            return;
        }
        var count = activeCount();
        badge.textContent = count;
        badge.hidden = count === 0;
    }

    // Live "Show N properties" for the current form state.
    var countTimer = null;
    var countRequest = 0;

    function setApplyLabel(total) {
        var key = total === null ? null : (total === 0 ? 'data-label-none' : (total === 1 ? 'data-label-one' : 'data-label'));
        applyBtn.textContent = key
            ? applyBtn.getAttribute(key).replace(':count', Number(total).toLocaleString())
            : applyBtn.getAttribute('data-label').replace(':count', '…');
    }

    function scheduleCount() {
        if (modal.hidden) {
            return;
        }
        clearTimeout(countTimer);
        setApplyLabel(null);
        countTimer = setTimeout(function () {
            var id = ++countRequest;
            var params = window.GPPropertySearch.buildSearchParams(form);
            params.set('page', 1);
            params.set('per_page', 1);

            fetch(ajaxUrl + '?' + params.toString(), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                credentials: 'same-origin'
            })
                .then(function (res) { return res.json(); })
                .then(function (json) {
                    if (id === countRequest) {
                        setApplyLabel(json && json.meta ? json.meta.total : 0);
                    }
                })
                .catch(function () {
                    if (id === countRequest) {
                        applyBtn.textContent = applyBtn.getAttribute('data-label').replace(':count', '').replace(/\s+/g, ' ').trim();
                    }
                });
        }, 350);
    }

    modal.addEventListener('input', scheduleCount);
    modal.addEventListener('change', scheduleCount);

    function apply() {
        refreshBadge();
        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else {
            form.dispatchEvent(new Event('submit', { cancelable: true }));
        }
        var close = modal.querySelector('.properties-filters-modal__close');
        if (close) {
            close.click();
        }
    }

    applyBtn.addEventListener('click', apply);

    // Enter in a modal field applies (instead of searching behind the open modal).
    modal.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' && event.target.matches('input')) {
            event.preventDefault();
            apply();
        }
    });

    resetBtn.addEventListener('click', function () {
        modal.querySelectorAll('input[name^="f["], select[name^="f["]').forEach(function (el) {
            if (el.type === 'checkbox') {
                el.checked = false;
            } else {
                el.value = '';
            }
        });
        select('', null);
    });

    // Opening the modal: refresh the count for what's currently set.
    var openBtn = document.getElementById('properties-filters-open');
    if (openBtn) {
        openBtn.addEventListener('click', function () {
            setTimeout(scheduleCount, 0);
        });
    }

    // Initial state from the server-rendered selection.
    var initialChip = modal.querySelector('.pf-chip.is-active');
    var initialBox = initialChip ? initialChip.closest('[data-group-chips]') : null;
    select(initialBox ? initialBox.getAttribute('data-group-chips') : '', initialChip);
    refreshBadge();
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
    var scrollPane = document.getElementById('properties-split-scroll') || listPane;
    var pager = document.getElementById('properties-pager');
    var resizer = document.getElementById('properties-split-resizer');
    var viewInput = document.getElementById('properties-view-input');
    var resultsList = document.getElementById('properties-search-results');
    var suggestionsSection = document.getElementById('properties-search-suggestions');
    var suggestionsList = suggestionsSection ? suggestionsSection.querySelector('.properties-suggestions__grid') : null;
    var suggestionsText = suggestionsSection ? suggestionsSection.querySelector('.properties-suggestions__text') : null;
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

    var map = L.map(canvas, { scrollWheelZoom: true, zoomControl: false }).setView(initialCenter, initialZoom);
    // Leaflet's own +/- control, with its tooltips in the page language.
    L.control.zoom({
        zoomInTitle: canvasLabel('zoom-in', 'Zoom in'),
        zoomOutTitle: canvasLabel('zoom-out', 'Zoom out')
    }).addTo(map);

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

    // Area clusters counted on the server (zoomed out over many listings -
    // see PropertyRepository::getMapPinsOrClusters): same look as the
    // client-side clusters, click zooms into the area.
    var areaLayer = L.layerGroup().addTo(map);

    function areaIcon(count) {
        var size = count < 10 ? 38 : (count < 100 ? 44 : (count < 1000 ? 52 : 60));
        var tier = count < 10 ? 'sm' : (count < 100 ? 'md' : 'lg');
        var text = count >= 10000 ? Math.round(count / 1000) + 'k' : (count >= 1000 ? (count / 1000).toFixed(1).replace(/\.0$/, '') + 'k' : String(count));
        return pinIcon(size, '<span class="gp-pin__count">' + text + '</span>', 'gp-pin--cluster gp-pin--' + tier);
    }
    map.on('zoomstart', function () { if (typeof clearHoverBubble === 'function') { clearHoverBubble(); } });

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

    // SCRUM-129 - an area tagged with its sq ft, so the top-bar unit switch
    // (site-header.js) rewrites it in place; the text is in the visitor's
    // current unit even for data fetched before a switch.
    function areaHtml(property) {
        var sqFt = parseFloat(property.square);

        if (isNaN(sqFt) || sqFt <= 0) {
            return escapeHtml(property.square_text);
        }
        var text = (window.gpAreaText && window.gpAreaText(sqFt)) || property.square_text;

        return '<span class="gp-area" data-area-sqft="' + sqFt + '">' + escapeHtml(text) + '</span>';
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
            meta += '<span><i class="fas fa-bed"></i> ' + escapeHtml(canvasLabel('beds', ':count Beds').replace(':count', property.number_bedroom)) + '</span>';
        }
        if (property.number_bathroom) {
            meta += '<span><i class="fas fa-bath"></i> ' + escapeHtml(canvasLabel('baths', ':count Baths').replace(':count', property.number_bathroom)) + '</span>';
        }
        if (property.square_text) {
            meta += '<span><i class="fas fa-ruler-combined"></i> ' + areaHtml(property) + '</span>';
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
        sold: canvasLabel('sold', 'Sold'),
        rented: canvasLabel('rented', 'Rented'),
        closed: canvasLabel('closed', 'Closed')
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
        var badge = STATUS_BADGES[property.status] || (property.type === 'rent' ? canvasLabel('for-rent', 'For Rent') : canvasLabel('for-sale', 'For Sale'));
        // Green = for sale, black = for rent, grey = no longer available.
        var badgeMod = STATUS_BADGES[property.status]
            ? ' property-row__badge--closed'
            : (property.type === 'rent' ? ' property-row__badge--rent' : ' property-row__badge--sale');
        var address = property.address || property.location || property.name;

        var meta = '';
        if (property.number_bedroom) {
            meta += '<span title="' + escapeHtml(canvasLabel('bedrooms', 'Bedrooms')) + '">' + ICONS.bed + escapeHtml(property.number_bedroom) + '</span>';
        }
        if (property.number_bathroom) {
            meta += '<span title="' + escapeHtml(canvasLabel('bathrooms', 'Bathrooms')) + '">' + ICONS.bath + escapeHtml(property.number_bathroom) + '</span>';
        }
        if (property.square_text) {
            meta += '<span title="' + escapeHtml(canvasLabel('area', 'Area')) + '">' + ICONS.area + areaHtml(property) + '</span>';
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
            ' aria-pressed="' + (isFav ? 'true' : 'false') + '" aria-label="' + escapeHtml(canvasLabel('save-wishlist', 'Save to wishlist')) + '">' + ICONS.heart + '</button>' +
            '</article>'
        );
    }

    // List view: full-width grid of photo cards (map view keeps the rows above).
    function isListView() {
        return !!split && split.getAttribute('data-view') === 'list';
    }

    function buildGridCardHtml(property) {
        var id = escapeHtml(property.id);
        var image = property.image
            ? '<img src="' + escapeHtml(property.image) + '" alt="" loading="lazy">'
            : '';
        var badge = STATUS_BADGES[property.status] || (property.type === 'rent' ? canvasLabel('for-rent', 'For Rent') : canvasLabel('for-sale', 'For Sale'));
        var badgeMod = STATUS_BADGES[property.status]
            ? 'closed'
            : (property.type === 'rent' ? 'rent' : 'sale');
        var address = property.address || property.location;

        var meta = '';
        if (property.number_bedroom) {
            meta += '<span title="' + escapeHtml(canvasLabel('bedrooms', 'Bedrooms')) + '">' + ICONS.bed + escapeHtml(canvasLabel('beds', ':count Beds').replace(':count', property.number_bedroom)) + '</span>';
        }
        if (property.number_bathroom) {
            meta += '<span title="' + escapeHtml(canvasLabel('bathrooms', 'Bathrooms')) + '">' + ICONS.bath + escapeHtml(canvasLabel('baths', ':count Baths').replace(':count', property.number_bathroom)) + '</span>';
        }
        if (property.square_text) {
            meta += '<span title="' + escapeHtml(canvasLabel('area', 'Area')) + '">' + ICONS.area + areaHtml(property) + '</span>';
        }

        var isFav = !!favouriteIds[property.id];

        return (
            '<article class="property-card" data-id="' + id + '">' +
            '<a class="property-card__link" href="' + escapeHtml(property.url) + '" title="' + escapeHtml(property.name) + '">' +
            '<span class="property-card__photo">' + image +
            '<span class="property-card__badge property-card__badge--' + badgeMod + '">' + badge + '</span>' +
            '</span>' +
            '<span class="property-card__body">' +
            '<span class="property-card__price"><span' + priceTooltipAttrs(property) + '>' + escapeHtml(property.price) + '</span></span>' +
            '<span class="property-card__title">' + escapeHtml(property.name_short || property.name) + '</span>' +
            (address ? '<span class="property-card__address">' + escapeHtml(address) + '</span>' : '') +
            (meta ? '<span class="property-card__meta">' + meta + '</span>' : '') +
            '</span>' +
            '</a>' +
            '<button type="button" class="property-card__fav' + (isFav ? ' is-active' : '') + '" data-id="' + id + '"' +
            ' aria-pressed="' + (isFav ? 'true' : 'false') + '" aria-label="' + escapeHtml(canvasLabel('save-wishlist', 'Save to wishlist')) + '">' + ICONS.heart + '</button>' +
            '</article>'
        );
    }

    // Last page of results, so switching views can redraw it without refetching.
    var lastRendered = null;

    function showListMessage(text) {
        if (resultsList) {
            resultsList.innerHTML = '<p class="properties-split__empty">' + escapeHtml(text) + '</p>';
        }
    }

    function renderResultsList(properties, suggestions) {
        if (!resultsList) {
            return;
        }

        lastRendered = { properties: properties, suggestions: suggestions };

        if (!properties.length) {
            showListMessage(canvasLabel('no-results', 'No properties found matching your search criteria.'));
            // Similar listings are shown full width under the map, not in
            // this list - point there when there are any.
            if (renderSuggestions(suggestions)) {
                resultsList.insertAdjacentHTML('beforeend',
                    '<button type="button" class="properties-split__see-similar" data-scroll-suggestions>' +
                    escapeHtml(canvasLabel('see-similar', 'See similar properties below')) + '</button>');
            }
            return;
        }

        resultsList.innerHTML = properties.map(isListView() ? buildGridCardHtml : buildResultCardHtml).join('');
        if (activeId !== null) {
            var activeCard = cardFor(activeId);
            if (activeCard) {
                activeCard.classList.add('is-active');
            }
        }
        renderSuggestions(null);
    }

    // "suggestions" is the progressively-broadened result set the server
    // sends only when the exact search came back empty.
    function renderSuggestions(suggestions) {
        if (!suggestionsSection) {
            return false;
        }

        if (!suggestions || !suggestions.data || !suggestions.data.length) {
            suggestionsSection.style.display = 'none';
            return false;
        }

        if (suggestionsText) {
            suggestionsText.textContent = suggestions.text;
        }
        if (suggestionsList) {
            suggestionsList.innerHTML = suggestions.data.map(buildResultCardHtml).join('');
        }

        suggestionsSection.style.display = '';
        return true;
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

    // Hover from the list: a single pin lights up; a pin merged into a
    // cluster makes that cluster's bubble grow instead.
    var hoveredBubble = null;

    function clearHoverBubble() {
        if (hoveredBubble) {
            hoveredBubble.el.classList.remove('is-hover');
            hoveredBubble.icon.style.zIndex = hoveredBubble.z;
            hoveredBubble = null;
        }
    }

    function setHoverPin(id, on) {
        clearHoverBubble();
        var marker = markersById[id];
        if (!marker) {
            return;
        }
        var visible = clusterGroup.getVisibleParent ? clusterGroup.getVisibleParent(marker) : marker;
        if (!visible || visible === marker) {
            if (on || String(activeId) !== String(id)) {
                setPinActive(id, on);
            }
            return;
        }
        if (on && visible._icon) {
            var el = visible._icon.querySelector('.gp-pin');
            if (el) {
                hoveredBubble = { el: el, icon: visible._icon, z: visible._icon.style.zIndex };
                el.classList.add('is-hover');
                visible._icon.style.zIndex = 100000;
            }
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
            if (scrollIntoView && scrollPane) {
                // Scroll the list pane only (not the page).
                var top = Math.max(0, scrollPane.scrollTop + card.getBoundingClientRect().top - scrollPane.getBoundingClientRect().top - 12);
                var startTop = scrollPane.scrollTop;
                scrollPane.scrollTo({ top: top, behavior: 'smooth' });
                // Some browsers/settings skip smooth scrolling entirely -
                // jump there if it hasn't started moving.
                setTimeout(function () {
                    if (scrollPane.scrollTop === startTop && startTop !== top) {
                        scrollPane.scrollTop = top;
                    }
                }, 400);
            }
        }
    }

    var POPUP_LOADING_HTML = '<div class="properties-map-popup properties-map-popup--loading">Loading...</div>';
    var pinDetailsCache = {};

    function loadPinDetails(id, popup) {
        var cached = pinDetailsCache[id];

        if (cached && cached.data) {
            popup.setContent(buildPopupHtml(cached.data));
            popup.update();
            return;
        }

        if (!cached) {
            pinDetailsCache[id] = cached = {
                request: getJson(new URLSearchParams({ type: 'map-pin', id: id }))
                    .then(function (json) {
                        if (!json || json.error || !json.data) {
                            throw new Error('not found');
                        }
                        cached.data = json.data;
                        return json.data;
                    })
            };
        }

        cached.request
            .then(function (data) {
                if (popup.isOpen()) {
                    popup.setContent(buildPopupHtml(data));
                    popup.update();
                }
            })
            .catch(function () {
                delete pinDetailsCache[id];
                if (popup.isOpen()) {
                    popup.setContent('<div class="properties-map-popup properties-map-popup--loading">Details unavailable.</div>');
                }
            });
    }

    function makePinMarker(property, lat, lng) {
        // Pins arrive as just id + coordinates; the popup's details
        // are fetched the first time it opens (see loadPinDetails).
        var marker = L.marker([lat, lng], { icon: String(activeId) === String(property.id) ? singleIconActive : singleIcon, keyboard: true })
            .bindPopup(POPUP_LOADING_HTML, {
                minWidth: 230,
                maxWidth: 230,
                // Scopes the popup-width override in properties-map.css
                // (style.css forces a global .leaflet-popup width).
                className: 'properties-map-popup-leaflet'
            });

        marker.on('click', function () {
            showCardFor(property.id);
        });

        marker.on('popupopen', function (event) {
            loadPinDetails(property.id, event.popup);
        });

        return marker;
    }

    // The server's markers for the current view: `pins` (every match in
    // view, clustered client-side as before) or `clusters` (area counts
    // when there are too many to send). Pins still in view keep their
    // marker, so an open popup or the active pin survives a pan.
    function renderPins(result, isNewSearch) {
        result = result || {};

        if (isNewSearch) {
            // Different filters: none of the previous markers carry over.
            clusterGroup.clearLayers();
            markersById = {};
            activeId = null;
            pinCount = Number(result.total) || 0;
            searchExtent = result.extent || null;
            pendingFit = pinCount > 0;
        }

        areaLayer.clearLayers();
        var pins = result.mode === 'pins' && Array.isArray(result.pins) ? result.pins : [];

        // Same order as the list pages (shared filters + sort), so a pin's
        // position tells us which page its card is on.
        pinOrder = [];
        pinPos = {};
        var keep = {};
        var added = [];

        pins.forEach(function (property) {
            var lat = parseFloat(property.latitude);
            var lng = parseFloat(property.longitude);
            if (!lat || !lng) {
                return;
            }
            var id = String(property.id);
            pinOrder.push(id);
            pinPos[id] = [lat, lng];
            keep[id] = true;
            if (!markersById[id]) {
                markersById[id] = makePinMarker(property, lat, lng);
                added.push(markersById[id]);
            }
        });

        var removed = [];
        Object.keys(markersById).forEach(function (id) {
            if (!keep[id]) {
                removed.push(markersById[id]);
                delete markersById[id];
            }
        });

        if (clusterGroup.removeLayers) {
            clusterGroup.removeLayers(removed);
            clusterGroup.addLayers(added);
        } else {
            removed.forEach(function (m) { clusterGroup.removeLayer(m); });
            added.forEach(function (m) { clusterGroup.addLayer(m); });
        }

        if (result.mode === 'clusters' && Array.isArray(result.clusters)) {
            result.clusters.forEach(function (cell) {
                var b = cell.bounds || [];
                var marker = L.marker([cell.latitude, cell.longitude], { icon: areaIcon(cell.count), keyboard: true });
                marker.on('click', function () {
                    if (b.length === 4 && (b[0] !== b[2] || b[1] !== b[3])) {
                        map.fitBounds([[b[0], b[1]], [b[2], b[3]]], { padding: [40, 40], maxZoom: 16 });
                    } else {
                        map.setView([cell.latitude, cell.longitude], Math.min(map.getZoom() + 3, 16));
                    }
                });
                areaLayer.addLayer(marker);
            });
        }

        if (isNewSearch) {
            fitPinsIfVisible();
        }
    }

    // Whole-search extent, for fitting the map to a new search and "Show all".
    var searchExtent = null;

    function extentBounds() {
        if (!searchExtent) {
            return null;
        }
        var e = searchExtent;
        if (e.south === e.north && e.west === e.east) {
            return L.latLng(e.south, e.west).toBounds(2000);
        }
        return L.latLngBounds([e.south, e.west], [e.north, e.east]);
    }

    // A hidden map (list view) has no size, so fitting the pins then would
    // pick a wrong zoom - wait until the map is shown again.
    var pendingFit = false;

    function fitPinsIfVisible() {
        if (!pendingFit || !canvas.clientWidth || !canvas.clientHeight) {
            return;
        }
        pendingFit = false;
        // A drawn boundary is what the visitor asked to look at - keep it in view.
        // Not animated, so the list can read the new view straight away.
        var target = boundaryLayer ? boundaryLayer.getBounds() : extentBounds();
        if (target) {
            map.fitBounds(target, { maxZoom: 13, padding: [40, 40], animate: false });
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
            setHoverPin(card.getAttribute('data-id'), true);
        });

        listPane.addEventListener('mouseout', function (event) {
            var card = event.target.closest('.property-row');
            if (!card || (event.relatedTarget && card.contains(event.relatedTarget))) {
                return;
            }
            card.classList.remove('is-hover');
            setHoverPin(card.getAttribute('data-id'), false);
        });

        // Wishlist hearts - same endpoint/contract as the property detail
        // page's handler (property.blade.php).
        var onFavClick = function (event) {
            var button = event.target.closest('.property-row__fav, .property-card__fav');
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
                        // login_url returns here (filters kept); the favourite is saved on login.
                        window.location.href = (json.data && json.data.login_url) || loginUrl;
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
                    // Cached results still carry the old favourite_ids.
                    clearResultsCache();
                    document.querySelectorAll('.property-row__fav[data-id="' + id + '"], .property-card__fav[data-id="' + id + '"]').forEach(function (el) {
                        el.classList.toggle('is-active', newState);
                        el.setAttribute('aria-pressed', newState ? 'true' : 'false');
                    });
                })
                .catch(function () {})
                .then(function () {
                    delete button.dataset.loading;
                });
        };

        listPane.addEventListener('click', onFavClick);
        if (suggestionsSection) {
            suggestionsSection.addEventListener('click', onFavClick);
        }

        // "Explore More Properties" (server-rendered, same cards).
        var exploreSection = document.getElementById('properties-explore');
        if (exploreSection) {
            exploreSection.addEventListener('click', onFavClick);
        }

        // "See similar properties below" in an empty list.
        listPane.addEventListener('click', function (event) {
            if (event.target.closest('[data-scroll-suggestions]') && suggestionsSection) {
                suggestionsSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    }

    // ---------------------------------------------------------------
    // Fetching: one page of cards for the list, every match for the map
    // ---------------------------------------------------------------
    // Map view's side list: 10 rows. List view's grid: 12 cards, which
    // fills 2-, 3- and 4-column rows evenly.
    var PER_PAGE_MAP = 10;
    var PER_PAGE_LIST = 12;

    function perPage() {
        return isListView() ? PER_PAGE_LIST : PER_PAGE_MAP;
    }
    var currentParams = null;   // filters of the last search (URLSearchParams)
    var currentPage = 1;
    var lastPage = 1;
    var pinOrder = [];
    var pinPos = {};            // id -> [lat, lng] of the pins loaded for this view
    var pinCount = 0;           // the search's matches with coordinates (all of them, not just in view)
    var pinsArea = null;        // L.LatLngBounds the loaded pins / clusters cover (view + margin)
    var pinsZoom = null;        // zoom they were loaded at
    var pinsMode = null;        // 'pins' (every match in pinsArea) or 'clusters'
    var pinsRequestId = 0;

    // Pins are loaded for the view plus a margin, so small pans (a popup
    // nudging the map, a drag) don't reload them. Reload when the view
    // leaves that area, or - for area clusters - when the zoom changes.
    function pinsNeedReload() {
        if (!pinsArea) {
            return true;
        }
        if (!pinsArea.contains(map.getBounds())) {
            return true;
        }
        return pinsMode === 'clusters' && map.getZoom() !== pinsZoom;
    }
    var pinsPending = false;    // a search's pins are still loading
    var searchToken = 0;
    var listBoundsKey = null;   // map area the list currently reflects (null = all)
    var listRequestId = 0;

    // ---------------------------------------------------------------
    // The list follows the map: in map view it holds only the listings
    // inside the visible map area (sent as bounds=south,west,north,east).
    // List view (no map on screen) shows every match.
    // ---------------------------------------------------------------
    function currentBounds() {
        if (isListView() || !canvas.clientWidth || !canvas.clientHeight) {
            return null;
        }
        return boundsKeyOf(map.getBounds());
    }

    function boundsKeyOf(b) {
        var west = b.getWest();
        var east = b.getEast();
        if (east - west >= 360) {
            west = -180;
            east = 180;
        } else {
            west = L.Util.wrapNum(west, [-180, 180], true);
            east = L.Util.wrapNum(east, [-180, 180], true);
        }
        return [Math.max(-90, b.getSouth()), west, Math.min(90, b.getNorth()), east].map(function (n) {
            return n.toFixed(5);
        }).join(',');
    }

    // Same inclusive test as the server's bounds filter.
    function pinIdsInBounds(key) {
        if (!key) {
            return pinOrder;
        }
        var b = key.split(',').map(parseFloat);
        return pinOrder.filter(function (id) {
            var pos = pinPos[id];
            if (!pos || pos[0] < b[0] || pos[0] > b[2]) {
                return false;
            }
            return b[1] <= b[3] ? (pos[1] >= b[1] && pos[1] <= b[3]) : (pos[1] >= b[1] || pos[1] <= b[3]);
        });
    }

    // "in this map area · Show all 1,925" under the total, while the map
    // hides some of the matches.
    var scopeEl = document.getElementById('properties-results-scope');

    function renderScope(total) {
        if (!scopeEl) {
            return;
        }
        if (!listBoundsKey || total >= pinCount) {
            scopeEl.hidden = true;
            scopeEl.innerHTML = '';
            return;
        }
        scopeEl.innerHTML = escapeHtml(canvasLabel('in-view', 'in this map area')) + ' &middot; ' +
            '<button type="button" class="properties-split__show-all">' +
            escapeHtml(canvasLabel('show-all', 'Show all :count').replace(':count', Number(pinCount).toLocaleString())) +
            '</button>';
        scopeEl.hidden = false;
    }

    if (scopeEl) {
        scopeEl.addEventListener('click', function (event) {
            var target = extentBounds();
            if (event.target.closest('.properties-split__show-all') && pinCount && target) {
                map.fitBounds(target, { maxZoom: 13, padding: [40, 40] });
            }
        });
    }

    // Zoom / pan / resize: reload the list for the new area, staying on
    // the selected listing's page while it's still in view (a clicked
    // pin's popup pans the map too).
    var viewTimer = null;

    function onViewChanged() {
        if (!currentParams || pinsPending || drawing) {
            return;
        }
        var key = currentBounds();
        if (!key) {
            return;
        }
        if (pinCount && pinsNeedReload()) {
            loadPins(false);
        }
        if (key === listBoundsKey) {
            return;
        }
        var keep = activeId;
        var page = 1;
        if (keep !== null) {
            var index = pinIdsInBounds(key).indexOf(String(keep));
            if (index !== -1) {
                page = Math.floor(index / perPage()) + 1;
            } else {
                keep = null;
            }
        }
        loadPage(page, { quiet: true }).then(function () {
            if (keep !== null && cardFor(keep)) {
                setActive(keep, true);
            }
        });
    }

    map.on('moveend', function () {
        clearTimeout(viewTimer);
        viewTimer = setTimeout(onViewChanged, 350);
    });

    function fetchJson(params) {
        return fetch(ajaxUrl + '?' + params.toString(), {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            credentials: 'same-origin'
        }).then(function (res) { return res.json(); });
    }

    // Search results (list pages + pins) are kept for a few minutes in
    // sessionStorage - per tab, so property page -> Back and re-running a
    // recent search render instantly, and nothing is shared between tabs,
    // visitors or incognito. Requests already in flight are shared too, so
    // a prefetch (see initLocationSuggestions) and the click that follows
    // make one request. Favourite toggles clear it (responses carry
    // favourite_ids).
    var RESULTS_CACHE_KEY = 'gp.resultsCache.v1';
    var RESULTS_CACHE_TTL = 5 * 60 * 1000;
    var RESULTS_CACHE_MAX = 12;
    var resultsCache = {};
    var resultsInFlight = {};

    try {
        resultsCache = JSON.parse(window.sessionStorage.getItem(RESULTS_CACHE_KEY) || '{}') || {};
    } catch (e) {
        resultsCache = {};
    }

    function cacheKey(params) {
        var pairs = [];
        params.forEach(function (value, key) {
            pairs.push([key, value]);
        });
        pairs.sort(function (a, b) {
            return a[0] === b[0] ? (a[1] < b[1] ? -1 : 1) : (a[0] < b[0] ? -1 : 1);
        });
        // Cards carry translated text (badges, area units), so a language
        // switch mid-session mustn't reuse the other language's results -
        // nor (SCRUM-129) a top-bar area unit or currency switch: areas,
        // prices and the area / price filters all follow those.
        var unitEl = document.querySelector('[data-area-unit]');
        var currencyEl = document.querySelector('[data-currency]');
        var display = (unitEl ? unitEl.getAttribute('data-area-unit') : '') + ',' + (currencyEl ? currencyEl.getAttribute('data-currency') : '');
        return (document.documentElement.lang || '') + '|' + display + '|' + pairs.map(function (pair) {
            return encodeURIComponent(pair[0]) + '=' + encodeURIComponent(pair[1]);
        }).join('&');
    }

    function persistResultsCache() {
        try {
            window.sessionStorage.setItem(RESULTS_CACHE_KEY, JSON.stringify(resultsCache));
        } catch (e) {
            // Storage full or blocked - keep only the in-memory copy.
            try {
                window.sessionStorage.removeItem(RESULTS_CACHE_KEY);
            } catch (ignore) { /* ignore */ }
        }
    }

    function clearResultsCache() {
        resultsCache = {};
        persistResultsCache();
    }

    function getJson(params) {
        if (params.get('type') !== 'mapsearch') {
            return fetchJson(params);
        }

        var key = cacheKey(params);
        var hit = resultsCache[key];
        if (hit && Date.now() - hit.t < RESULTS_CACHE_TTL) {
            return Promise.resolve(hit.data);
        }
        if (resultsInFlight[key]) {
            return resultsInFlight[key];
        }

        resultsInFlight[key] = fetchJson(params)
            .then(function (json) {
                if (json && Array.isArray(json.data) && !json.error) {
                    var now = Date.now();
                    resultsCache[key] = { t: now, data: json };
                    // Drop expired entries, then the oldest beyond the cap.
                    var keys = Object.keys(resultsCache).filter(function (k) {
                        if (now - resultsCache[k].t >= RESULTS_CACHE_TTL) {
                            delete resultsCache[k];
                            return false;
                        }
                        return true;
                    }).sort(function (a, b) { return resultsCache[a].t - resultsCache[b].t; });
                    while (keys.length > RESULTS_CACHE_MAX) {
                        delete resultsCache[keys.shift()];
                    }
                    persistResultsCache();
                }
                return json;
            })
            .then(function (json) {
                delete resultsInFlight[key];
                return json;
            }, function (error) {
                delete resultsInFlight[key];
                throw error;
            });

        return resultsInFlight[key];
    }

    function withParams(extra) {
        var params = new URLSearchParams(currentParams);
        Object.keys(extra).forEach(function (key) {
            params.set(key, extra[key]);
        });
        return params;
    }

    // Reflect the list page in the address bar (dropped for page 1) so a
    // reload or shared link opens the same page.
    function syncPageInUrl(page) {
        var query = new URLSearchParams(window.location.search);
        if (page > 1) {
            query.set('page', page);
        } else {
            query.delete('page');
        }
        var qs = query.toString();
        history.replaceState(null, '', window.location.pathname + (qs ? '?' + qs : ''));
    }

    var totalEl = document.getElementById('properties-results-total');
    function setTotal(n) {
        if (totalEl) {
            totalEl.textContent = Number(n).toLocaleString();
        }
    }

    // opts.quiet: the map moved - dim the current rows instead of
    // replacing them with "Searching..." while the new area loads.
    function loadPage(page, opts) {
        var requestId = ++listRequestId;
        // No pins (an empty search) - nothing to narrow, and the full
        // request is what brings back "You might also be interested in".
        var bounds = pinCount ? currentBounds() : null;
        listBoundsKey = bounds;

        if (opts && opts.quiet && resultsList) {
            resultsList.classList.add('is-loading');
        } else {
            showListMessage(canvasLabel('searching', 'Searching...'));
        }
        if (suggestionsSection) {
            suggestionsSection.style.display = 'none';
        }

        var extra = { page: page, per_page: perPage() };
        if (bounds) {
            extra.bounds = bounds;
        }

        return getJson(withParams(extra))
            .then(function (json) {
                if (requestId !== listRequestId) {
                    return null; // a newer page/search was requested meanwhile
                }
                if (resultsList) {
                    resultsList.classList.remove('is-loading');
                }

                var meta = (json && json.meta) || {};

                // Asked for a page past the end (e.g. an old ?page= link):
                // fall back to the last real page.
                if (meta.last_page && page > meta.last_page && meta.total > 0) {
                    return loadPage(meta.last_page, opts);
                }

                var data = json && Array.isArray(json.data) ? json.data : [];
                favouriteIds = {};
                ((json && json.favourite_ids) || []).forEach(function (fid) {
                    favouriteIds[fid] = true;
                });

                currentPage = meta.current_page || page;
                lastPage = meta.last_page || 1;

                setTotal(meta.total || 0);
                renderScope(meta.total || 0);
                renderResultsList(data, json && json.suggestions);
                if (!data.length && bounds && pinCount) {
                    // The search has matches, just not in this part of the map.
                    showListMessage(canvasLabel('empty-view', 'No properties in this part of the map. Zoom out or move the map to see more.'));
                }
                renderPager(meta);
                syncPageInUrl(data.length ? currentPage : 1);
                if (scrollPane) {
                    scrollPane.scrollTop = 0;
                }
                return json;
            })
            .catch(function () {
                if (requestId === listRequestId) {
                    if (resultsList) {
                        resultsList.classList.remove('is-loading');
                    }
                    setTotal(0);
                    renderScope(0);
                    renderResultsList([]);
                    renderPager(null);
                }
                return null;
            });
    }

    // isNewSearch: no bounds - the response brings the search's total and
    // extent (the map then fits to it, and its moveend loads the pins for
    // the fitted view). Otherwise just the markers for the visible area.
    function loadPins(isNewSearch) {
        var requestId = ++pinsRequestId;
        var zoom = map.getZoom();
        var extra = { pins: 1, zoom: zoom };
        var area = null;
        if (!isNewSearch && currentBounds()) {
            area = map.getBounds().pad(0.5);
            extra.bounds = boundsKeyOf(area);
        }
        pinsArea = null; // until this response is drawn

        return getJson(withParams(extra))
            .then(function (json) {
                if (requestId === pinsRequestId) {
                    var data = json && json.data && !Array.isArray(json.data) ? json.data : {};
                    renderPins(data, isNewSearch);
                    pinsArea = area;
                    pinsZoom = zoom;
                    pinsMode = data.mode || null;
                }
            })
            .catch(function () {
                if (requestId === pinsRequestId) {
                    renderPins({}, isNewSearch);
                }
            });
    }

    function runSearch(params, page) {
        currentParams = new URLSearchParams(params);
        currentParams.delete('page');
        currentParams.delete('per_page');
        currentParams.delete('pins');
        currentParams.delete('bounds');

        var token = ++searchToken;
        pinsPending = true;
        var pinsLoaded = loadPins(true).then(function () {
            if (token === searchToken) {
                pinsPending = false;
            }
        });

        // List view: no map area to wait for.
        if (isListView()) {
            return loadPage(page || 1);
        }

        // Map view: the pins decide the map area, which decides the list.
        ++listRequestId; // drop any list load still in flight
        showListMessage(canvasLabel('searching', 'Searching...'));
        return pinsLoaded.then(function () {
            return token === searchToken ? loadPage(page || 1) : null;
        });
    }

    // Pin clicked: highlight its card, switching to the card's page first
    // when it isn't on the page being shown.
    function showCardFor(id) {
        var index = pinIdsInBounds(listBoundsKey).indexOf(String(id));
        var page = index === -1 ? currentPage : Math.floor(index / perPage()) + 1;

        if (page === currentPage || cardFor(id)) {
            setActive(id, true);
            return;
        }

        activeId = null;
        loadPage(page).then(function () {
            setActive(id, true);
        });
    }

    // ---------------------------------------------------------------
    // Pager
    // ---------------------------------------------------------------
    var CHEVRON_LEFT = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>';
    var CHEVRON_RIGHT = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>';

    function label(key, replacements) {
        var text = (pager && pager.getAttribute('data-label-' + key)) || '';
        // Longest name first, so ":to" can't eat the start of ":total".
        Object.keys(replacements || {}).sort(function (a, b) {
            return b.length - a.length;
        }).forEach(function (name) {
            text = text.replace(':' + name, replacements[name]);
        });
        return escapeHtml(text);
    }

    // First, last, current ±1, with "…" for the gaps: 1 … 4 [5] 6 … 13
    function pageList(current, last) {
        var pages = [];
        for (var p = 1; p <= last; p++) {
            if (p === 1 || p === last || Math.abs(p - current) <= 1) {
                pages.push(p);
            } else if (pages[pages.length - 1] !== '…') {
                pages.push('…');
            }
        }
        return pages;
    }

    // "Go to page [select] of N" - jump straight to any page.
    function jumpHtml(current, last) {
        if (last < 2) {
            return '';
        }
        var options = '';
        for (var p = 1; p <= last; p++) {
            options += '<option value="' + p + '"' + (p === current ? ' selected' : '') + '>' + p + '</option>';
        }
        return '<div class="properties-pager__jump">' +
            '<label for="properties-pager-select">' + label('jump') + '</label>' +
            '<select id="properties-pager-select" class="properties-pager__select">' + options + '</select>' +
            '<span>' + label('of', { last: last }) + '</span>' +
            '</div>';
    }

    function renderPager(meta) {
        if (!pager) {
            return;
        }

        if (!meta || !meta.total) {
            pager.hidden = true;
            pager.innerHTML = '';
            return;
        }

        var current = meta.current_page || 1;
        var last = meta.last_page || 1;

        var numbers = pageList(current, last).map(function (p) {
            if (p === '…') {
                return '<span class="properties-pager__gap" aria-hidden="true">…</span>';
            }
            return '<button type="button" class="properties-pager__btn properties-pager__num" data-page="' + p + '"' +
                (p === current ? ' aria-current="page"' : ' aria-label="' + (label('page-n', { number: p }) || ('Page ' + p)) + '"') + '>' + p + '</button>';
        }).join('');

        pager.innerHTML =
            '<p class="properties-pager__summary">' +
            (meta.total === 1 ? label('summary-one') : label('summary', { from: meta.from || 0, to: meta.to || 0, total: meta.total })) +
            ' &middot; <strong>' + label('page', { current: current, last: last }) + '</strong>' +
            '</p>' +
            '<div class="properties-pager__controls">' +
            '<button type="button" class="properties-pager__btn properties-pager__prev" data-page="' + (current - 1) + '"' +
            (current <= 1 ? ' disabled' : '') + '>' + CHEVRON_LEFT + label('prev') + '</button>' +
            numbers +
            '<button type="button" class="properties-pager__btn properties-pager__next" data-page="' + (current + 1) + '"' +
            (current >= last ? ' disabled' : '') + '>' + label('next') + CHEVRON_RIGHT + '</button>' +
            '</div>' +
            jumpHtml(current, last);
        pager.hidden = false;
    }

    // In list view the page scrolls (no scroll pane of its own): bring the
    // top of the results back into view when the visitor changes page.
    function goToPage(page) {
        if (isListView() && split.getBoundingClientRect().top < 0) {
            split.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
        loadPage(page);
    }

    if (pager) {
        pager.addEventListener('click', function (event) {
            var button = event.target.closest('button[data-page]');
            if (!button || button.disabled || button.hasAttribute('aria-current')) {
                return;
            }
            var page = parseInt(button.getAttribute('data-page'), 10);
            if (page >= 1 && page <= lastPage && currentParams) {
                goToPage(page);
            }
        });

        pager.addEventListener('change', function (event) {
            if (!event.target.matches('.properties-pager__select')) {
                return;
            }
            var page = parseInt(event.target.value, 10);
            if (page >= 1 && page <= lastPage && page !== currentPage && currentParams) {
                goToPage(page);
            }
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
        // In list view the list is full width - fall back to the CSS default.
        apply(saved > 0 ? saved : (isListView() ? 400 : currentWidth()), false);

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
            if (isListView()) {
                return;
            }
            if (desktop.matches) {
                apply(currentWidth(), false);
            } else {
                refreshMap();
            }
        });
    })();

    // ---------------------------------------------------------------
    // Map | List view toggle
    // ---------------------------------------------------------------
    var VIEW_STORAGE_KEY = 'gp.propertiesView';
    var toggleButtons = split ? split.querySelectorAll('.properties-view-toggle__btn') : [];

    function setView(view, save) {
        view = view === 'list' ? 'list' : 'map';
        var changed = isListView() !== (view === 'list');

        if (split) {
            split.setAttribute('data-view', view);
        }
        Array.prototype.forEach.call(toggleButtons, function (button) {
            button.setAttribute('aria-pressed', button.getAttribute('data-view') === view ? 'true' : 'false');
        });
        // Empty for the default (map) so it stays out of the URL.
        if (viewInput) {
            viewInput.value = view === 'list' ? 'list' : '';
        }

        var query = new URLSearchParams(window.location.search);
        if (view === 'list') {
            query.set('view', 'list');
        } else {
            query.delete('view');
        }
        var qs = query.toString();
        history.replaceState(null, '', window.location.pathname + (qs ? '?' + qs : ''));

        if (save) {
            try {
                window.localStorage.setItem(VIEW_STORAGE_KEY, view);
            } catch (e) { /* storage unavailable - choice just isn't remembered */ }
        }

        // Show the map (and fit pins that arrived while it was hidden)
        // first, so the list reads the right map area.
        if (view === 'map') {
            map.invalidateSize({ pan: false });
            fitPinsIfVisible();
        }

        // List view holds every match, map view only what's on the map -
        // different sets, so start again from page 1.
        if (changed && currentParams && !pinsPending) {
            loadPage(1);
        } else if (changed && lastRendered && !currentParams) {
            renderResultsList(lastRendered.properties, lastRendered.suggestions);
        }
    }

    Array.prototype.forEach.call(toggleButtons, function (button) {
        button.addEventListener('click', function () {
            setView(button.getAttribute('data-view'), true);
        });
    });

    // ?view= in the URL (also rendered server-side) wins, then the
    // visitor's last choice, then the map.
    (function initView() {
        var fromUrl = new URLSearchParams(window.location.search).get('view');
        var saved = null;
        if (!fromUrl) {
            try {
                saved = window.localStorage.getItem(VIEW_STORAGE_KEY);
            } catch (e) { /* ignore */ }
        }
        setView(fromUrl || saved || 'map', false);
    })();

    // ---------------------------------------------------------------
    // Custom boundary: click points on the map to outline an area and
    // search only inside it. Sent as boundary=lat,lng|lat,lng|... (a
    // hidden form field, so list, pins, the Filters count and the URL all
    // carry it). While it's set, the location box reads "Custom Boundary"
    // and is disabled; its x clears the boundary and searches again.
    // ---------------------------------------------------------------
    var MAX_BOUNDARY_POINTS = 100;
    var BOUNDARY_STYLE = { color: '#2e8b22', weight: 3, fillColor: '#2e8b22', fillOpacity: 0.12 };
    var boundaryLayer = null;
    var boundaryInput = document.getElementById('properties-boundary-input');
    var boundaryClear = document.getElementById('properties-boundary-clear');
    var locationBox = document.getElementById('properties-search-location');

    function canvasLabel(key, fallback) {
        return canvas.getAttribute('data-label-' + key) || fallback;
    }

    function serializeBoundary(latlngs) {
        return latlngs.map(function (latlng) {
            var p = L.latLng(latlng).wrap();
            return p.lat.toFixed(6) + ',' + p.lng.toFixed(6);
        }).join('|');
    }

    function parseBoundary(value) {
        var points = String(value || '').split('|').map(function (pair) {
            var parts = pair.split(',');
            var lat = parseFloat(parts[0]);
            var lng = parseFloat(parts[1]);
            return parts.length === 2 && !isNaN(lat) && !isNaN(lng) ? L.latLng(lat, lng) : null;
        });
        return points.length >= 3 && points.indexOf(null) === -1 ? points : null;
    }

    function syncUrlFromForm() {
        if (!searchForm) {
            return;
        }
        var raw = buildRawQueryParams(searchForm);
        history.replaceState(null, '', window.location.pathname + (raw.toString() ? '?' + raw.toString() : ''));
    }

    function showBoundary(latlngs) {
        if (boundaryLayer) {
            map.removeLayer(boundaryLayer);
        }
        boundaryLayer = L.polygon(latlngs, BOUNDARY_STYLE).addTo(map);
        boundaryLayer.bringToBack();
        if (canvas.clientWidth && canvas.clientHeight) {
            map.fitBounds(boundaryLayer.getBounds(), { padding: [40, 40] });
        }
        drawControl.refresh();
    }

    // Reflects the boundary in the search bar (no search run here).
    function setBoundaryField(value) {
        if (boundaryInput) {
            boundaryInput.value = value;
        }
        if (locationBox) {
            if (value) {
                locationBox.value = locationBox.getAttribute('data-boundary-label') || 'Custom Boundary';
                locationBox.disabled = true;
                locationBox.classList.add('is-boundary');
            } else if (locationBox.disabled) {
                locationBox.value = '';
                locationBox.disabled = false;
                locationBox.classList.remove('is-boundary');
            }
        }
        refreshClearButton();
        if (value && searchForm) {
            // The boundary is the location now - drop a city/area handed
            // over from the home page.
            searchForm.querySelectorAll('[data-passthrough="city_id"], [data-passthrough="keyword"]').forEach(function (el) {
                el.remove();
            });
        }
    }

    function searchAgain() {
        syncUrlFromForm();
        runSearch(buildSearchParams(searchForm), 1);
    }

    // SCRUM-129 - a top-bar area unit switch (no reload; site-header.js
    // already rewrote the shown areas and the Filters modal labels). Typed
    // Plot / Covered Area ranges were in the old unit: convert them so they
    // still mean the same size, and search again - the server reads the new
    // unit from the visitor's cookie.
    document.addEventListener('gp:area-unit-change', function (event) {
        var units = event.detail && event.detail.units;
        var from = units && units[event.detail.from];
        var to = units && units[event.detail.to];
        var changed = false;

        if (!from || !to) {
            return;
        }
        document.querySelectorAll('[data-area-input]').forEach(function (input) {
            var value = parseFloat(input.value);
            if (!isNaN(value)) {
                input.value = String(Math.round(value * from.factor / to.factor * 100) / 100);
                changed = changed || !input.disabled;
            }
        });
        if (changed) {
            searchAgain();
        }
    });

    function applyBoundary(latlngs) {
        showBoundary(latlngs);
        setBoundaryField(serializeBoundary(latlngs));
        searchAgain();
    }

    function clearBoundary() {
        if (boundaryLayer) {
            map.removeLayer(boundaryLayer);
            boundaryLayer = null;
        }
        setBoundaryField('');
        drawControl.refresh();
        searchAgain();
    }

    // The x in the location box clears whatever it holds - a drawn
    // boundary, or typed / picked text (with any city/area that came with
    // it) - and searches again in place.
    function refreshClearButton() {
        if (boundaryClear) {
            var hasBoundary = !!(boundaryInput && boundaryInput.value);
            var hasText = !!(locationBox && locationBox.value.trim());
            boundaryClear.hidden = !(hasBoundary || hasText);
        }
    }

    function clearLocation() {
        if (locationBox) {
            locationBox.value = '';
        }
        if (searchForm) {
            searchForm.querySelectorAll('[data-passthrough="city_id"], [data-passthrough="keyword"]').forEach(function (el) {
                el.remove();
            });
        }
        refreshClearButton();
        searchAgain();
    }

    if (locationBox) {
        locationBox.addEventListener('input', refreshClearButton);
    }

    if (boundaryClear) {
        boundaryClear.addEventListener('click', function (event) {
            event.preventDefault();
            if (boundaryInput && boundaryInput.value) {
                clearBoundary();
            } else {
                clearLocation();
            }
            if (locationBox) {
                locationBox.focus();
            }
        });
    }

    // --- Drawing mode ---
    var drawing = null; // { points, vertices, line, guide } while drawing

    function stopDrawing() {
        if (!drawing) {
            return;
        }
        map.removeLayer(drawing.vertices);
        map.removeLayer(drawing.line);
        map.removeLayer(drawing.guide);
        map.off('click', onDrawClick);
        map.off('mousemove', onDrawMove);
        map.off('dblclick', onDrawDblClick);
        document.removeEventListener('keydown', onDrawKey, true);
        map.doubleClickZoom.enable();
        canvas.classList.remove('is-drawing');
        if (boundaryLayer) {
            boundaryLayer.setStyle({ opacity: 1, fillOpacity: BOUNDARY_STYLE.fillOpacity });
        }
        drawing = null;
        drawControl.refresh();
    }

    function finishDrawing() {
        if (!drawing || drawing.points.length < 3) {
            return;
        }
        var points = drawing.points.slice();
        stopDrawing();
        applyBoundary(points);
    }

    function redrawSketch() {
        drawing.vertices.clearLayers();
        drawing.points.forEach(function (latlng, index) {
            var vertex = L.circleMarker(latlng, {
                radius: index === 0 ? 7 : 5,
                color: '#2e8b22',
                weight: 2,
                fillColor: '#ffffff',
                fillOpacity: 1,
                bubblingMouseEvents: false,
                className: index === 0 ? 'gp-draw-vertex gp-draw-vertex--first' : 'gp-draw-vertex'
            });
            if (index === 0) {
                vertex.on('click', function () {
                    finishDrawing();
                });
            }
            drawing.vertices.addLayer(vertex);
        });
        drawing.line.setLatLngs(drawing.points);
        drawing.guide.setLatLngs([]);
        drawControl.refresh();
    }

    function onDrawClick(event) {
        var last = drawing.points[drawing.points.length - 1];
        // The two clicks of a double-click land on the same spot - only one point.
        if (last && map.latLngToContainerPoint(last).distanceTo(event.containerPoint) < 6) {
            return;
        }
        drawing.points.push(event.latlng);
        redrawSketch();
        if (drawing.points.length >= MAX_BOUNDARY_POINTS) {
            finishDrawing();
        }
    }

    function onDrawMove(event) {
        var last = drawing.points[drawing.points.length - 1];
        drawing.guide.setLatLngs(last ? [last, event.latlng, drawing.points[0]] : []);
    }

    function onDrawDblClick() {
        finishDrawing();
    }

    function undoPoint() {
        if (drawing && drawing.points.length) {
            drawing.points.pop();
            redrawSketch();
        }
    }

    function onDrawKey(event) {
        var tag = event.target && event.target.tagName;
        if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') {
            return;
        }
        if (event.key === 'Escape') {
            event.preventDefault();
            stopDrawing();
        } else if (event.key === 'Backspace' || event.key === 'Delete') {
            event.preventDefault();
            undoPoint();
        } else if (event.key === 'Enter') {
            event.preventDefault();
            finishDrawing();
        }
    }

    function startDrawing() {
        if (drawing) {
            return;
        }
        if (typeof clearHoverBubble === 'function') {
            clearHoverBubble();
        }
        map.closePopup();
        drawing = {
            points: [],
            vertices: L.layerGroup().addTo(map),
            line: L.polyline([], { color: '#2e8b22', weight: 3, interactive: false }).addTo(map),
            guide: L.polyline([], { color: '#2e8b22', weight: 2, dashArray: '6 6', interactive: false }).addTo(map)
        };
        // The old boundary stays (faded) until the new one is finished.
        if (boundaryLayer) {
            boundaryLayer.setStyle({ opacity: 0.35, fillOpacity: 0.04 });
        }
        map.doubleClickZoom.disable();
        canvas.classList.add('is-drawing');
        map.on('click', onDrawClick);
        map.on('mousemove', onDrawMove);
        map.on('dblclick', onDrawDblClick);
        document.addEventListener('keydown', onDrawKey, true);
        drawControl.refresh();
    }

    var DrawControl = L.Control.extend({
        options: { position: 'topleft' },
        onAdd: function () {
            var box = L.DomUtil.create('div', 'gp-draw-control');
            box.innerHTML =
                '<button type="button" class="gp-draw-control__start">' +
                    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
                        '<path d="M5 19 3 7l9-4 9 6-3 10z"/><circle cx="3" cy="7" r="1.6" fill="currentColor"/><circle cx="12" cy="3" r="1.6" fill="currentColor"/><circle cx="21" cy="9" r="1.6" fill="currentColor"/><circle cx="18" cy="19" r="1.6" fill="currentColor"/><circle cx="5" cy="19" r="1.6" fill="currentColor"/>' +
                    '</svg><span></span>' +
                '</button>' +
                '<div class="gp-draw-control__panel" hidden>' +
                    '<p class="gp-draw-control__hint"></p>' +
                    '<div class="gp-draw-control__actions">' +
                        '<button type="button" class="gp-draw-control__btn" data-draw="undo"></button>' +
                        '<button type="button" class="gp-draw-control__btn gp-draw-control__btn--primary" data-draw="finish"></button>' +
                        '<button type="button" class="gp-draw-control__btn" data-draw="cancel"></button>' +
                    '</div>' +
                '</div>';
            box.querySelector('.gp-draw-control__hint').textContent = canvasLabel('draw-hint', 'Click on the map to add points. Click the first point to finish.');
            box.querySelector('[data-draw="undo"]').textContent = canvasLabel('draw-undo', 'Undo point');
            box.querySelector('[data-draw="finish"]').textContent = canvasLabel('draw-finish', 'Finish');
            box.querySelector('[data-draw="cancel"]').textContent = canvasLabel('draw-cancel', 'Cancel');

            L.DomEvent.disableClickPropagation(box);
            L.DomEvent.disableScrollPropagation(box);

            box.querySelector('.gp-draw-control__start').addEventListener('click', startDrawing);
            box.querySelector('[data-draw="undo"]').addEventListener('click', undoPoint);
            box.querySelector('[data-draw="finish"]').addEventListener('click', finishDrawing);
            box.querySelector('[data-draw="cancel"]').addEventListener('click', stopDrawing);

            this._box = box;
            return box;
        },
        refresh: function () {
            var box = this._box;
            if (!box) {
                return;
            }
            var start = box.querySelector('.gp-draw-control__start');
            start.hidden = !!drawing;
            start.querySelector('span').textContent = boundaryLayer
                ? canvasLabel('redraw', 'Redraw boundary')
                : canvasLabel('draw', 'Draw boundary');
            box.querySelector('.gp-draw-control__panel').hidden = !drawing;
            if (drawing) {
                box.querySelector('[data-draw="undo"]').disabled = !drawing.points.length;
                box.querySelector('[data-draw="finish"]').disabled = drawing.points.length < 3;
            }
        }
    });

    var drawControl = new DrawControl();
    map.addControl(drawControl);
    drawControl.refresh();

    // ---------------------------------------------------------------
    // Location suggestions: typing in the location box lists matching
    // cities, neighbourhoods, addresses and (for digits) listing numbers.
    // A city/neighbourhood pick filters via the same hidden city_id /
    // keyword[] inputs the home-page handover uses (editing the text again
    // drops them - see the input listener in the Search block); an
    // address/listing pick opens that property.
    // ---------------------------------------------------------------
    function initLocationSuggestions(input) {
        var list = document.getElementById('properties-location-suggestions');
        if (!input || !list || !searchForm) {
            return;
        }

        var url = list.getAttribute('data-url');
        var timer = null;
        var requestId = 0;
        var items = [];      // [{ type, data }] in display order
        var activeIndex = -1;
        var lastData = null; // last suggestions response (null = history only)
        var lastTerm = '';
        // false while the box still holds the value it was loaded or picked
        // with - clicking into it then shows the recent searches.
        var edited = false;
        var prefetchTimer = null;

        // --- Recent searches: kept in this browser only (localStorage), so
        // the same browser sees them and incognito / other browsers don't.
        // Not keyed by IP - one IP is shared by whole households, offices
        // and mobile networks. ---
        var HISTORY_KEY = 'gp.locationHistory.v1';
        var HISTORY_MAX = 8;
        var HISTORY_MAX_AGE = 90 * 24 * 60 * 60 * 1000;

        function historyKey(entry) {
            if (entry.type === 'city') {
                return 'city:' + entry.city_id;
            }
            if (entry.type === 'area') {
                return 'area:' + entry.area_id;
            }
            if (entry.type === 'address') {
                return 'address:' + entry.url;
            }
            return 'text:' + String(entry.label || '').toLowerCase();
        }

        function readHistory() {
            try {
                var raw = JSON.parse(window.localStorage.getItem(HISTORY_KEY) || '[]');
                var now = Date.now();
                return (Array.isArray(raw) ? raw : []).filter(function (entry) {
                    return entry && entry.type && entry.label && now - (entry.t || 0) < HISTORY_MAX_AGE;
                }).slice(0, HISTORY_MAX);
            } catch (e) {
                return [];
            }
        }

        function writeHistory(entries) {
            try {
                window.localStorage.setItem(HISTORY_KEY, JSON.stringify(entries.slice(0, HISTORY_MAX)));
            } catch (e) { /* storage blocked - history just isn't kept */ }
        }

        // Newest first; a repeat (same place, or same label) moves to the top.
        function saveHistory(entry) {
            var label = String(entry.label).toLowerCase();
            var entries = readHistory();
            if (entry.type === 'text') {
                // Typing a place already saved from a pick ("Lahore") keeps
                // the picked entry, with its exact city/area filter.
                var picked = entries.filter(function (old) {
                    return old.type !== 'text' && String(old.label).toLowerCase() === label;
                })[0];
                if (picked) {
                    entry = picked;
                }
            }
            entry.t = Date.now();
            var key = historyKey(entry);
            writeHistory([entry].concat(entries.filter(function (old) {
                return historyKey(old) !== key && String(old.label).toLowerCase() !== label;
            })));
        }

        function removeHistory(entry) {
            var key = historyKey(entry);
            writeHistory(readHistory().filter(function (old) {
                return historyKey(old) !== key;
            }));
        }

        // History rows for the dropdown: all of them for an empty box, else
        // the (up to 3) whose label contains what's typed.
        function historyMatches(term) {
            var entries = readHistory();
            if (!term) {
                return entries;
            }
            term = term.toLowerCase();
            return entries.filter(function (entry) {
                return String(entry.label).toLowerCase().indexOf(term) !== -1;
            }).slice(0, 3);
        }

        function text(key, replacements) {
            var value = list.getAttribute('data-label-' + key) || '';
            Object.keys(replacements || {}).forEach(function (name) {
                value = value.replace(':' + name, replacements[name]);
            });
            return value;
        }

        // Escaped label with the typed part in bold.
        function highlight(value, term) {
            value = String(value || '');
            var index = term ? value.toLowerCase().indexOf(term.toLowerCase()) : -1;
            if (index === -1) {
                return escapeHtml(value);
            }
            return escapeHtml(value.slice(0, index)) +
                '<strong>' + escapeHtml(value.slice(index, index + term.length)) + '</strong>' +
                escapeHtml(value.slice(index + term.length));
        }

        var ICONS = {
            city: '<path d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-4h6v4M9 9h.01M15 9h.01M9 13h.01M15 13h.01"/>',
            area: '<path d="m3 6 6-3 6 3 6-3v15l-6 3-6-3-6 3z"/><path d="M9 3v15M15 6v15"/>',
            address: '<path d="M12 21s7-6.2 7-12a7 7 0 0 0-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="9" r="2.5"/>',
            listing: '<path d="M4 9h16M4 15h16M10 3 8 21M16 3l-2 18"/>',
            history: '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 2"/>'
        };
        var REMOVE_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';

        function setExpanded(open) {
            list.hidden = !open;
            input.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (!open) {
                activeIndex = -1;
                input.removeAttribute('aria-activedescendant');
            }
        }

        function close() {
            setExpanded(false);
        }

        function countLabel(count) {
            return count === 1 ? text('count-one') : text('count', { count: Number(count).toLocaleString() });
        }

        // data = suggestions response, or null to show recent searches only.
        function render(data, term) {
            items = [];
            lastData = data;
            lastTerm = term || '';
            var html = '';

            function group(type, labelKey, rows, rowHtml, headExtra) {
                if (!rows || !rows.length) {
                    return;
                }
                html += '<li class="properties-search__suggest-group" role="presentation"><span>' + escapeHtml(text(labelKey)) + '</span>' + (headExtra || '') + '</li>';
                rows.forEach(function (row) {
                    var index = items.length;
                    items.push({ type: type, data: row });
                    html += '<li class="properties-search__suggest-item' + (type === 'history' ? ' properties-search__suggest-item--history' : '') + '"' +
                        ' role="option" id="properties-suggest-' + index + '"' +
                        ' data-index="' + index + '" aria-selected="false">' +
                        '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + ICONS[type] + '</svg>' +
                        rowHtml(row, index) + '</li>';
                });
            }

            var recent = historyMatches(term);
            group('history', 'history', recent, function (entry, index) {
                return '<span class="properties-search__suggest-text"><span class="properties-search__suggest-main">' + highlight(entry.label, term) + '</span>' +
                    (entry.sub ? '<span class="properties-search__suggest-sub">' + escapeHtml(entry.sub) + '</span>' : '') + '</span>' +
                    '<button type="button" class="properties-search__suggest-remove" tabindex="-1" data-remove="' + index + '"' +
                    ' aria-label="' + escapeHtml(text('history-remove')) + '" title="' + escapeHtml(text('history-remove')) + '">' + REMOVE_ICON + '</button>';
            }, term ? '' : '<button type="button" class="properties-search__suggest-clear-all" tabindex="-1" data-clear-history>' + escapeHtml(text('history-clear')) + '</button>');

            if (data) {
                group('listing', 'listings', data.listings, function (row) {
                    return '<span class="properties-search__suggest-text"><span class="properties-search__suggest-main">' +
                        highlight(text('listing', { number: row.number }), term) + '</span>' +
                        '<span class="properties-search__suggest-sub">' + escapeHtml(row.address || '') + '</span></span>';
                });
                group('city', 'cities', data.cities, function (row) {
                    return '<span class="properties-search__suggest-text"><span class="properties-search__suggest-main">' + highlight(row.name, term) + '</span>' +
                        (row.state ? '<span class="properties-search__suggest-sub">' + escapeHtml(row.state) + '</span>' : '') + '</span>' +
                        '<span class="properties-search__suggest-count">' + escapeHtml(countLabel(row.count)) + '</span>';
                });
                group('area', 'areas', data.areas, function (row) {
                    return '<span class="properties-search__suggest-text"><span class="properties-search__suggest-main">' + highlight(row.name, term) + '</span>' +
                        '<span class="properties-search__suggest-sub">' + highlight(row.city, term) + '</span></span>' +
                        '<span class="properties-search__suggest-count">' + escapeHtml(countLabel(row.count)) + '</span>';
                });
                group('address', 'addresses', data.addresses, function (row) {
                    return '<span class="properties-search__suggest-text"><span class="properties-search__suggest-main">' + highlight(row.address, term) + '</span></span>';
                });
            }

            if (!items.length) {
                if (!data) {
                    // No history (and nothing typed to suggest for) - nothing to show.
                    list.innerHTML = '';
                    close();
                    return;
                }
                html = '<li class="properties-search__suggest-empty" role="presentation">' + escapeHtml(text('empty')) + '</li>';
            }

            list.innerHTML = html;
            activeIndex = -1;
            input.removeAttribute('aria-activedescendant');
            setExpanded(document.activeElement === input);
        }

        function showHistory() {
            requestId++; // a suggestions response still on its way is stale now
            render(null, input.value.trim() && edited ? input.value.split(',')[0].trim() : '');
        }

        function setActive(index) {
            var rows = list.querySelectorAll('.properties-search__suggest-item');
            if (!rows.length) {
                return;
            }
            if (index < 0) {
                index = rows.length - 1;
            } else if (index >= rows.length) {
                index = 0;
            }
            Array.prototype.forEach.call(rows, function (row, i) {
                var on = i === index;
                row.classList.toggle('is-active', on);
                row.setAttribute('aria-selected', on ? 'true' : 'false');
                if (on) {
                    row.scrollIntoView({ block: 'nearest' });
                }
            });
            activeIndex = index;
            input.setAttribute('aria-activedescendant', 'properties-suggest-' + index);

            // Lingering on a place (hover or arrows): load its results in
            // the background so picking it renders straight from the cache.
            clearTimeout(prefetchTimer);
            var item = items[index];
            if (item && item.type !== 'address' && item.type !== 'listing') {
                prefetchTimer = setTimeout(function () {
                    prefetch(entryFor(item));
                }, 150);
            }
        }

        function setHidden(name, value) {
            var field = searchForm.querySelector('[data-passthrough="' + (name === 'keyword[]' ? 'keyword' : name) + '"]');
            if (!field) {
                field = document.createElement('input');
                field.type = 'hidden';
                field.name = name;
                field.setAttribute('data-passthrough', name === 'keyword[]' ? 'keyword' : name);
                searchForm.appendChild(field);
            }
            field.value = value;
        }

        function dropHidden() {
            searchForm.querySelectorAll('[data-passthrough="city_id"], [data-passthrough="keyword"]').forEach(function (el) {
                el.remove();
            });
        }

        function submitSearch() {
            if (typeof searchForm.requestSubmit === 'function') {
                searchForm.requestSubmit();
            } else {
                searchForm.dispatchEvent(new Event('submit', { cancelable: true }));
            }
        }

        // A dropdown row as a history entry - also what a pick applies.
        function entryFor(item) {
            var row = item.data;
            switch (item.type) {
                case 'history':
                    return JSON.parse(JSON.stringify(row));
                case 'city':
                    return { type: 'city', label: row.name, sub: row.state || '', city_id: row.id };
                case 'area':
                    return {
                        type: 'area',
                        label: row.name + (row.city && row.name.indexOf(row.city) === -1 ? ', ' + row.city : ''),
                        sub: '', // the label already names the city
                        city_id: row.city_id,
                        area_id: row.id
                    };
                case 'listing':
                    return { type: 'address', label: row.address || text('listing', { number: row.number }), sub: text('listing', { number: row.number }), url: row.url };
                default:
                    return { type: 'address', label: row.address, sub: '', url: row.url };
            }
        }

        var applyingPick = false;

        function applyEntry(entry) {
            close();
            requestId++; // ignore any suggestions response still on its way
            clearTimeout(prefetchTimer);
            saveHistory(JSON.parse(JSON.stringify(entry)));
            edited = false;

            if (entry.type === 'address') {
                window.location.href = entry.url;
                return;
            }

            dropHidden();
            input.value = entry.label;
            if (entry.type === 'city' || entry.type === 'area') {
                setHidden('city_id', entry.city_id);
            }
            if (entry.type === 'area') {
                setHidden('keyword[]', entry.area_id);
            }
            if (typeof refreshClearButton === 'function') {
                refreshClearButton();
            }
            applyingPick = true;
            submitSearch();
            applyingPick = false;
        }

        function pick(index) {
            if (items[index]) {
                applyEntry(entryFor(items[index]));
            }
        }

        // The exact params the search will send once this entry is applied
        // (same builder as the form submit), so a prefetch fills the same
        // cache slots the real search then reads.
        function paramsFor(entry) {
            var params = buildSearchParams(searchForm);
            params.delete('location');
            params.delete('city_id');
            params.delete('keyword[]');
            params.set('location', entry.label);
            if (entry.type === 'city' || entry.type === 'area') {
                params.set('city_id', entry.city_id);
            }
            if (entry.type === 'area') {
                params.set('keyword[]', entry.area_id);
            }
            return params;
        }

        function prefetch(entry) {
            if (!entry || entry.type === 'address') {
                return;
            }
            var base = paramsFor(entry);
            var page = new URLSearchParams(base);
            page.set('page', 1);
            page.set('per_page', perPage());
            var pins = new URLSearchParams(base);
            pins.set('pins', 1);
            getJson(page).catch(function () {});
            getJson(pins).catch(function () {});
        }

        function fetchSuggestions() {
            var term = input.value.split(',')[0].trim();
            var id = ++requestId;

            if (term.length < 2) {
                // Too short to suggest - show the recent searches instead.
                render(null, term);
                return;
            }

            fetch(url + '?q=' + encodeURIComponent(term), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                credentials: 'same-origin'
            })
                .then(function (res) { return res.json(); })
                .then(function (json) {
                    if (id !== requestId) {
                        return; // the visitor kept typing
                    }
                    render((json && json.data) || {}, term);
                })
                .catch(function () {
                    if (id === requestId) {
                        close();
                    }
                });
        }

        input.addEventListener('input', function () {
            edited = true;
            clearTimeout(timer);
            timer = setTimeout(fetchSuggestions, 250);
        });

        // Clicking into the box (empty, or still holding what was searched)
        // lists the recent searches.
        var blurTimer = null;

        function openHistoryIfIdle() {
            clearTimeout(blurTimer); // refocused (e.g. after the x clear) - stay open
            if (input.disabled) {
                return;
            }
            if (!input.value.trim()) {
                showHistory();
            } else if (list.hidden && !edited) {
                showHistory();
            }
        }
        input.addEventListener('focus', openHistoryIfIdle);
        input.addEventListener('click', openHistoryIfIdle);

        function removeAt(index) {
            var item = items[index];
            if (item && item.type === 'history') {
                removeHistory(item.data);
                render(lastData, lastTerm);
            }
        }

        input.addEventListener('keydown', function (event) {
            var open = !list.hidden;
            if (event.key === 'Delete' && event.shiftKey && open && activeIndex > -1 &&
                items[activeIndex] && items[activeIndex].type === 'history') {
                // Shift+Delete removes the highlighted recent search, as in
                // browser autocomplete.
                event.preventDefault();
                removeAt(activeIndex);
                return;
            }
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                if (!open) {
                    if (items.length) {
                        setExpanded(true);
                    }
                    return;
                }
                event.preventDefault();
                setActive(activeIndex + (event.key === 'ArrowDown' ? 1 : -1));
            } else if (event.key === 'Enter') {
                if (open && activeIndex > -1) {
                    event.preventDefault();
                    pick(activeIndex);
                } else {
                    close(); // plain free-text search, as before
                }
            } else if (event.key === 'Escape' && open) {
                event.preventDefault();
                close();
            }
        });

        // mousedown (not click) so the box keeps focus until the pick.
        list.addEventListener('mousedown', function (event) {
            event.preventDefault();
        });
        list.addEventListener('click', function (event) {
            var remove = event.target.closest('[data-remove]');
            if (remove) {
                // x on a recent search: forget it, keep the list open.
                event.stopPropagation();
                removeAt(parseInt(remove.getAttribute('data-remove'), 10));
                return;
            }
            if (event.target.closest('[data-clear-history]')) {
                writeHistory([]);
                render(lastData, lastTerm);
                return;
            }
            var row = event.target.closest('.properties-search__suggest-item');
            if (row) {
                pick(parseInt(row.getAttribute('data-index'), 10));
            }
        });
        list.addEventListener('mousemove', function (event) {
            var row = event.target.closest('.properties-search__suggest-item');
            if (row && parseInt(row.getAttribute('data-index'), 10) !== activeIndex) {
                setActive(parseInt(row.getAttribute('data-index'), 10));
            }
        });

        input.addEventListener('blur', function () {
            clearTimeout(prefetchTimer);
            blurTimer = setTimeout(close, 120);
        });

        // A typed place searched without picking a suggestion is a recent
        // search too ("Gulberg" + Enter). Picks were saved in applyEntry; a
        // box still holding a picked city/area (hidden city_id) isn't new.
        searchForm.addEventListener('submit', function () {
            var value = input.value.trim();
            if (!applyingPick && edited && !input.disabled && value &&
                !searchForm.querySelector('[data-passthrough="city_id"]')) {
                saveHistory({ type: 'text', label: value, sub: '' });
            }
            if (!applyingPick) {
                edited = false;
            }
            close();
        });
    }

    // ---------------------------------------------------------------
    // Search
    // ---------------------------------------------------------------

    var buildSearchParams = window.GPPropertySearch.buildSearchParams;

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
        var initialPage = parseInt(new URLSearchParams(window.location.search).get('page'), 10);

        // ?boundary= (reload / shared link): draw it back. An unreadable
        // value is dropped so the box doesn't claim a boundary that isn't there.
        if (boundaryInput && boundaryInput.value) {
            var initialBoundary = parseBoundary(boundaryInput.value);
            if (initialBoundary) {
                showBoundary(initialBoundary);
                setBoundaryField(boundaryInput.value);
            } else {
                setBoundaryField('');
            }
        }

        runSearch(buildSearchParams(searchForm), initialPage > 0 ? initialPage : 1);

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

        initLocationSuggestions(locationInput);

        var sortSelect = document.getElementById('properties-sort');
        if (sortSelect) {
            sortSelect.addEventListener('change', function () {
                var rawParams = buildRawQueryParams(searchForm);
                history.replaceState(null, '', window.location.pathname + (rawParams.toString() ? '?' + rawParams.toString() : ''));
                runSearch(buildSearchParams(searchForm), 1);
            });
        }

        searchForm.addEventListener('submit', function (event) {
            event.preventDefault();

            var rawParams = buildRawQueryParams(searchForm);
            var newUrl = window.location.pathname + (rawParams.toString() ? '?' + rawParams.toString() : '');
            history.replaceState(null, '', newUrl);

            // A new search always starts from page 1.
            runSearch(buildSearchParams(searchForm), 1);
        });
    }
})();
