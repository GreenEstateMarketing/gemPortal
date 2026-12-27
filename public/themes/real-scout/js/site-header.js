(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var toggle = document.getElementById('gemHeaderToggle');
        var nav = document.getElementById('gemHeaderNav');

        if (toggle && nav) {
            toggle.addEventListener('click', function () {
                var isOpen = nav.classList.toggle('is-open');
                toggle.classList.toggle('is-open', isOpen);
                toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            });
        }

        var accountToggle = document.getElementById('gemHeaderAccountToggle');
        var accountMenu = document.getElementById('gemHeaderAccountMenu');

        if (accountToggle && accountMenu) {
            accountToggle.addEventListener('click', function (event) {
                event.stopPropagation();
                var isOpen = accountMenu.classList.toggle('is-open');
                accountToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            });

            document.addEventListener('click', function (event) {
                if (!accountMenu.contains(event.target) && event.target !== accountToggle) {
                    accountMenu.classList.remove('is-open');
                    accountToggle.setAttribute('aria-expanded', 'false');
                }
            });
        }

        // Top-bar dropdowns (currency, SCRUM-129 area unit): open on click,
        // close on an outside click or Esc. Each option is a plain link to
        // its switch route, which sets the visitor's cookie and comes back.
        var initDropdown = function (toggle, menu, onOpen) {
            var close = function () {
                menu.classList.remove('is-open');
                toggle.setAttribute('aria-expanded', 'false');
            };

            toggle.addEventListener('click', function (event) {
                event.stopPropagation();
                var isOpen = menu.classList.toggle('is-open');
                toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');

                if (isOpen) {
                    // Only one top-bar menu open at a time.
                    document.querySelectorAll('.gem-header__currency-menu.is-open').forEach(function (other) {
                        if (other !== menu) {
                            other.classList.remove('is-open');
                            var otherToggle = other.parentElement.querySelector('[aria-expanded]');
                            if (otherToggle) {
                                otherToggle.setAttribute('aria-expanded', 'false');
                            }
                        }
                    });
                    if (onOpen) {
                        onOpen();
                    }
                }
            });

            document.addEventListener('click', function (event) {
                if (!menu.contains(event.target) && !toggle.contains(event.target)) {
                    close();
                }
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && menu.classList.contains('is-open')) {
                    close();
                    toggle.focus();
                }
            });
        };

        var currencyToggle = document.getElementById('gemHeaderCurrencyToggle');
        var currencyMenu = document.getElementById('gemHeaderCurrencyMenu');

        if (currencyToggle && currencyMenu) {
            var currencySearch = document.getElementById('gemHeaderCurrencySearch');
            var currencyEmpty = document.getElementById('gemHeaderCurrencyEmpty');

            initDropdown(currencyToggle, currencyMenu, function () {
                if (currencySearch) {
                    currencySearch.focus();
                }
            });

            // Filter by code, symbol or country name (the search box only
            // renders once there are more than a handful of currencies).
            if (currencySearch) {
                currencySearch.addEventListener('input', function () {
                    var term = currencySearch.value.trim().toLowerCase();
                    var shown = 0;

                    currencyMenu.querySelectorAll('[data-search]').forEach(function (item) {
                        var match = !term || item.getAttribute('data-search').indexOf(term) !== -1;
                        item.hidden = !match;
                        shown += match ? 1 : 0;
                    });

                    if (currencyEmpty) {
                        currencyEmpty.hidden = shown > 0;
                    }
                });

                // Enter jumps to the first visible match.
                currencySearch.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        var first = currencyMenu.querySelector('[data-search]:not([hidden])');
                        if (first) {
                            window.location.href = first.href;
                        }
                    }
                });
            }
        }

        var areaToggle = document.getElementById('gemHeaderAreaToggle');
        var areaMenu = document.getElementById('gemHeaderAreaMenu');

        if (areaToggle && areaMenu) {
            initDropdown(areaToggle, areaMenu);
            initAreaSwitch(areaToggle, areaMenu);
        }

        // Show/hide toggle for password fields on the auth pages
        // (partials/auth-shell-open.blade.php). Delegated here, in an
        // externally-loaded script, rather than an inline <script> in the
        // page content - the theme's default layout wraps page content in
        // <div id="app">, which a (pre-existing, unrelated) Vue instance
        // tries to compile as a template; an inline <script> tag inside
        // that div makes Vue's compiler throw a console warning.
        document.addEventListener('click', function (event) {
            var toggle = event.target.closest('[data-toggle-password]');
            if (!toggle) {
                return;
            }
            var input = document.getElementById(toggle.getAttribute('data-toggle-password'));
            if (input) {
                input.type = input.type === 'password' ? 'text' : 'password';
            }
        });

        // Auto-format CNIC inputs (member signup / settings) as
        // XXXXX-XXXXXXX-X while typing. Delegated here for the same
        // Vue-template-compile reason as the password toggle above.
        document.addEventListener('input', function (event) {
            if (!event.target.hasAttribute || !event.target.hasAttribute('data-cnic-mask')) {
                return;
            }
            var digits = event.target.value.replace(/\D/g, '').slice(0, 13);
            var formatted = digits;

            if (digits.length > 5) {
                formatted = digits.slice(0, 5) + '-' + digits.slice(5);
            }

            if (digits.length > 12) {
                formatted = digits.slice(0, 5) + '-' + digits.slice(5, 12) + '-' + digits.slice(12);
            }

            event.target.value = formatted;
        });
    });
    // SCRUM-129 - switch the area unit without a reload. The switch route
    // answers JSON (and still sets the visitor's cookie), then every area
    // the server tagged (area_html(): <span data-area-sqft="1800">) is
    // rewritten with the same conversion getDefaultAreaByUnit() does, so
    // the page reads exactly as a fresh load in the new unit would. Page
    // scripts hear about it through the `gp:area-unit-change` event.
    // Pages whose form inputs are typed in the unit (the add-property
    // wizard: [data-area-unit-reload]) and any failed request fall back to
    // following the link - the old full reload.
    function initAreaSwitch(toggle, menu) {
        var picker = toggle.closest('[data-area-unit]');
        var units;

        try {
            units = JSON.parse(picker.getAttribute('data-area-units') || '{}');
        } catch (e) {
            return;
        }

        menu.addEventListener('click', function (event) {
            var link = event.target.closest('a[href]');
            var to = link && unitFromHref(link.href);

            if (!to || !units[to] || document.querySelector('[data-area-unit-reload]')) {
                return; // plain link: reload as before
            }

            event.preventDefault();
            var from = picker.getAttribute('data-area-unit');

            menu.classList.remove('is-open');
            toggle.setAttribute('aria-expanded', 'false');

            if (to === from) {
                return;
            }

            fetch(link.href, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            }).then(function (response) {
                if (!response.ok) {
                    throw new Error('area unit switch failed');
                }
                applyAreaUnit(picker, toggle, menu, units, from, to);
            }).catch(function () {
                window.location.href = link.href;
            });
        });
    }

    function unitFromHref(href) {
        var match = /\/area-unit\/switch\/([^/?#]+)/.exec(href);

        return match ? decodeURIComponent(match[1]) : null;
    }

    // An area (sq ft) in a unit's words, as getDefaultAreaByUnit() + the
    // unit word print it: round(x, 2) the way PHP prints a float (200,
    // 4.4, 4.44); Sq.ft shows the stored number as is.
    function formatArea(sqFt, unit) {
        return (unit.raw ? String(sqFt) : String(Math.round(sqFt / unit.factor * 100) / 100)) + ' ' + unit.word;
    }

    // window.gpAreaText(sqFt) - the same text in the visitor's current unit,
    // for areas page scripts render themselves (properties-map.js cards and
    // popups). Null when there is no picker on the page.
    window.gpAreaText = function (sqFt) {
        var picker = document.querySelector('[data-area-unit][data-area-units]');
        var value = parseFloat(sqFt);
        var units;

        if (!picker || isNaN(value)) {
            return null;
        }
        try {
            units = JSON.parse(picker.getAttribute('data-area-units') || '{}');
        } catch (e) {
            return null;
        }
        var unit = units[picker.getAttribute('data-area-unit')];

        return unit ? formatArea(value, unit) : null;
    };

    function applyAreaUnit(picker, toggle, menu, units, from, to) {
        var unit = units[to];

        document.querySelectorAll('[data-area-sqft]').forEach(function (el) {
            var sqFt = parseFloat(el.getAttribute('data-area-sqft'));

            if (!isNaN(sqFt)) {
                el.textContent = formatArea(sqFt, unit);
            }
        });

        document.querySelectorAll('[data-area-unit-label]').forEach(function (el) {
            el.textContent = unit.name;
        });

        picker.setAttribute('data-area-unit', to);
        var label = toggle.querySelector('span');
        if (label) {
            label.textContent = unit.name;
        }
        menu.querySelectorAll('a[href]').forEach(function (link) {
            link.classList.toggle('is-active', unitFromHref(link.href) === to);
        });

        // The property page's "area in all units" tooltip (scripts.js).
        var stored = { ft2: 'ft²', yards: 'yards', m2: 'm²', marla: 'marla' };
        var hidden = document.getElementById('area_units');
        if (hidden && stored[to]) {
            hidden.value = stored[to];
        }

        var event;
        try {
            event = new CustomEvent('gp:area-unit-change', { detail: { from: from, to: to, units: units } });
        } catch (e) {
            event = document.createEvent('CustomEvent');
            event.initCustomEvent('gp:area-unit-change', false, false, { from: from, to: to, units: units });
        }
        document.dispatchEvent(event);
    }
})();

// SCRUM-122 - a main category with its sub-categories under it (agent
// registration "Expertise in Areas", agent settings "Specialties"): ticking
// the main category ticks all of its sub-categories, and it stays ticked only
// while all of them are. Here because site-header.js loads on both pages;
// delegated on document so it keeps working after Vue remounts #app.
document.addEventListener('change', function (event) {
    var box = event.target;
    if (!box.matches || !box.matches('[data-check-group] input[type="checkbox"]')) {
        return;
    }
    var group = box.closest('[data-check-group]');
    var parent = group.querySelector('[data-check-group-parent]');
    var children = group.querySelectorAll('[data-check-group-child]');
    if (box === parent) {
        children.forEach(function (child) { child.checked = parent.checked; });
    } else if (parent && children.length) {
        parent.checked = Array.prototype.every.call(children, function (child) { return child.checked; });
    }
});
