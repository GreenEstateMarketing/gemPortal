/**
 * "This price in other currencies" tooltip for property prices.
 *
 * Any element with data-price-alt (a JSON array of {code, flag, price},
 * built server-side by price_alternatives(): the admin's "Show in price
 * tooltip" currencies minus the one the visitor is browsing in) shows a
 * small tooltip on hover, keyboard focus, or a first tap on touch screens.
 *
 * Event delegation on document, so prices rendered later by AJAX / Vue
 * (search results, map popups, related properties) work without re-binding.
 */
(function () {
    'use strict';

    var TITLES = { en: 'In other currencies', ur: 'دیگر کرنسیوں میں' };
    var tip = null;
    var current = null;
    var lastPointerType = 'mouse';

    function getTip() {
        if (!tip) {
            tip = document.createElement('div');
            tip.className = 'gem-price-tip';
            tip.id = 'gemPriceTip';
            tip.setAttribute('role', 'tooltip');
            tip.hidden = true;
            document.body.appendChild(tip);
        }
        return tip;
    }

    function parseRows(el) {
        try {
            var rows = JSON.parse(el.getAttribute('data-price-alt') || '[]');
            return Array.isArray(rows) ? rows : [];
        } catch (e) {
            return [];
        }
    }

    function render(rows) {
        var box = getTip();
        var lang = (document.documentElement.lang || 'en').slice(0, 2);

        box.textContent = '';

        var title = document.createElement('div');
        title.className = 'gem-price-tip__title';
        title.textContent = TITLES[lang] || TITLES.en;
        box.appendChild(title);

        rows.forEach(function (row) {
            var line = document.createElement('div');
            line.className = 'gem-price-tip__row';

            var name = document.createElement('span');
            name.className = 'gem-price-tip__currency';

            if (row.flag) {
                var img = document.createElement('img');
                img.src = row.flag;
                img.alt = '';
                img.width = 18;
                img.height = 13;
                img.className = 'gem-price-tip__flag';
                name.appendChild(img);
            }

            var code = document.createElement('span');
            code.textContent = row.code || '';
            name.appendChild(code);

            var amount = document.createElement('span');
            amount.className = 'gem-price-tip__amount';
            amount.textContent = row.price || '';

            line.appendChild(name);
            line.appendChild(amount);
            box.appendChild(line);
        });
    }

    function position(el) {
        var box = getTip();
        var rect = el.getBoundingClientRect();
        var gap = 10;
        var margin = 8;

        box.classList.remove('is-below');
        box.style.left = '0px';
        box.style.top = '0px';

        var width = box.offsetWidth;
        var height = box.offsetHeight;
        var left = rect.left + rect.width / 2 - width / 2;
        var top = rect.top - height - gap;

        // Not enough room above: show it below the price instead.
        if (top < margin) {
            top = rect.bottom + gap;
            box.classList.add('is-below');
        }

        left = Math.max(margin, Math.min(left, window.innerWidth - width - margin));

        // Keep the little arrow pointing at the price after clamping.
        var arrow = rect.left + rect.width / 2 - left;
        box.style.setProperty('--gem-price-tip-arrow', Math.max(14, Math.min(arrow, width - 14)) + 'px');
        box.style.left = Math.round(left) + 'px';
        box.style.top = Math.round(top) + 'px';
    }

    function show(el) {
        var rows = parseRows(el);

        if (!rows.length) {
            return;
        }

        current = el;
        render(rows);
        getTip().hidden = false;
        el.setAttribute('aria-describedby', 'gemPriceTip');
        position(el);
    }

    function hide() {
        if (current) {
            current.removeAttribute('aria-describedby');
        }
        current = null;
        if (tip) {
            tip.hidden = true;
        }
    }

    function target(node) {
        return node && node.closest ? node.closest('[data-price-alt]') : null;
    }

    document.addEventListener('pointerdown', function (event) {
        lastPointerType = event.pointerType || 'mouse';
    }, true);

    document.addEventListener('mouseover', function (event) {
        if (lastPointerType === 'touch') {
            return;
        }
        var el = target(event.target);
        if (el && el !== current) {
            show(el);
        }
    });

    document.addEventListener('mouseout', function (event) {
        if (lastPointerType === 'touch' || !current) {
            return;
        }
        var to = event.relatedTarget;
        if (!to || target(to) !== current) {
            hide();
        }
    });

    document.addEventListener('focusin', function (event) {
        var el = target(event.target);
        if (el) {
            show(el);
        }
    });

    document.addEventListener('focusout', function (event) {
        if (current && target(event.target) === current) {
            hide();
        }
    });

    // Touch: the first tap on a price shows the tooltip (and doesn't follow
    // a surrounding card link); a second tap on the same price behaves
    // normally. Tapping anywhere else closes it.
    document.addEventListener('click', function (event) {
        var el = target(event.target);

        if (lastPointerType !== 'touch') {
            return;
        }

        if (el && el !== current) {
            event.preventDefault();
            event.stopPropagation();
            show(el);
        } else if (!el) {
            hide();
        }
    }, true);

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            hide();
        }
    });

    window.addEventListener('scroll', hide, true);
    window.addEventListener('resize', hide);
})();
