@php
    $p = $property;
    $imageItems = collect($p->images)->map(function ($image) {
        // $p->images is normally a flat array of relative storage paths
        // (matching every other place in the app that reads it - property
        // detail galleries, PropertyResource, etc.) but tolerate an object
        // shape here defensively in case it was ever saved differently.
        $url = is_string($image) ? $image : (is_array($image) ? ($image['url'] ?? '') : (is_object($image) ? ($image->url ?? '') : ''));

        return $url === '' ? null : [
            'url' => $url,
            'full_url' => RvMedia::getImageUrl($url),
            'name' => basename($url),
        ];
    })->filter()->values()->all();
    $showVideos = \Botble\RealEstate\Supports\PropertyAttributes\TypeSchemas::usesVideos(\Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::codeForProperty($p));
    $videoItems = collect($p->videos)->filter(fn ($url) => is_string($url) && $url !== '')->map(fn ($url) => [
        'url' => $url,
        'full_url' => RvMedia::url($url),
        'name' => basename($url),
    ])->values()->all();
    $documentItems = json_decode($p->documents ?: '[]', true) ?: [];
    if (! empty($documentItems) && ! isset($documentItems[0]['url']) && isset($documentItems[0]['path'])) {
        // legacy shape from before this wizard - not carried over automatically
        $documentItems = [];
    }
    $documentItemsByType = collect($documentItems)->groupBy('document_id');
    // SCRUM-119 - detail fields collected on this step (plot approval status).
    $documentStepSections = \Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::stepSections(
        \Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::codeForProperty($p),
        \Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::STEP_DOCUMENTS
    );
@endphp

<div class="wizard-panel">
    <h2 class="wizard-panel__heading">{{ __('Documents & Media') }}</h2>
    <p class="wizard-panel__description">{{ __('Attach relevant property documents and visual media.') }}</p>

    <form {{ ($isLocked ?? false) ? '' : 'data-step-form' }} data-printable action="{{ $stepUrls['media'] }}" method="post">
        <fieldset {{ ($isLocked ?? false) ? 'disabled' : '' }} style="border:0; padding:0; margin:0;{{ ($isLocked ?? false) ? ' pointer-events:none; opacity:0.7;' : '' }}">
        <div class="wizard-media-box">
            <h3 class="wizard-media-box__title"><i class="far fa-images"></i> {{ __('Property Images & Media') }}</h3>
        <div class="wizard-field wizard-field--span2">
            <label class="required">{{ __('Photos') }}</label>
            @php $enforcePhotoResolution = \Botble\RealEstate\Services\PropertyImageValidationService::enforcesResolution(); @endphp
            <p class="wizard-hint" style="margin-bottom:10px;">
                @if ($enforcePhotoResolution)
                    {{ __('Add between 1 and 20 photos of the property. Minimum resolution: :width × :height pixels.', ['width' => \Botble\RealEstate\Services\PropertyImageValidationService::MIN_WIDTH, 'height' => \Botble\RealEstate\Services\PropertyImageValidationService::MIN_HEIGHT]) }}
                @else
                    {{ __('Add between 1 and 20 photos of the property.') }}
                @endif
                <span data-uploader-count="images"></span>
            </p>
            <p class="wizard-hint" style="margin-bottom:10px;"><i class="fas fa-star" style="color:var(--pw-green);"></i> {{ __('The photo marked Main is the cover shown on listing cards and the property page.') }}</p>
            <div data-uploader="images" data-min-resolution="{{ $enforcePhotoResolution ? '1' : '0' }}" data-main-label="{{ __('Main') }}" data-set-main-label="{{ __('Set as main photo') }}">
                <div class="wizard-upload">
                    <i class="fas fa-cloud-upload-alt"></i>
                    {{ __('Click or drag photos here to upload') }}
                    <input type="file" accept="image/*" multiple>
                </div>
                <input type="hidden" data-uploader-value="images" value="{{ json_encode($imageItems) }}">
                <div class="wizard-thumbs" data-uploader-thumbs></div>
            </div>
            <div class="wizard-error" data-error-for="images"></div>
        </div>

        @if ($showVideos)
            {{-- SCRUM-122 - Property Video (House only, TypeSchemas::VIDEO_CODES). --}}
            <div class="wizard-field wizard-field--span2" style="margin-top:20px;">
                <label>{{ __('Property Video') }}</label>
                <p class="wizard-hint" style="margin-bottom:10px;">{{ __('You can add up to :max videos (MP4, WebM or MOV, :size MB each).', ['max' => 5, 'size' => \Botble\RealEstate\Services\PropertySubmissionService::VIDEO_MAX_MB]) }} <span data-uploader-count="videos"></span></p>
                <div data-uploader="videos">
                    <div class="wizard-upload">
                        <i class="fas fa-video"></i>
                        {{ __('Click or drag videos here to upload') }}
                        <input type="file" accept="video/mp4,video/webm,video/quicktime" multiple>
                    </div>
                    <input type="hidden" data-uploader-value="videos" value="{{ json_encode($videoItems) }}">
                    <div class="wizard-thumbs" data-uploader-thumbs></div>
                </div>
                <div class="wizard-error" data-error-for="videos"></div>
            </div>
        @endif

        </div>

        <div class="wizard-media-box">
            <h3 class="wizard-media-box__title"><i class="far fa-file-alt"></i> {{ __('Property Documents') }}</h3>
            <p class="wizard-hint">{{ __('Upload documents in their relevant category.') }}</p>

        @if ($categoryDocuments->isNotEmpty())
            @php
                // SCRUM-119 - documents grouped by their heading (Admin >
                // Category Documents), numbered in order. "Other..." groups go
                // last, after this step's detail fields (plot approval status).
                $documentGroups = $categoryDocuments->groupBy('group_key');
                $isOtherGroup = fn ($rows) => \Illuminate\Support\Str::startsWith(mb_strtolower(trim((string) $rows->first()->heading)), 'other');
                $leadingGroups = $documentGroups->reject($isOtherGroup);
                $trailingGroups = $documentGroups->filter($isOtherGroup);
                $groupNumber = 0;
            @endphp

            @foreach ($leadingGroups as $rows)
                @include('plugins/real-estate::wizard.partials.document-group', ['rows' => $rows, 'number' => ++$groupNumber, 'documentItemsByType' => $documentItemsByType])
            @endforeach

            @foreach ($documentStepSections as $slug => $section)
                <div class="wizard-doc-group" data-section="{{ $slug }}">
                    <h4 class="wizard-doc-group__title">{{ ++$groupNumber }}. {{ __($section['label']) }}</h4>
                    @include('plugins/real-estate::wizard.partials.details-fields', ['fields' => $section['fields'], 'details' => $p->details ?: [], 'areaUnit' => 'ft2', 'subheadings' => $section['subheadings']])
                </div>
            @endforeach

            @foreach ($trailingGroups as $rows)
                @include('plugins/real-estate::wizard.partials.document-group', ['rows' => $rows, 'number' => ++$groupNumber, 'documentItemsByType' => $documentItemsByType])
            @endforeach
        @else
            @foreach ($documentStepSections as $slug => $section)
                <div class="wizard-doc-group" data-section="{{ $slug }}">
                    <h4 class="wizard-doc-group__title">{{ __($section['label']) }}</h4>
                    @include('plugins/real-estate::wizard.partials.details-fields', ['fields' => $section['fields'], 'details' => $p->details ?: [], 'areaUnit' => 'ft2', 'subheadings' => $section['subheadings']])
                </div>
            @endforeach

            <div class="wizard-field wizard-field--span2" style="margin-top:20px;">
                <label>{{ __('Documents') }} <span class="wizard-hint">({{ __('optional') }})</span></label>
                <div data-uploader="documents">
                    <div class="wizard-upload">
                        <i class="fas fa-file-upload"></i>
                        {{ __('Click or drag ownership documents here to upload') }}
                        <input type="file">
                    </div>
                    <input type="hidden" data-uploader-value="documents" value="{{ json_encode($documentItems) }}">
                    <div class="wizard-thumbs" data-uploader-thumbs></div>
                </div>
            </div>
        @endif
        </div>

        <div class="wizard-field-grid" style="margin-top:28px;">
            <label class="wizard-checkbox">
                <input type="checkbox" data-field="auto_renew" {{ ($p->auto_renew) ? 'checked' : '' }}>
                {{ __('Auto-renew this listing when it expires') }}
            </label>
            @if ($wizardContext['can']['setFeatured'])
                <label class="wizard-checkbox">
                    <input type="checkbox" data-field="is_featured" {{ ($p->is_featured) ? 'checked' : '' }}>
                    {{ __('Feature this listing') }}
                </label>
            @endif

            @if ($wizardContext['can']['setModerationStatus'])
                <div class="wizard-field">
                    <label>{{ __('Moderation Status') }}</label>
                    {{-- Approved is intentionally left out for now - it'll be
                         set automatically at a later stage of the overall
                         listing journey, not chosen manually here. --}}
                    <select class="wizard-select" data-field="moderation_status" id="wizard-moderation-status">
                        <option value="pending" {{ ($p->moderation_status == 'pending') ? 'selected' : '' }}>{{ __('Pending') }}</option>
                        <option value="rejected" {{ ($p->moderation_status == 'rejected') ? 'selected' : '' }}>{{ __('Rejected') }}</option>
                        <option value="closed" {{ ($p->moderation_status == 'closed') ? 'selected' : '' }}>{{ __('Closed') }}</option>
                    </select>
                </div>

                <div class="wizard-field wizard-field--span2" data-reject-reason-field style="{{ $p->moderation_status == 'rejected' ? '' : 'display:none;' }}">
                    <label>{{ __('Rejection Reason') }}</label>
                    <textarea class="wizard-textarea" data-field="reject_reason" placeholder="{{ __('Explain why this listing is being rejected...') }}">{{ $p->reject_reason }}</textarea>
                    <div class="wizard-error" data-error-for="reject_reason"></div>
                </div>
            @endif
        </div>
        </fieldset>

        @include('plugins/real-estate::wizard.partials.step-actions', ['previousUrl' => $showBaseUrl . '?step=1', 'nextUrl' => $showBaseUrl . '?step=3'])
    </form>
</div>
