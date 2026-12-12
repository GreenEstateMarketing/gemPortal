{{--
    Dashboard "Favourite Properties" list - shared by the member and agent
    dashboards (member/favourites.blade.php, account/favourites.blade.php).
    Remove / Undo call the existing toggle endpoint (public/js/property-favourites.js).
    v-pre: the dashboards mount Vue on #app.
--}}
<div v-pre class="property-favs" data-property-favs
    data-text-removed="{{ __('Removed from favourites.') }}"
    data-text-undo="{{ __('Undo') }}"
    data-text-failed="{{ __('Something went wrong. Please try again.') }}">
    <div class="property-favs__head">
        <h4>{{ __('Favourite Properties') }}</h4>
        <p>{{ __('Properties you have saved. Remove any you are no longer interested in.') }}</p>
    </div>

    @if ($favourites->isEmpty())
        <div class="property-favs__empty">
            <i class="far fa-heart"></i>
            <p>{{ __("You haven't saved any properties yet.") }}</p>
            <a href="{{ route('public.properties') }}">{{ __('Browse properties') }} <i class="fas fa-arrow-right"></i></a>
        </div>
    @else
        <div class="property-favs__table-wrap">
            <table class="property-favs__table">
                <thead>
                    <tr>
                        <th>{{ __('Property') }}</th>
                        <th>{{ __('Category') }}</th>
                        <th>{{ __('Type') }}</th>
                        <th>{{ __('Price') }}</th>
                        <th>{{ __('Area') }}</th>
                        <th>{{ __('Saved on') }}</th>
                        <th class="text-right"><span class="sr-only">{{ __('Actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($favourites as $favourite)
                        @php
                            $property = $favourite->property;
                            $available = $property && $property->isPubliclyListed();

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
                        <tr class="{{ $available ? '' : 'is-gone' }}" data-fav-row data-property-id="{{ $favourite->property_id }}">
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
                            <td data-label="{{ __('Area') }}">{{ $property && $property->square ? $property->square_text : '—' }}</td>
                            <td class="property-favs__date" data-label="{{ __('Saved on') }}">{{ $favourite->created_at ? BaseHelper::formatDate($favourite->created_at) : '—' }}</td>
                            <td class="property-favs__actions">
                                <button type="button" class="property-favs__remove" data-fav-remove title="{{ __('Remove from favourites') }}" aria-label="{{ __('Remove from favourites') }}">
                                    <i class="fas fa-heart"></i><span>{{ __('Remove') }}</span>
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="property-favs__pagination">
            {!! $favourites->links() !!}
        </div>
    @endif

    <div class="property-favs__toast" data-fav-toast hidden role="status" aria-live="polite">
        <span data-fav-toast-text></span>
        <button type="button" data-fav-undo>{{ __('Undo') }}</button>
    </div>
</div>
