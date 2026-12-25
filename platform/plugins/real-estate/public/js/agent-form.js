/*
 * SCRUM-126 - admin agent (Account) create/edit form, loaded by AccountForm.
 *
 *  - Photo position: drag the agent's photo inside the square frame to choose
 *    which part shows in the public photo frames. The photo is never cropped;
 *    the drag only sets a CSS object-position ("x% y%") saved in the hidden
 *    image_position input, mirrored on the preview frames.
 *  - Follows Botble's media picker for image_path (it fires no change event),
 *    so choosing / removing a photo updates (or hides) the widget.
 *  - Specialties: ticking a main category ticks all of its sub-categories; it
 *    stays ticked only while all of them are.
 */
(function () {
    'use strict';

    function initPhotoPosition() {
        var box = document.querySelector('[data-photo-position]');
        if (!box) {
            return;
        }
        var input = box.querySelector('[data-photo-position-input]');
        var frame = box.querySelector('[data-photo-position-frame]');
        var mainImg = frame.querySelector('img');
        var imgs = box.querySelectorAll('[data-photo-position-img]');
        var pos = parse(input.value);

        function parse(value) {
            var m = /^(\d{1,3}(?:\.\d+)?)% (\d{1,3}(?:\.\d+)?)%$/.exec(value || '');
            return m ? { x: clamp(+m[1]), y: clamp(+m[2]) } : { x: 50, y: 50 };
        }

        function clamp(n) {
            return Math.min(100, Math.max(0, n));
        }

        function apply() {
            var value = (Math.round(pos.x * 10) / 10) + '% ' + (Math.round(pos.y * 10) / 10) + '%';
            input.value = value;
            imgs.forEach(function (img) { img.style.objectPosition = value; });
        }

        // How far (px) the photo overflows the frame on each axis with
        // object-fit: cover - only that axis can move.
        function overflow() {
            var fw = frame.clientWidth;
            var fh = frame.clientHeight;
            var iw = mainImg.naturalWidth;
            var ih = mainImg.naturalHeight;
            if (!iw || !ih) {
                return { x: 0, y: 0 };
            }
            var scale = Math.max(fw / iw, fh / ih);
            return { x: iw * scale - fw, y: ih * scale - fh };
        }

        var drag = null;

        frame.addEventListener('pointerdown', function (event) {
            if (!mainImg.getAttribute('src')) {
                return;
            }
            drag = { x: event.clientX, y: event.clientY, start: { x: pos.x, y: pos.y }, over: overflow() };
            frame.setPointerCapture(event.pointerId);
            frame.classList.add('is-dragging');
            event.preventDefault();
        });

        frame.addEventListener('pointermove', function (event) {
            if (!drag) {
                return;
            }
            // Dragging the photo right shows more of its left side, so the
            // position moves the opposite way to the pointer.
            if (drag.over.x > 0) {
                pos.x = clamp(drag.start.x - (event.clientX - drag.x) / drag.over.x * 100);
            }
            if (drag.over.y > 0) {
                pos.y = clamp(drag.start.y - (event.clientY - drag.y) / drag.over.y * 100);
            }
            apply();
        });

        function endDrag() {
            drag = null;
            frame.classList.remove('is-dragging');
        }

        frame.addEventListener('pointerup', endDrag);
        frame.addEventListener('pointercancel', endDrag);

        box.querySelector('[data-photo-position-reset]').addEventListener('click', function () {
            pos = { x: 50, y: 50 };
            apply();
        });

        // The image_path media picker: a newly chosen photo starts centred.
        var pickerInput = document.querySelector('.image-box input.image-data[name="image_path"]');
        if (!pickerInput) {
            return;
        }
        var pickerPreview = pickerInput.closest('.image-box').querySelector('.preview_image');
        var lastValue = pickerInput.value;

        function syncFromPicker() {
            var value = pickerInput.value;
            if (value === lastValue) {
                return;
            }
            lastValue = value;
            if (!value) {
                box.hidden = true;
                imgs.forEach(function (img) { img.removeAttribute('src'); });
                return;
            }
            var url = /^https?:\/\//.test(value) ? value : (box.getAttribute('data-storage-url') || '/storage/') + value.replace(/^\/+/, '');
            imgs.forEach(function (img) { img.src = url; });
            pos = { x: 50, y: 50 };
            apply();
            box.hidden = false;
        }

        // The picker sets the hidden input's value directly (no event) and
        // swaps the preview's src, so watch the preview and poll as a backstop.
        if (pickerPreview && window.MutationObserver) {
            new MutationObserver(syncFromPicker).observe(pickerPreview, { attributes: true, attributeFilter: ['src'] });
        }
        document.addEventListener('click', function () { setTimeout(syncFromPicker, 50); }, true);
        setInterval(syncFromPicker, 1000);
    }

    function initCheckGroups() {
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
    }

    function init() {
        initPhotoPosition();
        initCheckGroups();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
