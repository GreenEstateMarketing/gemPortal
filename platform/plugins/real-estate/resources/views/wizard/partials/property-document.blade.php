@php
    $p = $property;
    $currency = $p->currency;
    $priceLabel = $p->price ? number_format($p->price, 0) . ($currency && $currency->symbol ? ' ' . $currency->symbol : '') : '-';
    $imageItems = collect($p->images)->values()->all();
    $documentItems = json_decode($p->documents ?: '[]', true) ?: [];
    // SCRUM-119 - "Heading - Sub heading", as on the Documents & Media step.
    $documentNameById = $categoryDocuments->mapWithKeys(function ($row) {
        $label = trim((string) $row->sub_heading) ?: optional($row->document)->name;
        $heading = trim((string) $row->heading);

        return [$row->document_id => $heading && $heading !== $label ? $heading . ' - ' . $label : $label];
    });
@endphp

<div class="wizard-document">
    @if ($verifiedByAgent)
        <div class="wizard-stamp wizard-stamp--agent">{{ __('Verified by Agent') }}</div>
    @endif
    @if ($verifiedByAdmin)
        <div class="wizard-stamp wizard-stamp--admin">{{ __('Verified by GREEN PROPERTIES') }}</div>
    @endif

    <div class="wizard-document__header">
        <h2 class="wizard-document__title">{{ $p->name }}</h2>
        <p class="wizard-document__subtitle">{{ __('Property') }} #{{ $p->id }}</p>
    </div>

    <div class="wizard-review-section">
        <div class="wizard-review-section__head">
            <h3>{{ __('Basics & Price') }}</h3>
        </div>
        <dl class="wizard-review-grid">
            <div class="wizard-review-item"><dt>{{ __('Title') }}</dt><dd>{{ $p->name }}</dd></div>
            <div class="wizard-review-item"><dt>{{ __('Listing Type') }}</dt><dd>{{ $p->type == 'rent' ? __('For Rent') : __('For Sale') }}</dd></div>
            <div class="wizard-review-item"><dt>{{ __('Category') }}</dt><dd>{{ optional($p->category)->name ?: '-' }}</dd></div>
            <div class="wizard-review-item"><dt>{{ __('Price') }}</dt><dd>{{ $priceLabel }} {{ $p->price_unit }}</dd></div>
            <div class="wizard-review-item"><dt>{{ __('Area') }}</dt><dd>{{ $p->square_text }}</dd></div>
            <div class="wizard-review-item"><dt>{{ __('Bed / Bath') }}</dt><dd>{{ $p->number_bedroom ?: 0 }} / {{ $p->number_bathroom ?: 0 }}</dd></div>
        </dl>
    </div>

    <div class="wizard-review-section">
        <div class="wizard-review-section__head">
            <h3>{{ __('Location') }}</h3>
        </div>
        <dl class="wizard-review-grid">
            {{-- SCRUM-119 - the typed-in location parts are listed under Property Details. --}}
            <div class="wizard-review-item wizard-field--span2"><dt>{{ __('Address') }}</dt><dd>{{ $p->location ?: '-' }}</dd></div>
        </dl>
    </div>

    @include('plugins/real-estate::wizard.partials.details-review', ['property' => $p])

    @if ($p->description)
        <div class="wizard-review-section">
            <div class="wizard-review-section__head">
                <h3>{{ __('Description') }}</h3>
            </div>
            <p class="wizard-document__description">{{ strip_tags($p->description) }}</p>
        </div>
    @endif

    <div class="wizard-review-section">
        <div class="wizard-review-section__head">
            <h3>{{ __('Media & Documents') }}</h3>
        </div>
        <div class="wizard-thumbs">
            @forelse ($imageItems as $image)
                <div class="wizard-thumb"><img src="{{ RvMedia::getImageUrl($image) }}" alt=""></div>
            @empty
                <p class="wizard-hint">{{ __('No photos added yet.') }}</p>
            @endforelse
        </div>

        @if (! empty($p->videos) && \Botble\RealEstate\Supports\PropertyAttributes\TypeSchemas::usesVideos(\Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::codeForProperty($p)))
            {{-- SCRUM-122 - Property Video (House). --}}
            <h4 class="wizard-review-subheading">{{ __('Property Video') }}</h4>
            <div class="wizard-review-videos">
                @foreach ($p->videos as $video)
                    <video src="{{ RvMedia::url($video) }}" controls preload="metadata" playsinline style="width:100%; max-width:360px; border-radius:8px; background:#000;"></video>
                @endforeach
            </div>
        @endif

        <h4 class="wizard-review-subheading">{{ __('Documents') }}</h4>
        <div class="wizard-doc-grid">
            @forelse ($documentItems as $document)
                @php
                    $documentId = is_array($document) ? ($document['document_id'] ?? null) : null;
                    $documentLabel = ($documentId && $documentNameById->has($documentId))
                        ? $documentNameById->get($documentId)
                        : (is_array($document) ? ($document['name'] ?? __('Document')) : __('Document'));
                    $documentUrl = is_array($document) ? ($document['url'] ?? '') : '';
                    $documentExt = strtolower(pathinfo($documentUrl, PATHINFO_EXTENSION));
                    $documentIsImage = in_array($documentExt, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp']);
                    if ($documentExt === 'pdf') {
                        $documentIcon = 'fa-file-pdf';
                    } elseif (in_array($documentExt, ['doc', 'docx'])) {
                        $documentIcon = 'fa-file-word';
                    } elseif ($documentIsImage) {
                        $documentIcon = 'fa-file-image';
                    } else {
                        $documentIcon = 'fa-file-alt';
                    }
                @endphp
                <div class="wizard-doc-card">
                    <div class="wizard-doc-card__preview">
                        @if ($documentIsImage && $documentUrl)
                            <img src="{{ RvMedia::getImageUrl($documentUrl) }}" alt="{{ $documentLabel }}">
                        @else
                            <i class="fas {{ $documentIcon }}"></i>
                        @endif
                    </div>
                    <div class="wizard-doc-card__name" title="{{ $documentLabel }}">{{ $documentLabel }}</div>
                    @if ($documentUrl)
                        <div class="wizard-doc-card__actions">
                            <a href="{{ RvMedia::url($documentUrl) }}" target="_blank" rel="noopener" class="wizard-doc-card__btn" title="{{ __('Preview') }}"><i class="fas fa-eye"></i> {{ __('Preview') }}</a>
                            <a href="{{ RvMedia::url($documentUrl) }}" download class="wizard-doc-card__btn wizard-doc-card__btn--primary" title="{{ __('Download') }}"><i class="fas fa-download"></i> {{ __('Download') }}</a>
                        </div>
                    @endif
                </div>
            @empty
                <p class="wizard-hint">{{ __('No documents added.') }}</p>
            @endforelse
        </div>
    </div>
</div>
