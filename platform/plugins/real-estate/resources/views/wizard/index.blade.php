<link rel="stylesheet" href="{{ asset('themes/real-scout/css/fontawesome.min.css') }}">
<link rel="stylesheet" href="{{ Theme::asset()->url('css/wizard/property-wizard.css') }}?v={{ @filemtime(public_path('themes/real-scout/css/wizard/property-wizard.css')) }}">
<link href="https://fonts.googleapis.com/css2?family=Source+Sans+Pro:wght@400;500;600;700&display=swap" rel="stylesheet">

<div class="property-wizard"
     data-role="{{ $role }}"
     data-property-id="{{ $property->id }}"
     data-upload-url="{{ $uploadUrl }}"
     data-finalize-url="{{ $stepUrls['finalize'] }}"
     data-csrf-token="{{ csrf_token() }}"
     {{-- Areas are typed in the visitor's unit here, so the top-bar unit
          picker reloads the page instead of switching in place (SCRUM-129). --}}
     data-area-unit-reload>

    <div class="property-wizard__intro">
        <span class="property-wizard__eyebrow">{{ __('List Your Property With Confidence') }}</span>
        <h1 class="property-wizard__title">{{ __('Add Property') }}</h1>
        <p class="property-wizard__subtitle">{{ __('Follow the journey below to get your property listed with GREEN PROPERTIES.') }}</p>
    </div>

    @include('plugins/real-estate::wizard.partials.global-header')

    @include('plugins/real-estate::wizard.partials.sub-header')

    @if ($activeStep >= 1 && $activeStep <= 2)
        <p class="wizard-required-notice">{{ __('Fields marked with a red') }} <span class="wizard-required-notice__mark">*</span> {{ __('are required.') }}</p>
    @endif

    @if ($activeStep === 1)
        @include('plugins/real-estate::wizard.steps.information')
    @elseif ($activeStep === 2)
        @include('plugins/real-estate::wizard.steps.media')
    @else
        @include('plugins/real-estate::wizard.steps.review')
    @endif
</div>

<script src="{{ Theme::asset()->url('js/wizard/property-wizard.js') }}"></script>
