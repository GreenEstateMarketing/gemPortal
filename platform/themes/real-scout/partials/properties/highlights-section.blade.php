{{--
    "Explore More Properties" teaser under the results/map split - a few
    random live listings ($randomProperties, from
    PublicController::getProperties()), deliberately independent of the
    search filters.

    Same look as the empty-search "You might also be interested in"
    section (properties-suggestions classes, properties-map.css) and the
    same horizontal .property-row cards the results list renders in
    js/new-home-page/properties-map.js (buildResultCardHtml) - card data
    comes from the same PropertyResource fields. Hearts are handled by
    that script too.
--}}
@php
    $favouriteIds = [];
    $favouriteUser = auth('member')->user() ?: auth('account')->user();
    if ($favouriteUser && $randomProperties->count()) {
        $favouriteIds = app(\Botble\RealEstate\Repositories\Interfaces\FavouritePropertyInterface::class)
            ->getFavouritePropertyIds(
                $randomProperties->pluck('id')->all(),
                $favouriteUser->getAuthIdentifier(),
                auth('member')->check() ? 'member' : 'agent'
            );
    }

    // Same badge wording as the results list.
    $closedBadges = ['sold' => __('Sold'), 'rented' => __('Rented'), 'closed' => __('Closed')];
@endphp

<section class="properties-suggestions properties-explore" id="properties-explore" aria-labelledby="properties-explore-heading">
    <div class="properties-suggestions__inner">
        <h2 class="properties-suggestions__heading" id="properties-explore-heading">{{ __('Explore More Properties') }}</h2>
        <p class="properties-suggestions__text">{{ __('A few more listings worth a look.') }}</p>

        @if ($randomProperties->count() > 0)
            <div class="properties-suggestions__grid">
                @foreach ($randomProperties as $property)
                    @php
                        $card = (new \Theme\FlexHome\Http\Resources\PropertyResource($property))->toArray(request());
                        $status = $property->status->getValue();
                        $badge = $closedBadges[$status] ?? ($property->type->getValue() === 'rent' ? __('For Rent') : __('For Sale'));
                        $isFavourite = in_array($property->id, $favouriteIds);
                    @endphp
                    <article class="property-row" data-id="{{ $property->id }}">
                        <a class="property-row__link" href="{{ $card['url'] }}" title="{{ $card['name'] }}">
                            <span class="property-row__thumb">
                                @if ($card['image'])
                                    <img src="{{ $card['image'] }}" alt="" loading="lazy">
                                @endif
                            </span>
                            <span class="property-row__body">
                                <span class="property-row__badge {{ isset($closedBadges[$status]) ? 'property-row__badge--closed' : ($property->type->getValue() === 'rent' ? 'property-row__badge--rent' : 'property-row__badge--sale') }}">{{ $badge }}</span>
                                <span class="property-row__price"><span {!! price_tooltip_attributes($property->price, $property->currency) !!}>{{ $card['price'] }}</span></span>
                                <span class="property-row__address">{{ $card['address'] ?: ($card['location'] ?: $card['name']) }}</span>
                                @if ($card['number_bedroom'] || $card['number_bathroom'] || $card['square_text'])
                                    <span class="property-row__meta">
                                        @if ($card['number_bedroom'])
                                            <span title="{{ __('Bedrooms') }}"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3 6a1 1 0 0 1 2 0v6h6V8h7a3 3 0 0 1 3 3v7a1 1 0 0 1-2 0v-2H5v2a1 1 0 0 1-2 0V6zm4 1.5A2 2 0 1 1 7 11.5a2 2 0 0 1 0-4z"/></svg>{{ $card['number_bedroom'] }}</span>
                                        @endif
                                        @if ($card['number_bathroom'])
                                            <span title="{{ __('Bathrooms') }}"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 4a2 2 0 0 0-2 2v5H3v2c0 2.2 1.3 4.1 3.2 4.8L5.5 20h2l.6-2h7.8l.6 2h2l-.7-2.2A5.1 5.1 0 0 0 21 13v-2H7V6h2V5a1 1 0 0 0-1-1H7z"/></svg>{{ $card['number_bathroom'] }}</span>
                                        @endif
                                        @if ($card['square_text'])
                                            <span title="{{ __('Area') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="m12 3 9 5-9 5-9-5 9-5z"/><path d="m3 13 9 5 9-5"/></svg>{{ area_html($card['square'], $card['square_text']) }}</span>
                                        @endif
                                    </span>
                                @endif
                            </span>
                        </a>
                        <button type="button" class="property-row__fav{{ $isFavourite ? ' is-active' : '' }}" data-id="{{ $property->id }}"
                            aria-pressed="{{ $isFavourite ? 'true' : 'false' }}" aria-label="{{ __('Save to wishlist') }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7.5-4.6-10-9.3C.4 8.6 2.3 4.5 6.2 4.5c2.2 0 3.6 1.2 4.3 2.4h3c.7-1.2 2.1-2.4 4.3-2.4 3.9 0 5.8 4.1 4.2 7.2C19.5 16.4 12 21 12 21z"/></svg>
                        </button>
                    </article>
                @endforeach
            </div>
        @else
            <p class="properties-split__empty">{{ __('No properties to show yet.') }}</p>
        @endif
    </div>
</section>
