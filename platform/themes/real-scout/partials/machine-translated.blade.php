{{--
    "Auto-translated · Show original" bar for machine-translated database text.
    Renders nothing unless $model->$field is currently shown translated.

    Put it right after the element showing the translated text, inside a
    wrapper marked data-mt-group, and mark that element data-mt-translated:

        <div data-mt-group>
            <p class="x" data-mt-translated>{!! clean($property->description) !!}</p>
            {!! Theme::partial('machine-translated', ['model' => $property, 'field' => 'description', 'class' => 'x', 'html' => true]) !!}
        </div>

    The English original is rendered hidden with the same class, and the
    button swaps the two without a page load.
--}}
@php
    $mtShown = isset($model, $field) && method_exists($model, 'isShownTranslated') && $model->isShownTranslated($field);
@endphp
@if ($mtShown)
    @php $mtOriginal = $model->untranslated($field); @endphp
    <{{ $tag ?? 'div' }} class="{{ $class ?? '' }}" data-mt-original dir="ltr" lang="en" hidden>
        @if (!empty($html)){!! clean($mtOriginal, 'youtube') !!}@else{{ $mtOriginal }}@endif
    </{{ $tag ?? 'div' }}>
    <p class="mt-note">
        <span class="mt-note__label">{{ __('Auto-translated') }}</span>
        <span aria-hidden="true">·</span>
        <button type="button" class="mt-note__toggle" data-mt-toggle
                data-label-original="{{ __('Show original') }}"
                data-label-translation="{{ __('Show translation') }}">{{ __('Show original') }}</button>
    </p>
    @once
        <style>
            [data-mt-group] [hidden] { display: none !important; }
            .mt-note { margin: 6px 0 0; font-size: 12px; color: #6b7280; display: flex; gap: 6px; align-items: center; flex-wrap: wrap; }
            .mt-note__toggle { background: none; border: 0; padding: 0; color: #b8892d; text-decoration: underline; cursor: pointer; font-size: inherit; }
            .mt-note__toggle:hover, .mt-note__toggle:focus-visible { color: #8a6420; }
        </style>
        <script>
            document.addEventListener('click', function (event) {
                var button = event.target.closest('[data-mt-toggle]');
                if (!button) return;
                var group = button.closest('[data-mt-group]');
                if (!group) return;
                var translated = group.querySelector('[data-mt-translated]');
                var original = group.querySelector('[data-mt-original]');
                if (!translated || !original) return;
                var showOriginal = original.hidden;
                original.hidden = !showOriginal;
                translated.hidden = showOriginal;
                button.textContent = showOriginal ? button.dataset.labelTranslation : button.dataset.labelOriginal;
            });
        </script>
    @endonce
@endif
