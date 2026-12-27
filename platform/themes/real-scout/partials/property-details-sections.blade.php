{{--
    SCRUM-116 - per-type property details on the property page, grouped into
    the ticket's sections. PropertySchema::displaySections() already drops
    empty attributes and empty sections, so nothing unfilled is ever shown.
    Values go first in a summary grid, then yes/no attributes as check chips.
    SCRUM-127 - sections, fields, group headings and sub-headings follow the
    add-property form exactly (PropertySchema::formSections()).
--}}
@php
    $detailSections = \Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::displaySections($property);
@endphp

@php $currentGroup = null; @endphp
@foreach ($detailSections as $slug => $detailSection)
    {{-- SCRUM-123 - "Commercial Building Information" / "Commercial Unit Information"... --}}
    @if ($detailSection['group'] && $detailSection['group'] !== $currentGroup)
        <h3 class="property-detail__group-title">{{ $detailSection['group'] }}</h3>
    @endif
    @php
        // The ungrouped Location block between Basic Details and the
        // specifications doesn't end the group - the form doesn't repeat it.
        $currentGroup = $detailSection['group'] ?: $currentGroup;
        $checks = array_filter($detailSection['items'], fn ($item) => $item['type'] === 'bool');
        $values = array_filter($detailSection['items'], fn ($item) => $item['type'] !== 'bool');
    @endphp
    <div class="property-detail__details-section" data-details-section="{{ $slug }}">
        <h3 class="primary-head property-detail__section-title">{{ $detailSection['label'] }}</h3>

        @if ($values)
            <div class="property-detail__summary-grid">
                @foreach ($values as $item)
                    {{-- SCRUM-127 - the form's sub-headers (Setbacks, Garage Parkings...) --}}
                    @if (! empty($item['subheading']))
                        <div class="property-detail__subheading">{{ $item['subheading'] }}</div>
                    @endif
                    <div class="property-detail__summary-item {{ $item['type'] === 'textarea' ? 'property-detail__summary-item--wide' : '' }}">
                        <b>{{ $item['label'] }}</b>
                        {{-- SCRUM-129 - areas tagged for the top-bar unit switch --}}
                        <p>{{ isset($item['sqft']) ? area_html($item['sqft'], $item['value']) : $item['value'] }}</p>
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
