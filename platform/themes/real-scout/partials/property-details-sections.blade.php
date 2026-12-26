{{--
    SCRUM-116 - per-type property details on the property page, grouped into
    the ticket's sections. PropertySchema::displaySections() already drops
    empty attributes and empty sections, so nothing unfilled is ever shown.
    Values go first in a summary grid, then yes/no attributes as check chips.
--}}
@php
    $detailSections = \Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::displaySections($property);
    // Optional: item keys to leave out (the property page shows area/length
    // items in its own Measurements card instead). Sections left empty drop.
    $excludeKeys = $excludeKeys ?? [];
    if ($excludeKeys) {
        foreach ($detailSections as $slug => $section) {
            $detailSections[$slug]['items'] = array_values(array_filter($section['items'], fn ($item) => ! in_array($item['key'], $excludeKeys, true)));
            if (! $detailSections[$slug]['items']) {
                unset($detailSections[$slug]);
            }
        }
    }
@endphp

@php $currentGroup = null; @endphp
@foreach ($detailSections as $slug => $detailSection)
    {{-- SCRUM-123 - "Commercial Building Information" / "Commercial Unit Information"... --}}
    @if ($detailSection['group'] && $detailSection['group'] !== $currentGroup)
        <h3 class="property-detail__group-title">{{ $detailSection['group'] }}</h3>
    @endif
    @php
        $currentGroup = $detailSection['group'];
        $checks = array_filter($detailSection['items'], fn ($item) => $item['type'] === 'bool');
        $values = array_filter($detailSection['items'], fn ($item) => $item['type'] !== 'bool');
    @endphp
    <div class="property-detail__details-section" data-details-section="{{ $slug }}">
        <h3 class="primary-head property-detail__section-title">{{ $detailSection['label'] }}</h3>

        @if ($values)
            <div class="property-detail__summary-grid">
                @foreach ($values as $item)
                    <div class="property-detail__summary-item {{ $item['type'] === 'textarea' ? 'property-detail__summary-item--wide' : '' }}">
                        <b>{{ $item['label'] }}</b>
                        <p>{{ $item['value'] }}</p>
                    </div>
                @endforeach
            </div>
        @endif

        @if ($checks)
            <div class="property-detail__features-grid">
                @foreach ($checks as $item)
                    <div class="property-detail__feature"><i class="fas fa-check"></i> {{ $item['label'] }}</div>
                @endforeach
            </div>
        @endif
    </div>
@endforeach
