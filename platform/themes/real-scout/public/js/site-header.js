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

        // Currency picker (each option is a plain link to the currency
        // switch route, which sets the visitor's cookie and comes back).
        var currencyToggle = document.getElementById('gemHeaderCurrencyToggle');
        var currencyMenu = document.getElementById('gemHeaderCurrencyMenu');

        if (currencyToggle && currencyMenu) {
            var closeCurrencyMenu = function () {
                currencyMenu.classList.remove('is-open');
                currencyToggle.setAttribute('aria-expanded', 'false');
            };

            var currencySearch = document.getElementById('gemHeaderCurrencySearch');
            var currencyEmpty = document.getElementById('gemHeaderCurrencyEmpty');

            currencyToggle.addEventListener('click', function (event) {
                event.stopPropagation();
                var isOpen = currencyMenu.classList.toggle('is-open');
                currencyToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');

                if (isOpen && currencySearch) {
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

            document.addEventListener('click', function (event) {
                if (!currencyMenu.contains(event.target) && !currencyToggle.contains(event.target)) {
                    closeCurrencyMenu();
                }
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && currencyMenu.classList.contains('is-open')) {
                    closeCurrencyMenu();
                    currencyToggle.focus();
                }
            });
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
