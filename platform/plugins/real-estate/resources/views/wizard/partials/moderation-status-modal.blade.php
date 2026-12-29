@php
    // Admin-only, kept apart from the wizard's save steps (see
    // PropertyWizardController::updateModerationStatus()). Approved is not
    // offered - approval comes from the Listing Payment step - except as the
    // current value of an already-approved listing, so saving it unchanged
    // is a no-op rather than a silent reset.
    $currentModeration = (string) $property->moderation_status;
    $moderationOptions = [
        \Botble\RealEstate\Enums\ModerationStatusEnum::PENDING => __('Pending'),
        \Botble\RealEstate\Enums\ModerationStatusEnum::REJECTED => __('Rejected'),
        \Botble\RealEstate\Enums\ModerationStatusEnum::CLOSED => __('Closed'),
    ];

    if ($currentModeration === \Botble\RealEstate\Enums\ModerationStatusEnum::APPROVED) {
        $moderationOptions = [\Botble\RealEstate\Enums\ModerationStatusEnum::APPROVED => __('Approved')] + $moderationOptions;
    }
@endphp

<div class="modal fade" id="property-moderation-modal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{ __('Manage Moderation Status') }}</h5>
                <button type="button" class="wizard-status-modal__close" data-dismiss="modal" aria-label="{{ __('Close') }}">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            <form method="post" action="{{ route('property.wizard.update-moderation-status', ['property' => $property->id]) }}" data-moderation-form>
                @csrf
                <div class="modal-body">
                    <div class="wizard-status-modal__alert" data-moderation-alert style="display:none;"></div>

                    <div class="form-group">
                        <label>{{ __('Current Status') }}</label>
                        <div>{!! $property->moderation_status->toHtml() !!}</div>
                    </div>

                    <div class="form-group">
                        <label for="property-moderation-select">{{ __('New Status') }}</label>
                        <select name="moderation_status" id="property-moderation-select" class="form-control" data-moderation-select>
                            @foreach ($moderationOptions as $value => $label)
                                <option value="{{ $value }}" {{ $currentModeration === $value ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="wizard-error" data-error-for="moderation_status"></div>
                    </div>

                    <div class="form-group" data-reject-reason-group style="display:none;">
                        <label for="property-reject-reason">{{ __('Rejection Reason') }}</label>
                        <textarea name="reject_reason" id="property-reject-reason" class="form-control" rows="3" placeholder="{{ __('Explain why this listing is being rejected...') }}">{{ $property->reject_reason }}</textarea>
                        <div class="wizard-error" data-error-for="reject_reason"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn btn-primary" data-moderation-submit>{{ __('Save Status') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';

    var modalEl = document.getElementById('property-moderation-modal');
    if (!modalEl) {
        return;
    }

    var form = modalEl.querySelector('[data-moderation-form]');
    var select = modalEl.querySelector('[data-moderation-select]');
    var reasonGroup = modalEl.querySelector('[data-reject-reason-group]');
    var reasonInput = reasonGroup ? reasonGroup.querySelector('textarea') : null;
    var alertBox = modalEl.querySelector('[data-moderation-alert]');
    var submitBtn = modalEl.querySelector('[data-moderation-submit]');
    var genericError = @json(__('Something went wrong. Please try again.'));
    var reasonRequired = @json(__('Please give a reason for rejecting this listing.'));

    // The reason box only applies (and is only required) while Rejected is chosen.
    function syncReason() {
        reasonGroup.style.display = select.value === 'rejected' ? '' : 'none';
    }

    function clearErrors() {
        modalEl.querySelectorAll('[data-error-for]').forEach(function (el) {
            el.textContent = '';
        });
        alertBox.style.display = 'none';
        alertBox.textContent = '';
    }

    function showAlert(message) {
        alertBox.textContent = message;
        alertBox.style.display = '';
    }

    select.addEventListener('change', syncReason);
    syncReason();

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        clearErrors();

        if (select.value === 'rejected' && !reasonInput.value.trim()) {
            modalEl.querySelector('[data-error-for="reject_reason"]').textContent = reasonRequired;
            reasonInput.focus();
            return;
        }

        submitBtn.disabled = true;

        var formData = new FormData(form);
        if (select.value !== 'rejected') {
            formData.delete('reject_reason');
        }

        var meta = document.querySelector('meta[name="csrf-token"]');

        fetch(form.getAttribute('action'), {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': meta ? meta.getAttribute('content') : formData.get('_token'),
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: formData
        }).then(function (response) {
            return response.json().then(function (json) {
                return { ok: response.ok, json: json };
            });
        }).then(function (result) {
            submitBtn.disabled = false;

            if (result.ok) {
                // Picks up the flashed success toast and refreshes the
                // header/lock state - same as Manage Listing Status.
                window.location.reload();
            } else if (result.json && result.json.errors) {
                Object.keys(result.json.errors).forEach(function (field) {
                    var el = modalEl.querySelector('[data-error-for="' + field + '"]');
                    if (el) {
                        el.textContent = result.json.errors[field][0];
                    } else {
                        showAlert(result.json.errors[field][0]);
                    }
                });
            } else {
                showAlert(genericError);
            }
        }).catch(function () {
            submitBtn.disabled = false;
            showAlert(genericError);
        });
    });
})();
</script>
