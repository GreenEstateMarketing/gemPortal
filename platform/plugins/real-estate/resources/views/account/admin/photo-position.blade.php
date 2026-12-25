{{--
    SCRUM-126 - choose which part of the agent's photo shows in the fixed
    photo frames on public pages. The photo is never cropped: dragging it in
    the square frame sets a CSS object-position (e.g. "50% 30%"), stored in
    re_accounts.image_position and applied to every public photo frame
    (Account::photo_position). The previews show the other public shapes.

    Follows the image_path media picker above it; agent-form.js picks up
    a newly chosen / removed image and handles the dragging.

    Expects: $imageUrl (current photo URL or null), $position ("x% y%").
--}}
<div class="form-group agent-photo-position" data-photo-position data-storage-url="{{ rtrim(Storage::url('/'), '/') }}/" @if (! $imageUrl) hidden @endif>
    <label class="control-label">{{ trans('plugins/real-estate::account.photo_position') }}</label>
    <p class="help-block">{{ trans('plugins/real-estate::account.photo_position_hint') }}</p>
    <input type="hidden" name="image_position" value="{{ $position }}" data-photo-position-input>

    <div class="agent-photo-position__row">
        <div class="agent-photo-position__main">
            <div class="agent-photo-position__frame agent-photo-position__frame--square" data-photo-position-frame>
                <img src="{{ $imageUrl }}" alt="" draggable="false" style="object-position: {{ $position }};" data-photo-position-img>
            </div>
            <div class="agent-photo-position__caption">
                {{ trans('plugins/real-estate::account.photo_position_card') }}
                <button type="button" class="btn btn-default btn-sm agent-photo-position__reset" data-photo-position-reset>
                    <i class="fa fa-compress"></i> {{ trans('plugins/real-estate::account.photo_position_reset') }}
                </button>
            </div>
        </div>

        <div class="agent-photo-position__previews">
            <div>
                <div class="agent-photo-position__frame agent-photo-position__frame--portrait">
                    <img src="{{ $imageUrl }}" alt="" style="object-position: {{ $position }};" data-photo-position-img>
                </div>
                <div class="agent-photo-position__caption">{{ trans('plugins/real-estate::account.photo_position_portrait') }}</div>
            </div>
            <div>
                <div class="agent-photo-position__frame agent-photo-position__frame--round">
                    <img src="{{ $imageUrl }}" alt="" style="object-position: {{ $position }};" data-photo-position-img>
                </div>
                <div class="agent-photo-position__caption">{{ trans('plugins/real-estate::account.photo_position_avatar') }}</div>
            </div>
        </div>
    </div>
</div>
