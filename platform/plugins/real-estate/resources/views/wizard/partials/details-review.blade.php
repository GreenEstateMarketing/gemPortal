{{--
    SCRUM-116 - filled per-type property details, grouped by section, for the
    wizard's Review step and the property document. Column-backed fields
    (bedrooms, area...) are already listed under Basics, so they're skipped.
    Empty values and empty sections are never shown.
--}}
@php
    $detailSections = \Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::displaySections($property, false);
@endphp

@if ($detailSections)
    <div class="wizard-review-section">
        <div class="wizard-review-section__head">
            <h3>{{ __('Property Details') }}</h3>
            @if (! empty($editUrl))
                <a href="{{ $editUrl }}" class="wizard-btn wizard-btn--ghost">{{ __('Edit') }}</a>
            @endif
        </div>
        @php $currentGroup = null; @endphp
        @foreach ($detailSections as $detailSection)
            {{-- SCRUM-123 - "Commercial Building Information" / "Commercial Unit Information"... --}}
            @if ($detailSection['group'] && $detailSection['group'] !== $currentGroup)
                <h3 class="wizard-review-group-title">{{ $detailSection['group'] }}</h3>
            @endif
            @php $currentGroup = $detailSection['group']; @endphp
            <h4 class="wizard-review-subheading">{{ $detailSection['label'] }}</h4>
            <dl class="wizard-review-grid">
                @foreach ($detailSection['items'] as $item)
                    <div class="wizard-review-item {{ $item['type'] === 'textarea' ? 'wizard-field--span2' : '' }}"><dt>{{ $item['label'] }}</dt><dd>{{ $item['value'] }}</dd></div>
                @endforeach
            </dl>
        @endforeach
    </div>
@endif
