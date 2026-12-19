{{--
    SCRUM-119 - footer of the Property Information and Documents & Media
    steps: Previous · Reset Form | Copy Details · Print · Continue.
    Reset is hidden on a locked (approved) listing, which only gets Next.

    Expects: $previousUrl (or null), $nextUrl (used when locked), $isLocked.
--}}
<div class="wizard-panel__actions wizard-panel__actions--split">
    <div class="wizard-panel__actions-group">
        @if ($previousUrl)
            <a href="{{ $previousUrl }}" class="wizard-btn wizard-btn--soft"><i class="fas fa-arrow-left"></i> {{ __('Previous') }}</a>
        @endif
        @unless ($isLocked ?? false)
            <button type="button" class="wizard-btn wizard-btn--soft" data-step-reset data-confirm="{{ __('Clear every field on this step? Nothing is saved until you press Continue.') }}">{{ __('Reset Form') }}</button>
        @endunless
    </div>
    <div class="wizard-panel__actions-group">
        <button type="button" class="wizard-btn wizard-btn--soft" data-step-copy data-copied-label="{{ __('Copied!') }}" data-empty-label="{{ __('Nothing to copy yet.') }}">{{ __('Copy Details') }}</button>
        <button type="button" class="wizard-btn wizard-btn--soft" data-step-print>{{ __('Print') }}</button>
        @if ($isLocked ?? false)
            <a href="{{ $nextUrl }}" class="wizard-btn wizard-btn--primary">{{ __('Next') }} <i class="fas fa-arrow-right"></i></a>
        @else
            <button type="submit" class="wizard-btn wizard-btn--primary" data-step-submit data-loading-text="{{ __('Saving...') }}">
                {{ __('Continue') }} <i class="fas fa-arrow-right"></i>
            </button>
        @endif
    </div>
</div>
