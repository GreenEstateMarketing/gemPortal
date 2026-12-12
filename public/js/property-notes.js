/*
    Dashboard "Notes" page (member + agent) - view / edit / delete a property
    note in a small self-contained dialog. Used by
    platform/plugins/real-estate/resources/views/notes/table.blade.php.

    The dashboards mount Vue on #app, which re-renders the DOM after scripts
    run, so nothing here keeps element references: every handler is delegated
    on document and looks elements up when it runs.
*/
(function () {
    'use strict';

    var activeRow = null;

    function root() {
        return document.querySelector('[data-property-notes]');
    }

    function dialog() {
        return document.querySelector('[data-note-dialog]');
    }

    function q(selector) {
        var d = dialog();
        return d ? d.querySelector(selector) : null;
    }

    function text(key) {
        var r = root();
        return r ? r.getAttribute('data-text-' + key) : '';
    }

    function setStatus(message, isError) {
        var el = q('[data-note-status]');
        if (el) {
            el.textContent = message || '';
            el.classList.toggle('is-error', !!isError);
        }
    }

    function setMode(mode) {
        var editing = mode === 'edit';
        var label = q('[data-note-mode-label]');
        label.textContent = label.getAttribute(editing ? 'data-edit' : 'data-view');
        q('[data-note-view]').hidden = editing;
        q('[data-note-input]').hidden = !editing;
        q('[data-note-save]').hidden = !editing;
        q('[data-note-switch-edit]').hidden = editing;
        if (editing) {
            var input = q('[data-note-input]');
            input.focus();
            input.setSelectionRange(input.value.length, input.value.length);
        }
    }

    function openDialog(row, mode) {
        activeRow = row;
        var full = row.querySelector('[data-note-full]').value;
        var url = row.getAttribute('data-property-url');

        q('[data-note-title]').textContent = row.getAttribute('data-property-name');
        var link = q('[data-note-link]');
        link.hidden = !url;
        link.setAttribute('href', url || '#');
        q('[data-note-view]').textContent = full;
        q('[data-note-input]').value = full;
        setStatus('');

        dialog().hidden = false;
        document.body.classList.add('property-notes-open');
        setMode(mode);
    }

    function closeDialog() {
        var d = dialog();
        if (d) {
            d.hidden = true;
        }
        document.body.classList.remove('property-notes-open');
        activeRow = null;
    }

    function excerpt(value) {
        return value.length > 80 ? value.slice(0, 77) + '...' : value;
    }

    function send(url, body) {
        var data = new FormData();
        data.append('_token', root().getAttribute('data-token'));
        Object.keys(body).forEach(function (key) {
            data.append(key, body[key]);
        });

        return fetch(url, {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (response) {
            return response.json().catch(function () {
                return {};
            }).then(function (json) {
                if (response.status === 401 && json.login_url) {
                    window.location.href = json.login_url;
                    throw new Error('unauthenticated');
                }
                if (!response.ok) {
                    var message = json.errors && json.errors.notes ? json.errors.notes[0] : text('failed');
                    throw new Error(message);
                }
                return json;
            });
        });
    }

    function saveNote() {
        if (!activeRow) {
            return;
        }
        var row = activeRow;
        var value = q('[data-note-input]').value.trim();
        if (!value) {
            setStatus(text('empty'), true);
            return;
        }

        var button = q('[data-note-save]');
        button.disabled = true;
        setStatus(text('saving'));

        send(row.getAttribute('data-save-url'), { notes: value }).then(function (json) {
            row.querySelector('[data-note-full]').value = json.note.notes;
            row.querySelector('[data-note-excerpt]').textContent = excerpt(json.note.notes);
            row.querySelector('[data-note-date]').textContent = json.note.updated_at;
            q('[data-note-view]').textContent = json.note.notes;
            setStatus(json.message || '');
            setMode('view');
        }).catch(function (error) {
            if (error.message !== 'unauthenticated') {
                setStatus(error.message, true);
            }
        }).then(function () {
            button.disabled = false;
        });
    }

    function deleteNote(row) {
        if (!window.confirm(text('confirm'))) {
            return;
        }

        send(row.getAttribute('data-delete-url'), { _method: 'DELETE' }).then(function () {
            closeDialog();
            var body = row.parentNode;
            row.parentNode.removeChild(row);
            // Last row on this page gone - reload so pagination / empty state update.
            if (!body.querySelector('[data-note-row]')) {
                window.location.reload();
            }
        }).catch(function (error) {
            if (error.message !== 'unauthenticated') {
                window.alert(error.message);
            }
        });
    }

    document.addEventListener('click', function (e) {
        var action = e.target.closest('[data-note-action]');
        if (action) {
            var row = action.closest('[data-note-row]');
            var type = action.getAttribute('data-note-action');
            if (type === 'delete') {
                deleteNote(row);
            } else {
                openDialog(row, type);
            }
            return;
        }

        if (e.target.closest('[data-note-close]')) {
            closeDialog();
            return;
        }

        if (e.target.closest('[data-note-switch-edit]')) {
            setMode('edit');
            return;
        }

        if (e.target.closest('[data-note-save]')) {
            saveNote();
        }
    });

    document.addEventListener('keydown', function (e) {
        var d = dialog();
        if (e.key === 'Escape' && d && !d.hidden) {
            closeDialog();
        }
    });
})();
