{{--
    "Rate your agent" dialog - opened from the Operations column of the member's
    My Properties table (public/js/real-member-user.js: .rate_modal click) and
    submitted to POST /member/rate. Styled in public/custom/css/dashboard-table.css
    (#ratingModal). The ids and field names (property_id, agent_id, rating,
    comment) are what that script and rateSave() expect.
--}}
@php
    $rateCaptions = [1 => __('Poor'), 2 => __('Fair'), 3 => __('Good'), 4 => __('Very good'), 5 => __('Excellent')];
@endphp
<div class="rating-section">
    <div class="modal fade" id="ratingModal" tabindex="-1" role="dialog" aria-labelledby="ratingModalTitle" aria-hidden="true"
        data-text-saved="{{ __('Rating saved successfully') }}"
        data-text-failed="{{ __('Something went wrong. Please try again.') }}"
        data-captions="{{ json_encode($rateCaptions) }}"
        data-caption-default="{{ __('Tap a star to rate') }}">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content rate-dialog">
                <div class="rate-dialog__head">
                    <button type="button" class="rate-dialog__close" data-dismiss="modal" aria-label="{{ __('Close') }}">&times;</button>
                    <img id="agent_img" class="rate-dialog__avatar" alt="" hidden>
                    <span id="agent_initials" class="rate-dialog__avatar rate-dialog__avatar--initials" aria-hidden="true"></span>
                    <p class="rate-dialog__eyebrow">{{ __('Rate your agent') }}</p>
                    <h4 class="rate-dialog__name" id="ratingModalTitle"><strong id="agent_name"></strong></h4>
                    <p class="rate-dialog__property" id="rate_property_name" hidden></p>
                </div>

                <form id="rateform" method="post" novalidate>
                    <input type="hidden" id="property_id" name="property_id" />
                    <input type="hidden" id="agent_id" name="agent_id" />

                    <div class="rate-dialog__body">
                        {{-- Radios are in 5..1 order and shown reversed, so "this star and every one before it" lights up with plain CSS --}}
                        <div class="rate-dialog__stars" role="radiogroup" aria-label="{{ __('Rating') }}">
                            @for ($i = 5; $i >= 1; $i--)
                                <input type="radio" name="rating" value="{{ $i }}" id="rate-star-{{ $i }}">
                                <label for="rate-star-{{ $i }}" data-value="{{ $i }}" title="{{ $i }} / 5"><i class="fas fa-star" aria-hidden="true"></i><span class="sr-only">{{ $i }}</span></label>
                            @endfor
                        </div>
                        <p class="rate-dialog__caption" id="rate_caption" aria-live="polite">{{ __('Tap a star to rate') }}</p>
                        <div class="rate-dialog__error" id="rate_error" role="alert" hidden>{{ __('Please choose a star rating') }}</div>

                        <div class="rate-dialog__field">
                            <label for="comment">{{ __('Add a comment') }} <span>({{ __('optional') }})</span></label>
                            <textarea class="form-control" id="comment" name="comment" rows="4" maxlength="500"
                                placeholder="{{ __('How was your experience with this agent?') }}"></textarea>
                            <div class="rate-dialog__count"><span id="rate_count">0</span>/500</div>
                        </div>
                    </div>

                    <div class="rate-dialog__foot">
                        <button type="button" class="rate-dialog__btn rate-dialog__btn--ghost" data-dismiss="modal">{{ __('Cancel') }}</button>
                        <button id="rate_send" class="rate-dialog__btn rate-dialog__btn--primary" type="button">{{ __('Submit rating') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
