@php
    // SCRUM-119 - 3 sub-steps: [label, sub label].
    $subSteps = [
        1 => [__('Property Information'), __('Location, specifications & price')],
        2 => [__('Documents & Media'), __('Files and property images')],
        3 => [__('Review & Save'), __('Check your property record')],
    ];
@endphp

<div class="wizard-sub-steps">
    @foreach ($subSteps as $num => [$label, $subLabel])
        @php
            $isCurrent = $num === $activeStep;
            $isCompleted = $num < $activeStep || ($num <= $property->wizard_step && !$isCurrent);
            $isReachable = $num <= $furthestReachable;
            $state = $isCurrent ? 'current' : ($isCompleted ? 'completed' : ($isReachable ? '' : 'locked'));
        @endphp
        @if ($isReachable && !$isCurrent)
            <a href="{{ $showBaseUrl }}?step={{ $num }}" class="wizard-sub-step wizard-sub-step--{{ $state }}">
                <span class="wizard-sub-step__num">{{ $isCompleted ? '✓' : $num }}</span>
                <span class="wizard-sub-step__text"><span class="wizard-sub-step__label">{{ $label }}</span><span class="wizard-sub-step__sub">{{ $subLabel }}</span></span>
            </a>
        @elseif ($isReachable)
            {{-- The step you're already on - same look, but not a link. --}}
            <span class="wizard-sub-step wizard-sub-step--{{ $state }}">
                <span class="wizard-sub-step__num">{{ $num }}</span>
                <span class="wizard-sub-step__text"><span class="wizard-sub-step__label">{{ $label }}</span><span class="wizard-sub-step__sub">{{ $subLabel }}</span></span>
            </span>
        @else
            <span class="wizard-sub-step wizard-sub-step--locked">
                <span class="wizard-sub-step__num">{{ $num }}</span>
                <span class="wizard-sub-step__text"><span class="wizard-sub-step__label">{{ $label }}</span><span class="wizard-sub-step__sub">{{ $subLabel }}</span></span>
            </span>
        @endif
    @endforeach
</div>
