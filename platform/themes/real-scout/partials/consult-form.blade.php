<form action="{{ route('public.send.consult') }}" method="post" id="contact-form" class="generic-form">
    @csrf
    <input type="hidden" value="{{ $type }}" name="type">
    <input type="hidden" value="{{ $data->id }}" name="data_id">
    <div class="head"><i class="fas fa-comment-dots"></i> {{ __('Consult Us') }}</div>
    <div class="form-group">
        <input type="text" name="name" class="form-control" placeholder="{{ __('Name') }} *"
              required>
    </div>
    <div class="form-group">
        <input type="text" name="phone" class="form-control" placeholder="{{ __('Phone') }} *"
              required>
    </div>
    <div class="form-group">
        <input type="text" name="email" class="form-control " placeholder="{{ __('Email') }}">
    </div>
    <div class="form-group">
        <input type="text" class="form-control" placeholder="{{ __('Subject') }} *" value="{{ $data->name ?? $data->getFullName() }}" readonly>
    </div>
    <div class="form-group">
        <select id="interest" name="interest" class="form-control">
                <option value="buy">{{ __('Buy') }}</option>
                <option value="rent">{{ __('Rent') }}</option>
                <option value="15 days">{{ __('15 days') }}</option>
        </select>
    </div>
    <div class="form-group">
        <textarea name="content" class="form-control" rows="5" placeholder="{{ __('Message') }}"></textarea>
    </div>
    @if (setting('enable_captcha') && is_plugin_active('captcha'))
        <div class="form-group">
            {!! Captcha::display() !!}
        </div>
    @endif
    <div class="form-group">
        <button type="submit" class="btn btn-lg btn-orange btn-block">{{ __('Send') }}</button>
    </div>
    <div class="clearfix"></div>
    <br>
    <div class="alert alert-success text-success text-left" style="display: none;">
        <span></span>
    </div>
    <div class="alert alert-danger text-danger text-left" style="display: none;">
        <span></span>
    </div>
</form>
