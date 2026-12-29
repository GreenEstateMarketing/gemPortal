<link rel="stylesheet" href="{{ asset('themes/real-scout/css/fontawesome.min.css') }}">
<link rel="stylesheet" href="{{ Theme::asset()->url('css/wizard/property-wizard.css') }}?v={{ @filemtime(public_path('themes/real-scout/css/wizard/property-wizard.css')) }}">
<link href="https://fonts.googleapis.com/css2?family=Source+Sans+Pro:wght@400;500;600;700&display=swap" rel="stylesheet">

<div class="property-wizard">
    <div class="property-wizard__intro">
        <span class="property-wizard__eyebrow">{{ $role === 'agent' ? __('Step 4 of 5') : __('Step 5 of 6') }}</span>
        <h1 class="property-wizard__title">{{ __('Listing Payment') }}</h1>
    </div>

    @include('plugins/real-estate::wizard.partials.global-header', ['currentGlobalStep' => 5])

    <div class="wizard-panel">
        @if ($isPublished ?? $isPaid)
            <div class="wizard-verify-status wizard-verify-status--success">
                <i class="fas fa-check-circle"></i>
                <span>
                    {{ __('Payment has been completed by :name. This property is now listed.', ['name' => $payerName]) }}
                    @if ($role === $payerRole && $credits !== null)
                        {!! trans_choice('1 credit was deducted - you have <strong>:count credit</strong> remaining.|1 credit was deducted - you have <strong>:count credits</strong> remaining.', $credits, ['count' => $credits]) !!}
                    @endif
                </span>
            </div>
        @elseif ($isPrepaid ?? false)
            {{-- Paid for already and still inside that 3-month window - it was
                 only taken off Approved by an admin's moderation change, so
                 approving it again costs nothing. --}}
            <div class="wizard-verify-status wizard-verify-status--pending">
                <i class="fas fa-circle-info"></i>
                <span>
                    @if ($role === $payerRole)
                        {{ __('This listing is already paid for until :date. Confirming will publish it again - no credit will be deducted.', ['date' => $prepaidUntil->format('d M Y')]) }}
                    @else
                        {{ __('This listing is already paid for until :date. Waiting for :name to publish it again (no credit needed).', ['date' => $prepaidUntil->format('d M Y'), 'name' => $payerName]) }}
                    @endif
                </span>
            </div>
        @elseif ($role === $payerRole)
            @if ($hasCredits)
                <div class="wizard-verify-status wizard-verify-status--pending">
                    <i class="fas fa-credit-card"></i>
                    <span>
                        @if ($needsRepublish ?? false)
                            {{ __('This listing\'s 3-month publishing period has ended. Confirming will deduct 1 credit from your account to republish it') }} -
                        @else
                            {{ __('Confirming will deduct 1 credit from your account to publish this listing') }} -
                        @endif
                        {!! trans_choice('you currently have <strong>:count credit</strong> available.|you currently have <strong>:count credits</strong> available.', $credits, ['count' => $credits]) !!}
                    </span>
                </div>
            @else
                <div class="wizard-verify-status wizard-verify-status--pending">
                    <i class="fas fa-triangle-exclamation"></i>
                    {{ __('You don\'t have any credits available. Please buy some credits, then come back here to complete this step.') }}
                </div>
            @endif
        @else
            <div class="wizard-verify-status wizard-verify-status--pending">
                <i class="fas fa-hourglass-half"></i>
                @if ($needsRepublish ?? false)
                    {{ __('This listing\'s 3-month publishing period has ended. A renewal payment is pending from :name.', ['name' => $payerName]) }}
                @else
                    {{ __('A payment is pending from :name.', ['name' => $payerName]) }}
                @endif
            </div>
        @endif

        <div class="wizard-panel__actions">
            <a href="{{ $signContractUrl }}" class="wizard-btn wizard-btn--ghost"><i class="fas fa-arrow-left"></i> {{ __('Back') }}</a>

            @if ($isPublished ?? $isPaid)
                <a href="{{ $adListingUrl }}" class="wizard-btn wizard-btn--primary">
                    {{ __('Continue') }} <i class="fas fa-arrow-right"></i>
                </a>
            @elseif ($role === $payerRole && ($isPrepaid ?? false))
                <form method="post" action="{{ $confirmPaymentUrl }}">
                    @csrf
                    <button type="submit" class="wizard-btn wizard-btn--primary">
                        {{ __('Publish Listing') }} <i class="fas fa-check"></i>
                    </button>
                </form>
            @elseif ($role === $payerRole && $hasCredits)
                <form method="post" action="{{ $confirmPaymentUrl }}">
                    @csrf
                    <button type="submit" class="wizard-btn wizard-btn--primary">
                        {{ ($needsRepublish ?? false) ? __('Renew Listing') : __('Confirm Payment') }} <i class="fas fa-credit-card"></i>
                    </button>
                </form>
            @elseif ($role === $payerRole && ! $hasCredits)
                <a href="{{ $buyCreditsUrl }}" class="wizard-btn wizard-btn--primary">
                    {{ __('Buy Credits') }} <i class="fas fa-arrow-right"></i>
                </a>
            @else
                <span></span>
            @endif
        </div>
    </div>
</div>
