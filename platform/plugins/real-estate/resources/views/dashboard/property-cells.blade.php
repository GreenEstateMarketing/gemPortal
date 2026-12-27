{{--
    The property columns shared by the dashboard Favourite Properties and Notes
    tables (Property, Category, Type, Price, Area), so both stay identical.
    Expects $property (may be null when the listing was hard-deleted) and
    $available ($property->isPubliclyListed()). Styled by property-favourites.css.
--}}
@php
    // Same badge rules as the property page / /properties cards.
    $badgeModifier = null;
    $badgeText = null;
    if ($property) {
        $closedBadges = ['sold' => __('Sold'), 'rented' => __('Rented'), 'closed' => __('Closed')];
        $statusValue = is_object($property->status) ? $property->status->getValue() : $property->status;
        $isRent = (is_object($property->type) ? $property->type->getValue() : $property->type) === 'rent';
        $badgeModifier = isset($closedBadges[$statusValue]) ? 'closed' : ($isRent ? 'rent' : 'sale');
        $badgeText = $closedBadges[$statusValue] ?? ($isRent ? __('For Rent') : __('For Sale'));
    }
@endphp
<td class="property-favs__property" data-label="{{ __('Property') }}">
    <div class="property-favs__property-inner">
        <img src="{{ RvMedia::getImageUrl($property->image ?? null, 'thumb', false, RvMedia::getDefaultImage()) }}" alt="" loading="lazy">
        <div>
            @if ($available)
                <a href="{{ $property->url }}" target="_blank" rel="noopener">{{ $property->name }} <i class="fas fa-external-link-alt"></i></a>
            @else
                <span class="property-favs__name">{{ $property->name ?? __('Deleted listing') }}</span>
                <span class="property-favs__gone">{{ __('Listing no longer available') }}</span>
            @endif
            @if ($property && $property->city && $property->city->name)
                <span class="property-favs__city"><i class="fas fa-map-marker-alt"></i> {{ $property->city->name }}</span>
            @endif
        </div>
    </div>
</td>
<td data-label="{{ __('Category') }}">{{ $property && $property->category ? __($property->category->name) : '—' }}</td>
<td data-label="{{ __('Type') }}">
    @if ($badgeText)
        <span class="property-favs__badge property-favs__badge--{{ $badgeModifier }}">{{ $badgeText }}</span>
    @else
        —
    @endif
</td>
<td class="property-favs__price" data-label="{{ __('Price') }}">
    @if ($property)
        <span {!! price_tooltip_attributes($property->price, $property->currency) !!}>{{ preg_replace('/^([^\d]+)(?=\d)/u', '$1 ', format_price($property->price, $property->currency)) }}</span>
    @else
        —
    @endif
</td>
<td data-label="{{ __('Area') }}">{{ $property && $property->square ? area_html($property->square) : '—' }}</td>
