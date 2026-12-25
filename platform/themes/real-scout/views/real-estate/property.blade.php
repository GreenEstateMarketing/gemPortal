@php
    use Botble\RealEstate\Supports\PropertyAttributes\PropertySchema;

    // format_price() glues the symbol onto the digits ("PKR23,322"); add the
    // space here rather than in the shared helper.
    $spacedPrice = fn ($price, $currency) => preg_replace('/^([^\d]+)(?=\d)/u', '$1 ', format_price($price, $currency));

    $imageList = array_values($property->images ?: []);
    $photoCount = count($imageList);
    $mosaicSide = array_slice($imageList, 1, 4, true);
    $isHome = PropertySchema::isHomeCategory($property->category);

    // Every displayed detail, keyed by attribute key, for the summary grid
    // and the Measurements card.
    $detailItems = collect(PropertySchema::displaySections($property))
        ->flatMap(fn ($section) => $section['items'])
        ->keyBy('key');

    $buildingType = null;
    foreach (['building_type', 'house_type', 'flat_type', 'office_type', 'shop_type', 'factory_type', 'industrial_property_type', 'plot_type', 'agri_land_type'] as $typeKey) {
        if ($detailItems->has($typeKey)) {
            $buildingType = $detailItems[$typeKey]['value'];
            break;
        }
    }

    $summaryItems = array_filter([
        __('Property Type') => $property->category ? __($property->category->name) : null,
        __('Building Type') => $buildingType,
        __('Storeys') => $property->number_floor ? number_format($property->number_floor) : null,
        __('Area') => $property->square ? $property->square_text : null,
        __('Title') => $detailItems['ownership_status']['value'] ?? null,
        __('Built In') => $property->built_in ?: null,
        __('Time on GREEN PROPERTIES') => $daysListed !== null
            ? ($daysListed === 0 ? __('Listed today') : trans_choice(':count day|:count days', $daysListed, ['count' => $daysListed]))
            : null,
    ]);

    $measurementItems = $detailItems->filter(fn ($item) => $item['key'] === 'square' || in_array($item['type'], ['area', 'length'], true));
    if (! $measurementItems->has('square') && $property->square) {
        $measurementItems->prepend(['key' => 'square', 'label' => __('Area'), 'value' => $property->square_text, 'type' => 'column'], 'square');
    }

    $author = $property->author;
    $hasAgent = $author && $author->id;
    $agentPhotoUrl = null;
    $agentPhotoPosition = '50% 50%';
    if ($hasAgent) {
        // image_path (a real uploaded photo) wins over avatar_url, which falls
        // back to a generated initials image - same precedence as agent.blade.php.
        $agentPhotoUrl = $author->image_path ? Storage::url($author->image_path) : $author->avatar_url;
        $agentPhotoPosition = $author->photo_position ?? '50% 50%';
    }
    $agentUrl = $hasAgent && $author->username ? route('public.agent', $author->username) : null;
    $shareUrl = urlencode(url()->current());
    $shareText = urlencode($property->name);
@endphp

<main class="detailproject property-detail">
    <input type="hidden" id="property_id" name="property_id" value="{{ $hasAgent ? $author->id : '' }}" />
    <input type="hidden" id="latitude" name="latitude" value="{{ $property->latitude }}" />
    <input type="hidden" id="longitude" name="longitude" value="{{ $property->longitude }}" />
    <div id="gallery" data-images="{{ json_encode($images) }}"></div>

    <div class="container-fluid w90 property-detail__wrap">
        {{-- Title row --}}
        <div class="property-detail__topbar">
            <nav class="property-detail__breadcrumb" aria-label="{{ __('Breadcrumb') }}">
                <a href="{{ url('/') }}">{{ __('Home') }}</a>
                @if ($property->city)
                    <span>/</span>
                    <a href="{{ route('public.properties', ['city_id' => $property->city_id]) }}">{{ $property->city->name }}</a>
                @endif
            </nav>
            <h1 class="property-detail__title property_name">{{ $property->name }}</h1>
            <div class="property-detail__actions">
                @php
                    // Google Maps directions from the visitor's location (no origin =
                    // "your location"); opens the Maps app on phones. Falls back to the
                    // address when the listing has no map pin.
                    $directionsTo = ($property->latitude && $property->longitude)
                        ? $property->latitude . ',' . $property->longitude
                        : trim($property->location . ($property->city ? ', ' . $property->city->name : ''), ', ');
                @endphp
                @if ($directionsTo !== '')
                    <a href="https://www.google.com/maps/dir/?api=1&amp;destination={{ rawurlencode($directionsTo) }}" target="_blank" rel="noopener" class="property-detail__action"><i class="far fa-compass"></i> {{ __('Directions') }}</a>
                @endif
                <a href="{{ route('public.property.print', $property->slugable->key) }}" target="_blank" rel="noopener" class="property-detail__action"><i class="fas fa-print"></i> {{ __('Print') }}</a>
                <div class="dropdown property-detail__share">
                    <a href="#" class="property-detail__action" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false"><i class="fas fa-share-alt"></i> {{ __('Share') }}</a>
                    <div class="dropdown-menu dropdown-menu-right property-detail__share-menu">
                        <a class="dropdown-item" target="_blank" rel="noopener" href="https://www.facebook.com/sharer/sharer.php?u={{ $shareUrl }}"><i class="fab fa-facebook-f"></i> Facebook</a>
                        <a class="dropdown-item" target="_blank" rel="noopener" href="https://x.com/intent/post?url={{ $shareUrl }}&text={{ $shareText }}"><i class="fab fa-x-twitter"></i> X</a>
                        <a class="dropdown-item" target="_blank" rel="noopener" href="https://www.linkedin.com/shareArticle?mini=true&url={{ $shareUrl }}"><i class="fab fa-linkedin-in"></i> LinkedIn</a>
                        <a class="dropdown-item" target="_blank" rel="noopener" href="https://wa.me/?text={{ $shareText }}%20{{ $shareUrl }}"><i class="fab fa-whatsapp"></i> WhatsApp</a>
                    </div>
                </div>
            </div>
        </div>

        {{-- Photo mosaic: main photo (images[0]) big, next four in a 2x2 grid --}}
        @if ($photoCount)
            <div class="property-detail__mosaic property-detail__mosaic--{{ min($photoCount, 5) }}">
                <div class="property-detail__mosaic-main">
                    <img src="{{ RvMedia::getImageUrl($imageList[0], null, false, RvMedia::getDefaultImage()) }}"
                        class="showfullimg" rel="0" alt="{{ $property->name }}">
                    @if ($photoCount > 1)
                        <span class="property-detail__photo-count property-detail__photo-count--mobile showfullimg" rel="0"><i class="fas fa-images"></i> {{ $photoCount }}</span>
                    @endif
                </div>
                @if ($mosaicSide)
                    <div class="property-detail__mosaic-grid">
                        @foreach ($mosaicSide as $index => $image)
                            <div class="property-detail__mosaic-tile">
                                <img src="{{ RvMedia::getImageUrl($image, 'medium', false, RvMedia::getDefaultImage()) }}"
                                    class="showfullimg" rel="{{ $index }}" alt="{{ $property->name }}">
                                @if ($loop->last && $photoCount > 1)
                                    <span class="property-detail__photo-count showfullimg" rel="{{ $index }}"><i class="fas fa-images"></i> + {{ $photoCount }}</span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        <div class="row property-detail__columns">
            <div class="col-lg-9">
                {{-- Price / actions card --}}
                <section class="property-detail__card property-detail__price-card">
                    <div class="property-detail__price-main">
                        <div class="property-detail__price-line">
                            <h2 class="property-detail__price"><span {!! price_tooltip_attributes($property->price, $property->currency) !!}>{{ $spacedPrice($property->price, $property->currency) }}</span></h2>
                            @php
                                // Same badge rules as the /properties cards (partials/properties/highlights-section).
                                $closedBadges = ['sold' => __('Sold'), 'rented' => __('Rented'), 'closed' => __('Closed')];
                                $statusValue = $property->status->getValue();
                                $isRent = $property->type->getValue() === 'rent';
                                $badgeModifier = isset($closedBadges[$statusValue]) ? 'closed' : ($isRent ? 'rent' : 'sale');
                                $badgeText = $closedBadges[$statusValue] ?? ($isRent ? __('For Rent') : __('For Sale'));
                            @endphp
                            <span class="property-detail__badge property-detail__badge--{{ $badgeModifier }}">{{ $badgeText }}</span>
                        </div>
                        <p class="property-detail__address">{{ $property->location }}</p>
                        @if ($property->city)
                            <p class="property-detail__city">{{ $property->city->name }}</p>
                        @endif
                        @if ($property->gem_listing_number)
                            <p class="property-detail__listing-no">{{ __('GREEN PROPERTIES #') }}: {{ $property->gem_listing_number }}</p>
                        @endif
                    </div>
                    <div class="property-detail__price-side">
                        <div class="property-detail__icon-actions">
                            @if (auth('member')->check() || auth('account')->check())
                                <a href="#" class="property-detail__icon-action property-detail__icon-action--notes" data-note-open
                                    data-label-add="{{ __('Add Notes') }}" data-label-view="{{ __('View Note') }}">
                                    <i class="{{ $propertyNote ? 'fas' : 'far' }} fa-sticky-note"></i><span data-note-label>{{ $propertyNote ? __('View Note') : __('Add Notes') }}</span>
                                </a>
                            @else
                                <a href="{{ route('member.login', ['redirect' => $property->url]) }}" class="property-detail__icon-action property-detail__icon-action--notes">
                                    <i class="far fa-sticky-note"></i><span>{{ __('Add Notes') }}</span>
                                </a>
                            @endif
                            <a href="#" class="property-detail__icon-action property-detail__icon-action--fav add-to-wishlist" data-id="{{ $property->id }}"
                                data-is-favourite="{{ $isFavourite ? 'true' : 'false' }}" title="{{ __('Favourite') }}">
                                <i class="{{ $isFavourite ? 'fas' : 'far' }} fa-heart"></i><span>{{ __('Favourite') }}</span>
                            </a>
                        </div>
                        <div class="property-detail__stats">
                            @if ($isHome)
                                <div class="property-detail__stat">
                                    <div><i class="fas fa-bed"></i> {{ number_format($property->number_bedroom) }}</div>
                                    <span>{{ __('Bedrooms') }}</span>
                                </div>
                                <div class="property-detail__stat">
                                    <div><i class="fas fa-bath"></i> {{ number_format($property->number_bathroom) }}</div>
                                    <span>{{ __('Bathrooms') }}</span>
                                </div>
                            @endif
                            @if ($property->square)
                                <div class="property-detail__stat">
                                    <div><i class="fas fa-ruler-combined"></i> {{ $property->square_text }}</div>
                                    <span>{{ __('Area') }}</span>
                                </div>
                            @endif
                            <div class="property-detail__stat">
                                @if ($propertyRatingCount)
                                    <div><i class="fas fa-star"></i> {{ number_format($propertyRatingAvg, 1) }}</div>
                                    <span>{{ trans_choice(':count Review|:count Reviews', $propertyRatingCount, ['count' => $propertyRatingCount]) }}</span>
                                @else
                                    <div><i class="far fa-star"></i> &mdash;</div>
                                    <span>{{ __('No reviews yet') }}</span>
                                @endif
                            </div>
                        </div>
                    </div>
                </section>

                {{-- Tabs card --}}
                <section class="property-detail__card property-detail__tabs-card">
                    <div class="tab property_tab" role="tabpanel">
                        <ul class="nav nav-tabs property-detail__tab-nav" role="tablist">
                            <li role="presentation" class="active"><a href="#Section1" class="showGrid active" data-tab-id="1" role="tab" data-toggle="tab"><i class="fas fa-star"></i><span>{{ __('Highlights') }}</span></a></li>
                            <li role="presentation"><a href="#Section2" class="showGrid" data-tab-id="2" role="tab" data-toggle="tab"><i class="fas fa-map-marked-alt"></i><span>{{ __('Neighbourhood') }}</span></a></li>
                            <li role="presentation"><a href="#Section4" class="showGrid" data-tab-id="4" role="tab" data-toggle="tab"><i class="fas fa-chart-bar"></i><span>{{ __('Statistics') }}</span></a></li>
                            <li role="presentation"><a href="#Section3" class="showGrid" data-tab-id="3" role="tab" data-toggle="tab"><i class="fas fa-calculator"></i><span>{{ __('Calculators') }}</span></a></li>
                        </ul>

                        <div class="tab-content tabs">
                            <div role="tabpanel" class="tab-pane fade in active show property-detail__tab-panel" id="Section1">
                                <h3 class="property-detail__section-title">{{ __('Listing Description') }}</h3>
                                <div data-mt-group>
                                    <div class="property-detail__description" data-mt-translated>{!! clean($property->description, 'youtube') !!}</div>
                                    {!! Theme::partial('machine-translated', ['model' => $property, 'field' => 'description', 'tag' => 'div', 'class' => 'property-detail__description', 'html' => true]) !!}
                                </div>

                                @if ($summaryItems)
                                    <h3 class="property-detail__section-title">{{ __('Property Summary') }}</h3>
                                    <div class="property-detail__summary-grid">
                                        @foreach ($summaryItems as $label => $value)
                                            <div class="property-detail__summary-item">
                                                <b>{{ $label }}</b>
                                                <p>{{ $value }}</p>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                                {{-- Read by the area-unit tooltip script on this page --}}
                                <input type="hidden" id="area_units" name="area_units" value="{{ area_unit() }}" />
                                <input type="hidden" id="square" name="square" value="{{ $property->square }}" />
                            </div>

                            <div role="tabpanel" class="tab-pane fade property-detail__tab-panel property-detail__neighbourhood" id="Section2">
                                {!! Theme::partial('neighbourhood') !!}
                                @if ($property->facilities->count())
                                    <h3 class="property-detail__section-title mt-4">{{ __('Distance key between facilities') }}</h3>
                                    <div class="property-detail__facilities-grid">
                                        @foreach ($property->facilities as $facility)
                                            @if ($facility->pivot->distance)
                                                <div class="property-detail__feature">
                                                    <i class="{{ $facility->icon ?: 'fas fa-check' }}"></i>
                                                    {{ $facility->name }} &mdash; {{ $facility->pivot->distance }}
                                                </div>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif
                            </div>

                            <div role="tabpanel" class="tab-pane fade property-detail__tab-panel" id="Section4">
                                <div class="property-detail__empty-state">
                                    <i class="fas fa-chart-bar"></i>
                                    <h4>{{ __('Statistics coming soon') }}</h4>
                                    <p>{{ __("We're building detailed market and pricing insights for this property. Check back soon.") }}</p>
                                </div>
                            </div>

                            <div role="tabpanel" class="tab-pane fade property-detail__tab-panel" id="Section3">
                                <div class="property-detail__calculator">
                                    {!! Theme::partial('mortage_calculator', ['property' => $property]) !!}
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                {{-- Building card: the per-type detail sections --}}
                @php
                    $buildingHtml = trim(Theme::partial('property-details-sections', [
                        'property' => $property,
                        'excludeKeys' => $measurementItems->keys()->all(),
                    ]));
                @endphp
                @if ($buildingHtml !== '')
                    <section class="property-detail__card property-detail__building">
                        <h3 class="property-detail__card-title">{{ __('Building') }}</h3>
                        {!! $buildingHtml !!}
                    </section>
                @endif

                @if ($measurementItems->isNotEmpty())
                    <section class="property-detail__card property-detail__measurements">
                        <h3 class="property-detail__card-title">{{ __('Measurements') }}</h3>
                        <div class="property-detail__summary-grid">
                            @foreach ($measurementItems as $item)
                                <div class="property-detail__summary-item">
                                    <b>{{ $item['key'] === 'square' && ! $isHome ? __('Area') : $item['label'] }}</b>
                                    <p>{{ $item['value'] }}</p>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif

                {{-- SCRUM-122 - Property Video (House listings). --}}
                @if (! empty($property->videos) && \Botble\RealEstate\Supports\PropertyAttributes\TypeSchemas::usesVideos(\Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::codeForProperty($property)))
                    <section class="property-detail__card property-detail__videos">
                        <h3 class="property-detail__card-title">{{ count($property->videos) > 1 ? __('Videos') : __('Video') }}</h3>
                        <div class="property-detail__video-list">
                            @foreach ($property->videos as $video)
                                <video class="property-detail__video" src="{{ RvMedia::url($video) }}" controls preload="metadata" playsinline></video>
                            @endforeach
                        </div>
                    </section>
                @endif

                @if ($property->latitude)
                    <section class="property-detail__card property-detail__map-card">
                        <iframe id="gmap_canvas" width="100%" height="420" loading="lazy" title="{{ __('Map') }}"
                            src="https://maps.google.com/maps?q={{ $property->latitude }},{{ $property->longitude }}%20&t=&z=13&ie=UTF8&iwloc=&output=embed"
                            frameborder="0" scrolling="no" marginheight="0" marginwidth="0"></iframe>
                    </section>
                @endif
            </div>

            <aside class="col-lg-3">
                <section class="property-detail__card property-detail__tour">
                    <p class="property-detail__tour-question">{{ __('Are you interested in touring this listing?') }}</p>
                    <button type="button" class="property-detail__btn property-detail__btn--primary" data-toggle="modal" data-target="#property-consult-modal">{{ __('Request a showing') }}</button>
                    <div class="property-detail__or"><span>{{ __('OR') }}</span></div>
                    <div class="property-detail__tour-row">
                        @if ($hasAgent && $author->email)
                            <a href="mailto:{{ $author->email }}?subject={{ rawurlencode($property->name) }}" class="property-detail__btn property-detail__btn--outline">{{ __('Send email') }}</a>
                        @endif
                        <a href="#" class="property-detail__btn property-detail__btn--outline add-to-wishlist" data-id="{{ $property->id }}"
                            data-is-favourite="{{ $isFavourite ? 'true' : 'false' }}">
                            <i class="{{ $isFavourite ? 'fas' : 'far' }} fa-heart"></i> {{ __('Save for later') }}
                        </a>
                    </div>
                </section>

                @if ($hasAgent)
                    <section class="property-detail__card property-detail__agent-card" id="property-agent-card">
                        <div class="property-detail__agent-top">
                            @if ($agentUrl)
                                <a href="{{ $agentUrl }}"><img src="{{ $agentPhotoUrl }}" style="object-position: {{ $agentPhotoPosition }};" alt="{{ $author->getFullName() }}" class="property-detail__agent-avatar"></a>
                            @else
                                <img src="{{ $agentPhotoUrl }}" style="object-position: {{ $agentPhotoPosition }};" alt="{{ $author->getFullName() }}" class="property-detail__agent-avatar">
                            @endif
                            <div class="property-detail__agent-meta">
                                @if ($agentUrl)
                                    <a href="{{ $agentUrl }}" class="property-detail__agent-name">{{ $author->getFullName() }}</a>
                                @else
                                    <span class="property-detail__agent-name">{{ $author->getFullName() }}</span>
                                @endif
                                @if ($author->confirmed_at)
                                    <span class="property-detail__agent-badge"><i class="fas fa-shield-alt"></i> {{ __('Trusted Agent') }}</span>
                                @endif
                            </div>
                        </div>
                        <div class="property-detail__agent-bottom">
                            <div class="property-detail__agent-info">
                                @if ($author->phone)
                                    <a href="tel:{{ preg_replace('/[^\d+]/', '', $author->phone) }}"><i class="fas fa-phone-alt"></i> {{ $author->phone }}</a>
                                @endif
                                @if ($agentUrl)
                                    <a href="{{ $agentUrl }}"><i class="fas fa-external-link-alt"></i> {{ __('More properties by this agent') }}</a>
                                @endif
                            </div>
                            @if ($author->email)
                                <a href="mailto:{{ $author->email }}?subject={{ rawurlencode($property->name) }}" class="property-detail__btn property-detail__btn--primary property-detail__btn--sm"><i class="fas fa-envelope"></i> {{ __('Email') }}</a>
                            @endif
                        </div>
                    </section>
                @endif
            </aside>
        </div>

        {{-- Similar Listings --}}
        @if ($similarProperties->isNotEmpty())
            <section class="property-detail__similar" data-similar>
                <h2 class="property-detail__similar-title">{{ __('Similar Listings') }}</h2>
                <div class="property-detail__similar-viewport">
                    <button type="button" class="property-detail__similar-arrow property-detail__similar-arrow--prev is-disabled" data-similar-prev disabled aria-label="{{ __('Previous') }}"><i class="fas fa-chevron-left"></i></button>
                    <div class="property-detail__similar-track" data-similar-track>
                        @foreach ($similarProperties as $similar)
                            @php
                                $similarAuthor = $similar->author;
                                $similarAgentPhoto = $similarAuthor && $similarAuthor->id
                                    ? ($similarAuthor->image_path ? Storage::url($similarAuthor->image_path) : $similarAuthor->avatar_url)
                                    : null;
                                $similarFav = in_array($similar->id, $favouriteIds, true);
                            @endphp
                            <article class="property-detail__similar-card">
                                <div class="property-detail__similar-img">
                                    <a href="{{ $similar->url }}"><img src="{{ RvMedia::getImageUrl($similar->image, 'medium', false, RvMedia::getDefaultImage()) }}" alt="{{ $similar->name }}" loading="lazy"></a>
                                    <a href="#" class="property-detail__similar-fav add-to-wishlist" data-id="{{ $similar->id }}" data-is-favourite="{{ $similarFav ? 'true' : 'false' }}" title="{{ __('Favourite') }}"><i class="{{ $similarFav ? 'fas' : 'far' }} fa-heart"></i></a>
                                </div>
                                <div class="property-detail__similar-body">
                                    <a href="{{ $similar->url }}" class="property-detail__similar-price">{{ $spacedPrice($similar->price, $similar->currency) }}</a>
                                    <a href="{{ $similar->url }}" class="property-detail__similar-address">{{ $similar->name }}</a>
                                    <p class="property-detail__similar-location">{{ $similar->location }}</p>
                                    <div class="property-detail__similar-stats">
                                        @if (PropertySchema::isHomeCategory($similar->category))
                                            <span><i class="fas fa-bed"></i> {{ number_format($similar->number_bedroom) }}<small>{{ __('Bedrooms') }}</small></span>
                                            <span><i class="fas fa-bath"></i> {{ number_format($similar->number_bathroom) }}<small>{{ __('Bathrooms') }}</small></span>
                                        @endif
                                        @if ($similar->square)
                                            <span><i class="fas fa-ruler-combined"></i> {{ $similar->square_text }}<small>{{ __('Area') }}</small></span>
                                        @endif
                                    </div>
                                </div>
                                @if ($similarAgentPhoto)
                                    <div class="property-detail__similar-foot">
                                        <img src="{{ $similarAgentPhoto }}" style="object-position: {{ $similarAuthor->photo_position ?? '50% 50%' }};" alt="{{ $similarAuthor->getFullName() }}">
                                        <span>{{ $similarAuthor->getFullName() }}</span>
                                    </div>
                                @endif
                            </article>
                        @endforeach
                    </div>
                    <button type="button" class="property-detail__similar-arrow property-detail__similar-arrow--next" data-similar-next aria-label="{{ __('Next') }}"><i class="fas fa-chevron-right"></i></button>
                </div>
                <div class="property-detail__similar-dots" data-similar-dots></div>
            </section>
        @endif
    </div>

    {{-- Request a showing: the existing consult form in a modal --}}
    <div class="modal fade property-detail__modal" id="property-consult-modal" tabindex="-1" role="dialog" aria-label="{{ __('Request a showing') }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('Request a showing') }}</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body property-detail__consult">
                    {!! Theme::partial('consult-form', ['type' => 'property', 'data' => $property]) !!}
                </div>
            </div>
        </div>
    </div>

    {{-- Property note (members and agents) --}}
    @if (auth('member')->check() || auth('account')->check())
        <div v-pre class="modal fade property-detail__modal property-detail__note-modal" id="property-note-modal" tabindex="-1" role="dialog" aria-labelledby="property-note-title" aria-hidden="true"
            data-save-url="{{ route('property-notes.save', $property->id) }}"
            data-delete-url="{{ route('property-notes.destroy', $property->id) }}"
            data-token="{{ csrf_token() }}">
            <div class="modal-dialog modal-dialog-centered" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <div>
                            <span class="property-detail__note-eyebrow">{{ __('Your private note') }}</span>
                            <h5 class="modal-title" id="property-note-title">{{ $property->name }}</h5>
                        </div>
                        <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
                    </div>
                    <div class="modal-body">
                        <label for="property-note-text" class="sr-only">{{ __('Notes') }}</label>
                        <textarea id="property-note-text" class="form-control property-detail__note-text" rows="7" maxlength="5000"
                            placeholder="{{ __('Write a note about this property (only you can see it)...') }}" data-note-text>{{ $propertyNote->notes ?? '' }}</textarea>
                        <div class="property-detail__note-meta">
                            <span data-note-status role="status" aria-live="polite"></span>
                            <span><span data-note-count>{{ mb_strlen($propertyNote->notes ?? '') }}</span>/5000</span>
                        </div>
                    </div>
                    <div class="modal-footer property-detail__note-footer">
                        <button type="button" class="property-detail__btn property-detail__btn--danger-link" data-note-delete {{ $propertyNote ? '' : 'hidden' }}><i class="far fa-trash-alt"></i> {{ __('Delete note') }}</button>
                        <span class="property-detail__note-spacer"></span>
                        <button type="button" class="property-detail__btn property-detail__btn--outline" data-dismiss="modal">{{ __('Cancel') }}</button>
                        <button type="button" class="property-detail__btn property-detail__btn--primary" data-note-save>{{ __('Save note') }}</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Floating agent contact (shown once the sidebar agent card scrolls away) --}}
    @if ($hasAgent)
        <div class="property-detail__float" data-float-contact hidden>
            <button type="button" class="property-detail__float-close" data-float-close aria-label="{{ __('Close') }}">&times;</button>
            <img src="{{ $agentPhotoUrl }}" style="object-position: {{ $agentPhotoPosition }};" alt="{{ $author->getFullName() }}">
            <div>
                <strong>{{ $author->getFullName() }}</strong>
                @php
                    $floatMailto = $author->email ? 'mailto:' . $author->email . '?subject=' . rawurlencode($property->name) : null;
                    $floatTel = $author->phone ? 'tel:' . preg_replace('/[^\d+]/', '', $author->phone) : null;
                @endphp
                @if ($floatMailto || $floatTel)
                    {{-- Desktop: opens the email client. Touch phones: offers Email / Call. --}}
                    <button type="button" class="property-detail__btn property-detail__btn--primary property-detail__btn--sm" data-float-contact-btn
                        data-mailto="{{ $floatMailto }}" data-tel="{{ $floatTel }}" aria-haspopup="true" aria-expanded="false">{{ __('Contact') }}</button>
                @else
                    <button type="button" class="property-detail__btn property-detail__btn--primary property-detail__btn--sm" data-toggle="modal" data-target="#property-consult-modal">{{ __('Contact') }}</button>
                @endif
            </div>
            @if ($floatMailto || $floatTel)
                <div class="property-detail__float-menu" data-float-menu hidden>
                    @if ($floatMailto)
                        <a href="{{ $floatMailto }}"><i class="fas fa-envelope"></i> {{ __('Email') }}</a>
                    @endif
                    @if ($floatTel)
                        <a href="{{ $floatTel }}"><i class="fas fa-phone-alt"></i> {{ __('Call') }}</a>
                    @endif
                </div>
            @endif
        </div>
    @endif
</main>

<script>
    (function ($) {
        // Favourite toggle - keeps every button for the same property in sync
        // (header heart, "Save for later", similar-listing hearts).
        $(document).on('click', '.property-detail .add-to-wishlist', function (e) {
            e.preventDefault();
            e.stopImmediatePropagation();

            var $button = $(this);
            var itemId = $button.data('id');
            var $all = $('.property-detail .add-to-wishlist[data-id="' + itemId + '"]');

            if ($button.data('loading')) {
                return;
            }

            var newState = $button.attr('data-is-favourite') !== 'true';
            $all.data('loading', true);

            $.ajax({
                url: '/ajax/toggle-favourite-property/' + itemId,
                type: 'GET',
                data: { is_favourite: newState },
                success: function (response) {
                    if (response.error && response.message === 'UserNotAuthenticated') {
                        // Comes back to this page; the favourite is saved on login.
                        window.location.href = (response.data && response.data.login_url) || '/member-login';
                        return;
                    }
                    if (response.error) {
                        console.error('Unable to update favourite:', response.message);
                        return;
                    }
                    $all.attr('data-is-favourite', newState ? 'true' : 'false')
                        .find('i.fa-heart')
                        .toggleClass('fas', newState)
                        .toggleClass('far', !newState);
                },
                error: function (xhr) {
                    console.error('Unable to toggle favourite property.', xhr);
                },
                complete: function () {
                    $all.data('loading', false);
                }
            });
        });

        // Similar Listings carousel (native scroll-snap + arrows + dots).
        // The theme mounts Vue on #app, which re-renders this page's DOM after
        // inline scripts run, so nothing here keeps element references: every
        // handler is delegated and looks the elements up when it runs.
        function similarParts(el) {
            var section = el && el.closest ? el.closest('[data-similar]') : document.querySelector('[data-similar]');
            if (!section) {
                return null;
            }
            return {
                track: section.querySelector('[data-similar-track]'),
                dots: section.querySelector('[data-similar-dots]'),
                prev: section.querySelector('[data-similar-prev]'),
                next: section.querySelector('[data-similar-next]')
            };
        }

        function similarPageWidth(parts) {
            return parts.track.clientWidth || 1;
        }

        function similarPageCount(parts) {
            return Math.round((parts.track.scrollWidth - parts.track.clientWidth) / similarPageWidth(parts)) + 1;
        }

        function syncSimilar(parts) {
            if (!parts || !parts.track) {
                return;
            }
            var track = parts.track;
            var current = Math.min(similarPageCount(parts) - 1, Math.round(track.scrollLeft / similarPageWidth(parts)));
            Array.prototype.forEach.call(parts.dots.children, function (dot, i) {
                dot.classList.toggle('is-active', i === current);
            });
            // A few px of tolerance: scroll-snap and fractional card widths can
            // leave the track slightly off the exact edge.
            var atStart = track.scrollLeft <= 8;
            var atEnd = track.scrollLeft + track.clientWidth >= track.scrollWidth - 8;
            parts.prev.disabled = atStart;
            parts.prev.classList.toggle('is-disabled', atStart);
            parts.next.disabled = atEnd;
            parts.next.classList.toggle('is-disabled', atEnd);
        }

        function renderSimilar() {
            var parts = similarParts(null);
            if (!parts || !parts.track) {
                return;
            }
            var count = similarPageCount(parts);
            parts.dots.innerHTML = '';
            if (count > 1) {
                for (var i = 0; i < count; i++) {
                    var dot = document.createElement('button');
                    dot.type = 'button';
                    dot.setAttribute('aria-label', String(i + 1));
                    dot.setAttribute('data-page', i);
                    parts.dots.appendChild(dot);
                }
            }
            syncSimilar(parts);
        }

        $(document).on('click', '.property-detail [data-similar-prev], .property-detail [data-similar-next]', function () {
            var parts = similarParts(this);
            var direction = this.hasAttribute('data-similar-prev') ? -1 : 1;
            parts.track.scrollBy({ left: direction * similarPageWidth(parts), behavior: 'smooth' });
        });

        $(document).on('click', '.property-detail [data-similar-dots] [data-page]', function () {
            var parts = similarParts(this);
            parts.track.scrollTo({ left: this.getAttribute('data-page') * similarPageWidth(parts), behavior: 'smooth' });
        });

        // scroll doesn't bubble - listen in the capture phase instead.
        document.addEventListener('scroll', function (e) {
            if (e.target && e.target.matches && e.target.matches('[data-similar-track]')) {
                syncSimilar(similarParts(e.target));
            }
        }, { capture: true, passive: true });

        $(renderSimilar);
        $(window).on('load resize', renderSimilar);

        // Floating agent contact card - shown once the visitor has scrolled
        // past the sidebar agent card. Looks elements up on every call for the
        // same Vue re-render reason as above.
        var floatDismissed = false;
        try {
            floatDismissed = window.sessionStorage.getItem('propertyFloatContactDismissed') === '1';
        } catch (err) {}

        function updateFloat() {
            var floatCard = document.querySelector('[data-float-contact]');
            var agentCard = document.getElementById('property-agent-card');
            if (floatCard && agentCard) {
                floatCard.hidden = floatDismissed || agentCard.getBoundingClientRect().bottom > 0;
                if (floatCard.hidden) {
                    closeFloatMenu();
                }
            }
        }

        $(document).on('click', '.property-detail [data-float-close]', function () {
            floatDismissed = true;
            updateFloat();
            try {
                window.sessionStorage.setItem('propertyFloatContactDismissed', '1');
            } catch (err) {}
        });

        // Property note modal. Delegated handlers + fresh lookups (Vue re-render).
        var noteTexts = {
            saving: @json(__('Saving...')),
            saved: @json(__('Note saved')),
            deleted: @json(__('Note deleted')),
            empty: @json(__('Please write a note first.')),
            failed: @json(__('Something went wrong. Please try again.')),
            confirmDelete: @json(__('Delete this note? This cannot be undone.'))
        };

        function noteModal() {
            return $('#property-note-modal');
        }

        function setNoteState(hasNote) {
            $('.property-detail [data-note-open]').each(function () {
                var $btn = $(this);
                $btn.find('[data-note-label]').text(hasNote ? $btn.data('label-view') : $btn.data('label-add'));
                $btn.find('i').toggleClass('fas', hasNote).toggleClass('far', !hasNote);
            });
            noteModal().find('[data-note-delete]').prop('hidden', !hasNote);
        }

        function noteStatus(text, isError) {
            noteModal().find('[data-note-status]').text(text || '').toggleClass('is-error', !!isError);
        }

        function noteRequest(url, data, done) {
            var $modal = noteModal();
            $.ajax({
                url: url,
                type: 'POST',
                dataType: 'json',
                data: $.extend({ _token: $modal.data('token') }, data),
                success: done,
                error: function (xhr) {
                    var res = xhr.responseJSON || {};
                    if (xhr.status === 401 && res.login_url) {
                        window.location.href = res.login_url;
                        return;
                    }
                    var message = res.errors && res.errors.notes ? res.errors.notes[0] : (res.message && xhr.status === 422 ? res.message : noteTexts.failed);
                    noteStatus(message, true);
                },
                complete: function () {
                    $modal.find('[data-note-save], [data-note-delete]').prop('disabled', false);
                }
            });
        }

        $(document).on('click', '.property-detail [data-note-open]', function (e) {
            e.preventDefault();
            noteStatus('');
            noteModal().modal('show');
        });

        $(document).on('shown.bs.modal', '#property-note-modal', function () {
            $(this).find('[data-note-text]').trigger('focus');
        });

        $(document).on('input', '#property-note-modal [data-note-text]', function () {
            noteModal().find('[data-note-count]').text(this.value.length);
        });

        $(document).on('click', '#property-note-modal [data-note-save]', function () {
            var $modal = noteModal();
            var text = $.trim($modal.find('[data-note-text]').val());
            if (!text) {
                noteStatus(noteTexts.empty, true);
                return;
            }
            $(this).prop('disabled', true);
            noteStatus(noteTexts.saving);
            noteRequest($modal.data('save-url'), { notes: text }, function (res) {
                $modal.find('[data-note-text]').val(res.note.notes);
                setNoteState(true);
                noteStatus(noteTexts.saved);
                setTimeout(function () {
                    $modal.modal('hide');
                }, 600);
            });
        });

        $(document).on('click', '#property-note-modal [data-note-delete]', function () {
            if (!window.confirm(noteTexts.confirmDelete)) {
                return;
            }
            var $modal = noteModal();
            $(this).prop('disabled', true);
            noteRequest($modal.data('delete-url'), { _method: 'DELETE' }, function () {
                $modal.find('[data-note-text]').val('');
                $modal.find('[data-note-count]').text('0');
                setNoteState(false);
                noteStatus(noteTexts.deleted);
                setTimeout(function () {
                    $modal.modal('hide');
                }, 600);
            });
        });

        // Floating "Contact": a touch phone gets an Email / Call choice; anything
        // else (a PC) goes straight to the email client. With only one of the
        // two available it is used directly; a PC with no email opens the
        // enquiry form instead of trying a tel: link.
        var isTouchPhone = function () {
            return window.matchMedia && window.matchMedia('(hover: none) and (pointer: coarse)').matches;
        };

        function closeFloatMenu() {
            $('.property-detail [data-float-menu]').prop('hidden', true);
            $('.property-detail [data-float-contact-btn]').attr('aria-expanded', 'false');
        }

        $(document).on('click', '.property-detail [data-float-contact-btn]', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var mailto = this.getAttribute('data-mailto');
            var tel = this.getAttribute('data-tel');

            if (!isTouchPhone()) {
                if (mailto) {
                    window.location.href = mailto;
                } else {
                    $('#property-consult-modal').modal('show');
                }
                return;
            }

            if (!mailto || !tel) {
                window.location.href = mailto || tel;
                return;
            }

            var menu = document.querySelector('.property-detail [data-float-menu]');
            var open = menu.hidden;
            menu.hidden = !open;
            this.setAttribute('aria-expanded', open ? 'true' : 'false');
        });

        $(document).on('click', function (e) {
            if (!$(e.target).closest('.property-detail [data-float-menu], .property-detail [data-float-contact-btn]').length) {
                closeFloatMenu();
            }
        });
        $(document).on('click', '.property-detail [data-float-menu] a', closeFloatMenu);

        window.addEventListener('scroll', updateFloat, { passive: true });
        $(updateFloat);
        $(window).on('load', updateFloat);
    })(jQuery);
</script>
