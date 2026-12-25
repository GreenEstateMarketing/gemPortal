@php
    $agentsData = $nearbyAgents->map(function ($agent) {
        // The admin "Agents" form (AccountForm) actually saves the agent's
        // photo to image_path, not avatar_id/the avatar() MediaFile
        // relation - that field has no admin UI wired to it, so it's null
        // for every real agent. image_path is checked first for that
        // reason; avatar_id is still a defensive fallback. Account::
        // avatar_url itself is never used here since its no-picture
        // fallback returns a generated base64 image as an Intervention
        // Image object (not a plain string), which doesn't survive
        // ->toJson() cleanly - a CSS initials badge is used instead.
        $avatarPath = $agent->image_path ?: (($agent->avatar_id && $agent->avatar->url) ? $agent->avatar->url : null);

        return [
            'id' => $agent->id,
            'name' => $agent->getFullName(),
            'avatar' => $avatarPath ? RvMedia::getImageUrl($avatarPath) : null,
            'avatar_position' => $agent->photo_position,
            'initials' => strtoupper(mb_substr($agent->first_name, 0, 1) . mb_substr($agent->last_name, 0, 1)),
            'phone' => $agent->phone,
            'email' => $agent->email,
            'description' => $agent->description,
            'listings' => $agent->no_of_listings_count,
        ];
    })->values();
    $currentAgentId = $property->author_type === \Botble\RealEstate\Models\Account::class ? $property->author_id : null;
    $currentAgentName = optional($agentsData->firstWhere('id', $currentAgentId))['name'] ?? null;
    $agentFieldDisabled = $role === 'agent' || $locked;
@endphp

<link rel="stylesheet" href="{{ asset('themes/real-scout/css/fontawesome.min.css') }}">
<link rel="stylesheet" href="{{ Theme::asset()->url('css/wizard/property-wizard.css') }}?v={{ @filemtime(public_path('themes/real-scout/css/wizard/property-wizard.css')) }}">
<link href="https://fonts.googleapis.com/css2?family=Source+Sans+Pro:wght@400;500;600;700&display=swap" rel="stylesheet">

<div class="property-wizard" data-csrf-token="{{ csrf_token() }}">
    <div class="property-wizard__intro">
        <span class="property-wizard__eyebrow">{{ __('Step 2 of 6') }}</span>
        <h1 class="property-wizard__title">{{ __('Choose Agent') }}</h1>
    </div>

    @include('plugins/real-estate::wizard.partials.global-header', ['currentGlobalStep' => 2])

    <div class="wizard-panel">
        <h2 class="wizard-panel__heading">{{ __('Choose an Agent') }}</h2>
        <p class="wizard-panel__description">{{ __('Pick the agent who will represent ":name".', ['name' => $property->name]) }}</p>

        @if ($agentsData->isEmpty())
            <div class="wizard-placeholder wizard-placeholder--empty">
                <i class="fas fa-user-slash"></i>
                <h2>{{ __('No agents available for this area yet') }}</h2>
                <p class="wizard-hint">{{ __('We don\'t have an agent covering this property\'s location right now. Our team will assign one for you as soon as possible.') }}</p>
            </div>

            <div class="wizard-panel__actions">
                <a href="{{ $showBaseUrl }}?step=3" class="wizard-btn wizard-btn--ghost"><i class="fas fa-arrow-left"></i> {{ __('Back') }}</a>
                <span></span>
            </div>
        @else
            <form {{ $locked ? '' : 'data-step-form' }} action="{{ $saveAgentUrl }}" method="post" data-agents="{{ $agentsData->toJson() }}">
                <div class="wizard-field">
                    <label>{{ __('Select an Agent') }}</label>
                    <div class="wizard-searchable-select{{ $agentFieldDisabled ? ' wizard-searchable-select--disabled' : '' }}" data-searchable-select>
                        <select class="wizard-select wizard-select--hidden" data-field="agent_id" id="wizard-agent-select" {{ $agentFieldDisabled ? 'disabled' : '' }}>
                            <option value="">{{ __('Choose an agent...') }}</option>
                            @foreach ($agentsData as $agent)
                                <option value="{{ $agent['id'] }}" {{ (string) $currentAgentId === (string) $agent['id'] ? 'selected' : '' }}>{{ $agent['name'] }}</option>
                            @endforeach
                        </select>

                        <button type="button" class="wizard-searchable-select__control" data-ss-control {{ $agentFieldDisabled ? 'disabled' : '' }}>
                            <span class="wizard-searchable-select__control-label" data-ss-control-label>{{ $currentAgentName ?: __('Choose an agent...') }}</span>
                            <i class="fas fa-chevron-down"></i>
                        </button>

                        @unless ($agentFieldDisabled)
                            <div class="wizard-searchable-select__panel" data-ss-panel hidden>
                                <div class="wizard-searchable-select__search-wrap">
                                    <i class="fas fa-search"></i>
                                    <input type="text" class="wizard-searchable-select__search" data-ss-search placeholder="{{ __('Search agents...') }}" autocomplete="off">
                                </div>
                                <ul class="wizard-searchable-select__options" data-ss-options></ul>
                                <p class="wizard-searchable-select__empty" data-ss-empty hidden>{{ __('No agents found.') }}</p>
                            </div>
                        @endunless
                    </div>
                    @if ($role === 'agent')
                        <p class="wizard-hint">{{ __('This property is assigned to you as its listing agent, so this can\'t be changed here.') }}</p>
                    @elseif ($locked)
                        <p class="wizard-hint">{{ __('This listing has already been approved and can no longer be edited.') }}</p>
                    @endif
                    <div class="wizard-error" data-error-for="agent_id"></div>
                </div>

                <div class="wizard-agent-card" data-agent-card></div>

                <div class="wizard-panel__actions">
                    <a href="{{ $showBaseUrl }}?step=3" class="wizard-btn wizard-btn--ghost"><i class="fas fa-arrow-left"></i> {{ __('Back') }}</a>
                    @if ($locked)
                        <a href="{{ $adVerificationUrl }}" class="wizard-btn wizard-btn--primary">
                            {{ __('Next') }} <i class="fas fa-arrow-right"></i>
                        </a>
                    @else
                        <button type="submit" class="wizard-btn wizard-btn--primary" data-step-submit data-loading-text="{{ __('Saving...') }}">
                            {{ __('Save & Continue') }} <i class="fas fa-arrow-right"></i>
                        </button>
                    @endif
                </div>
            </form>
        @endif
    </div>
</div>

<script src="{{ Theme::asset()->url('js/wizard/property-wizard.js') }}"></script>
