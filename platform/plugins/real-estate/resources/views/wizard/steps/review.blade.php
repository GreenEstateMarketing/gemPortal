@php
    $p = $property;
    $currency = $p->currency;
    $priceLabel = $p->price ? number_format($p->price, 0) . ($currency && $currency->symbol ? ' ' . $currency->symbol : '') : '-';
    $imageItems = collect($p->images)->values()->all();
    $documentItems = json_decode($p->documents ?: '[]', true) ?: [];
    // SCRUM-119 - documents are labelled "Heading - Sub heading" as on the Documents & Media step.
    $documentNameById = $categoryDocuments->mapWithKeys(function ($row) {
        $label = trim((string) $row->sub_heading) ?: optional($row->document)->name;
        $heading = trim((string) $row->heading);

        return [$row->document_id => $heading && $heading !== $label ? $heading . ' - ' . $label : $label];
    });
    $facilitiesLabel = $p->facilities->map(function ($facility) {
        return $facility->pivot->distance ? "{$facility->name} ({$facility->pivot->distance})" : $facility->name;
    })->join(', ');
    $isPlot = \Botble\RealEstate\Supports\PropertyAttributes\TypeSchemas::isPlot(\Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::codeForProperty($p));
@endphp

<div class="wizard-panel" data-finalize-url="{{ $stepUrls['finalize'] }}">
    <h2 class="wizard-panel__heading">{{ __('Review & Save') }}</h2>
    <p class="wizard-panel__description">{{ __('Check your property record before submitting.') }}</p>

    <div class="wizard-review-section">
        <div class="wizard-review-section__head">
            <h3>{{ __('Property Information') }}</h3>
            <a href="{{ $showBaseUrl }}?step=1" class="wizard-btn wizard-btn--ghost">{{ __('Edit') }}</a>
        </div>
        <dl class="wizard-review-grid">
            <div class="wizard-review-item"><dt>{{ __('Title') }}</dt><dd>{{ $p->name }}</dd></div>
            <div class="wizard-review-item"><dt>{{ __('Listing Type') }}</dt><dd>{{ $p->type == 'rent' ? __('For Rent') : __('For Sale') }}</dd></div>
            <div class="wizard-review-item"><dt>{{ __('Category') }}</dt><dd>{{ optional($p->category)->name ?: '-' }}</dd></div>
            @if ($p->industry_type)
                <div class="wizard-review-item"><dt>{{ __('Industry Type') }}</dt><dd>{{ $p->industry_type }}</dd></div>
            @endif
            <div class="wizard-review-item"><dt>{{ __('Price') }}</dt><dd>{{ $priceLabel }} {{ $p->price_unit }}</dd></div>
            <div class="wizard-review-item"><dt>{{ __('Area') }}</dt><dd>{{ $p->square_text }}</dd></div>
            @unless ($isPlot)
                <div class="wizard-review-item"><dt>{{ __('Bed / Bath') }}</dt><dd>{{ $p->number_bedroom ?: 0 }} / {{ $p->number_bathroom ?: 0 }}</dd></div>
            @endunless
            <div class="wizard-review-item wizard-field--span2"><dt>{{ __('Address') }}</dt><dd>{{ $p->location ?: '-' }}</dd></div>
            @if (\Botble\RealEstate\Supports\PropertyAttributes\TypeSchemas::usesFacilities(\Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::codeForProperty($p)))
                <div class="wizard-review-item wizard-field--span2"><dt>{{ __('Nearby Facilities') }}</dt><dd>{{ $facilitiesLabel ?: '-' }}</dd></div>
            @endif
        </dl>
    </div>

    @include('plugins/real-estate::wizard.partials.details-review', ['property' => $p, 'editUrl' => $showBaseUrl . '?step=1'])

    <div class="wizard-review-section">
        <div class="wizard-review-section__head">
            <h3>{{ __('Documents & Media') }}</h3>
            <a href="{{ $showBaseUrl }}?step=2" class="wizard-btn wizard-btn--ghost">{{ __('Edit') }}</a>
        </div>
        <div class="wizard-thumbs">
            @forelse ($imageItems as $image)
                <div class="wizard-thumb {{ $loop->first ? 'wizard-thumb--main' : '' }}">
                    <img src="{{ RvMedia::getImageUrl($image) }}" alt="">
                    @if ($loop->first)
                        <span class="wizard-thumb__main-badge"><i class="fas fa-star"></i> {{ __('Main') }}</span>
                    @endif
                </div>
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

        {{-- Auto-renew is hidden from the wizard for now (see steps/media.blade.php) - restore this row with it.
        <dl class="wizard-review-grid" style="margin-top:14px;">
            <div class="wizard-review-item"><dt>{{ __('Auto-renew') }}</dt><dd>{{ $p->auto_renew ? __('Yes') : __('No') }}</dd></div>
        </dl>
        --}}
    </div>

    @if ($role === 'guest')
        <div class="wizard-guest-auth" data-guest-auth data-authenticate-url="{{ $authenticateUrl }}" style="display:none;">
            <h3>{{ __('Almost done - log in or create your free account to publish this ad') }}</h3>

            <div data-guest-auth-success class="wizard-verify-status wizard-verify-status--success" style="display:none;">
                <i class="fas fa-envelope-circle-check"></i>
                {{ __('We\'ve sent a verification link to your email. Once you verify it, you\'ll be redirected back here to continue adding your property.') }}
            </div>

            <div data-guest-auth-form>
            <div class="wizard-guest-auth__toggle">
                <label>
                    <input type="radio" name="member_status" value="existing_user" data-field="member_status" checked>
                    {{ __('I already have an account') }}
                </label>
                <label>
                    <input type="radio" name="member_status" value="new_user" data-field="member_status">
                    {{ __('Create a new account') }}
                </label>
            </div>

            <div data-existing-fields>
                <div class="wizard-field-grid">
                    <div class="wizard-field">
                        <label>{{ __('Email') }}</label>
                        <input type="email" class="wizard-input" data-field="email" placeholder="{{ __('you@example.com') }}">
                        <div class="wizard-error" data-error-for="email"></div>
                    </div>
                    <div class="wizard-field">
                        <label>{{ __('Password') }}</label>
                        <input type="password" class="wizard-input" data-field="password" placeholder="{{ __('Your password') }}">
                        <div class="wizard-error" data-error-for="password"></div>
                    </div>
                </div>
            </div>

            <div data-new-fields style="display:none;">
                <p class="wizard-hint" style="margin-bottom:14px;">{{ __('We\'ll send a verification link to this email - you\'ll need to confirm it before your listing is published.') }}</p>
                <div class="wizard-field-grid">
                    <div class="wizard-field">
                        <label>{{ __('Full Name') }}</label>
                        <input type="text" class="wizard-input" data-field="full_name" placeholder="{{ __('e.g. John Smith') }}">
                        <div class="wizard-error" data-error-for="full_name"></div>
                    </div>
                    <div class="wizard-field">
                        <label>{{ __('Email') }}</label>
                        <input type="email" class="wizard-input" data-field="new_email" placeholder="{{ __('you@example.com') }}">
                        <div class="wizard-error" data-error-for="new_email"></div>
                    </div>
                    <div class="wizard-field">
                        <label>{{ __('Mobile Number') }}</label>
                        <input type="text" class="wizard-input" data-field="mobile_number" placeholder="{{ __('e.g. +1234567890') }}">
                        <div class="wizard-error" data-error-for="mobile_number"></div>
                    </div>
                    <div class="wizard-field">
                        <label>{{ __('CNIC') }}</label>
                        <input type="text" class="wizard-input" data-field="cnic" id="wizard-guest-cnic" maxlength="15" placeholder="{{ trans('plugins/real-estate::account.cnic_placeholder') }}">
                        <div class="wizard-error" data-error-for="cnic"></div>
                    </div>
                    <div class="wizard-field">
                        <label>{{ __('Password') }}</label>
                        <input type="password" class="wizard-input" data-field="new_password" placeholder="{{ __('At least 6 characters') }}">
                        <div class="wizard-error" data-error-for="new_password"></div>
                    </div>
                </div>
            </div>

            <label class="wizard-checkbox" style="margin-top:14px;">
                <input type="checkbox" data-field="terms">
                {{ __('I accept the Terms & Conditions') }}
            </label>
            <div class="wizard-error" data-error-for="terms"></div>

            <div class="wizard-panel__actions">
                <span></span>
                <button type="button" class="wizard-btn wizard-btn--primary" data-guest-auth-submit data-loading-text="{{ __('Please wait...') }}">
                    <span data-guest-auth-submit-label>{{ __('Log In & Publish') }}</span> <i class="fas fa-check"></i>
                </button>
            </div>
            </div>
        </div>
    @endif

    <div class="wizard-panel__actions">
        <a href="{{ $showBaseUrl }}?step=2" class="wizard-btn wizard-btn--ghost"><i class="fas fa-arrow-left"></i> {{ __('Previous') }}</a>
        @if ($isLocked ?? false)
            <a href="{{ $adVerificationUrl ?? $chooseAgentUrl }}" class="wizard-btn wizard-btn--primary">
                {{ __('Next') }} <i class="fas fa-arrow-right"></i>
            </a>
        @else
            <button type="button" class="wizard-btn wizard-btn--primary" data-finalize-submit data-loading-text="{{ __('Submitting...') }}">
                {{ __('Submit Ad') }} <i class="fas fa-check"></i>
            </button>
        @endif
    </div>
</div>
