/*
    Dashboard "Favourite Properties" page (member + agent): remove with Undo.
    Markup: platform/plugins/real-estate/resources/views/favourites/table.blade.php
    Uses the existing toggle endpoint: GET /ajax/toggle-favourite-property/{id}?is_favourite=

    The dashboards mount Vue on #app (it re-renders the DOM after scripts run),
    so handlers are delegated and elements are looked up when needed.
*/
(function () {
    'use strict';

    var UNDO_MS = 6000;
    var pending = null; // { id, timer }

    function root() {
        return document.querySelector('[data-property-favs]');
    }

    function text(key) {
        var r = root();
        return r ? r.getAttribute('data-text-' + key) : '';
    }

    function row(id) {
        return document.querySelector('[data-fav-row][data-property-id="' + id + '"]');
    }

    function toggle(id, state) {
        return fetch('/ajax/toggle-favourite-property/' + encodeURIComponent(id) + '?is_favourite=' + (state ? 'true' : 'false'), {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (response) {
            return response.json();
        }).then(function (json) {
            if (json && json.error && json.message === 'UserNotAuthenticated') {
                window.location.href = (json.data && json.data.login_url) || '/member-login';
                throw new Error('unauthenticated');
            }
            if (!json || json.error) {
                throw new Error('failed');
            }
            return json;
        });
    }

    function toast(show, message) {
        var el = document.querySelector('[data-fav-toast]');
        if (!el) {
            return;
        }
        if (message) {
            el.querySelector('[data-fav-toast-text]').textContent = message;
        }
        el.querySelector('[data-fav-undo]').hidden = !pending;
        el.hidden = !show;
    }

    function remainingRows() {
        return Array.prototype.filter.call(document.querySelectorAll('[data-fav-row]'), function (r) {
            return !r.hidden;
        }).length;
    }

    // The previous removal is final once a new one starts or the toast expires.
    function settle() {
        if (!pending) {
            return;
        }
        clearTimeout(pending.timer);
        var settledRow = row(pending.id);
        if (settledRow) {
            settledRow.parentNode.removeChild(settledRow);
        }
        pending = null;
        toast(false);
        // Nothing left on this page - reload for the empty state / pagination.
        if (root() && !remainingRows()) {
            window.location.reload();
        }
    }

    document.addEventListener('click', function (e) {
        var removeBtn = e.target.closest('[data-fav-remove]');
        if (removeBtn) {
            var r = removeBtn.closest('[data-fav-row]');
            var id = r.getAttribute('data-property-id');
            settle();
            removeBtn.disabled = true;

            toggle(id, false).then(function () {
                r.hidden = true;
                pending = { id: id, timer: setTimeout(settle, UNDO_MS) };
                toast(true, text('removed'));
            }).catch(function (error) {
                if (error.message !== 'unauthenticated') {
                    toast(true, text('failed'));
                    setTimeout(function () { toast(false); }, 3000);
                }
            }).then(function () {
                removeBtn.disabled = false;
            });
            return;
        }

        if (e.target.closest('[data-fav-undo]') && pending) {
            var undo = pending;
            clearTimeout(undo.timer);
            pending = null;
            toast(false);

            toggle(undo.id, true).then(function () {
                var restored = row(undo.id);
                if (restored) {
                    restored.hidden = false;
                }
            }).catch(function (error) {
                if (error.message !== 'unauthenticated') {
                    toast(true, text('failed'));
                    setTimeout(function () { toast(false); }, 3000);
                }
            });
        }
    });
})();
