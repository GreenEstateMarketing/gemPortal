/*
    Location box suggestions + recent searches, shared by the /properties
    search bar (js/new-home-page/properties-map.js) and the home-page hero
    search (partials/home-page-new/search-bar.blade.php).

    Typing lists matching cities, neighbourhoods, addresses and (for digits)
    listing numbers from public.ajax.location-suggestions; clicking into the
    box lists the visitor's recent searches, kept in this browser only
    (localStorage `gp.locationHistory.v1` - the same history on both pages).
    A city/neighbourhood pick sets hidden city_id / keyword[] inputs on the
    form and submits it; an address/listing pick opens that property.

    window.GPLocationSuggest.init(input, list, form, options)
      list     the <ul> dropdown, with data-url and data-label-* texts
      options  onApply(entry)  after a pick is applied, before submit
               prefetch(entry) when a place row is highlighted
    or declaratively: <ul data-location-suggest data-for="input-id">.
*/
(function () {
    'use strict';

    function escapeHtml(value) {
        var div = document.createElement('div');
        div.textContent = value == null ? '' : String(value);
        return div.innerHTML;
    }

    function init(input, list, searchForm, options) {
        options = options || {};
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
                        ' role="option" id="' + list.id + '-' + index + '"' +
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
            input.setAttribute('aria-activedescendant', list.id + '-' + index);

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
            if (typeof options.onApply === 'function') {
                options.onApply(entry);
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

        // Lingering on a place loads its results in the background, where the
        // page can (/properties: options.prefetch fills its results cache).
        function prefetch(entry) {
            if (entry && entry.type !== 'address' && typeof options.prefetch === 'function') {
                options.prefetch(entry);
            }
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
            // A picked city/neighbourhood (hidden city_id / keyword[]) would
            // win over whatever is typed now - drop it.
            dropHidden();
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

    window.GPLocationSuggest = { init: init };

    // Declarative use (home-page hero): <ul data-location-suggest
    // data-for="input-id">. /properties calls init() itself instead.
    function autoInit() {
        document.querySelectorAll('ul[data-location-suggest]').forEach(function (list) {
            var input = document.getElementById(list.getAttribute('data-for'));
            if (input && input.form) {
                init(input, list, input.form, {});
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', autoInit);
    } else {
        autoInit();
    }
})();
