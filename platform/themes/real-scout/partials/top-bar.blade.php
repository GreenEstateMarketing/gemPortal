{{--
    Green utility bar above the shared navbar (partials/site-header.blade.php
    renders it, so it shows on every public page and both dashboards).
    Holds the tagline, contact details, language links and the display-
    currency picker. The currency picker keeps its gemHeaderCurrency* ids so
    js/site-header.js drives it unchanged. Styles live in css/site-header.css.
--}}
<div class="top-bar">
    <div class="top-bar__inner">
        <div class="top-bar__left">
            <span class="top-bar__item">
                <svg class="top-bar__icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5z"/></svg>
                {{ __('Your Trusted Real Estate Partner') }}
            </span>
        </div>
        <div class="top-bar__right">
            @if (theme_option('hotline'))
                <a href="tel:{{ theme_option('hotline') }}" class="top-bar__item top-bar__contact" aria-label="{{ theme_option('hotline') }}">
                    <svg class="top-bar__icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25 11.4 11.4 0 0 0 3.6.57 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.45.57 3.6a1 1 0 0 1-.25 1z"/></svg>
                    <span class="top-bar__label">{{ theme_option('hotline') }}</span>
                </a>
            @endif
            @if (theme_option('email'))
                <a href="mailto:{{ theme_option('email') }}" class="top-bar__item top-bar__contact" aria-label="{{ theme_option('email') }}">
                    <svg class="top-bar__icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M20 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2zm0 4-8 5-8-5V6l8 5 8-5z"/></svg>
                    <span class="top-bar__label">{{ theme_option('email') }}</span>
                </a>
            @endif

            <div class="gem-header__locale">
                <a href="{{ route('locale.switch', 'en') }}" class="{{ app()->getLocale() === 'en' ? 'is-active' : '' }}">English</a>
                <span class="gem-header__locale-sep">|</span>
                <a href="{{ route('locale.switch', 'ur') }}" class="{{ app()->getLocale() === 'ur' ? 'is-active' : '' }}">اردو</a>
            </div>

            {{-- Display currency: per visitor (app_currency cookie), never
                 saved to the database - see CurrencySupport. --}}
            @if (function_exists('get_all_currencies'))
                @php
                    $gemHeaderCurrencies = get_all_currencies();
                    $gemHeaderCurrency = get_application_currency();
                @endphp
                @if (count($gemHeaderCurrencies) > 1)
                    @php
                        $gemFlagNames = currency_flag_choices();
                        // Search box only once the list is long enough to need it.
                        $gemCurrencySearchable = count($gemHeaderCurrencies) > 5;
                    @endphp
                    <div class="gem-header__currency">
                        <button type="button" class="gem-header__currency-toggle" id="gemHeaderCurrencyToggle"
                            aria-haspopup="true" aria-expanded="false" aria-label="{{ __('Change currency') }}">
                            @if ($gemFlagUrl = currency_flag_url($gemHeaderCurrency))
                                <img class="gem-header__flag" src="{{ $gemFlagUrl }}" alt="" width="18" height="13">
                            @endif
                            <span>{{ $gemHeaderCurrency->title }}</span>
                            <svg class="gem-header__caret" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg>
                        </button>
                        <div class="gem-header__currency-menu" id="gemHeaderCurrencyMenu">
                            @if ($gemCurrencySearchable)
                                <div class="gem-header__currency-search">
                                    <input type="search" id="gemHeaderCurrencySearch" autocomplete="off"
                                        placeholder="{{ trans('plugins/real-estate::currency.search_currency') }}"
                                        aria-label="{{ trans('plugins/real-estate::currency.search_currency') }}">
                                </div>
                            @endif
                            <div class="gem-header__currency-list" role="menu">
                                @foreach ($gemHeaderCurrencies as $gemCurrencyItem)
                                    @php
                                        $gemItemFlag = currency_flag($gemCurrencyItem);
                                    @endphp
                                    <a href="{{ route('public.change-currency', $gemCurrencyItem->title) }}" role="menuitem" rel="nofollow"
                                        class="{{ $gemCurrencyItem->id == $gemHeaderCurrency->id ? 'is-active' : '' }}"
                                        data-search="{{ strtolower($gemCurrencyItem->title . ' ' . $gemCurrencyItem->symbol . ' ' . ($gemItemFlag ? $gemFlagNames[$gemItemFlag] : '')) }}">
                                        <span class="gem-header__currency-name">
                                            @if ($gemItemFlag)
                                                <img class="gem-header__flag" src="{{ asset(BASE_LANGUAGE_FLAG_PATH . $gemItemFlag . '.svg') }}" alt="" width="18" height="13" loading="lazy">
                                            @endif
                                            <span class="gem-header__currency-code">{{ $gemCurrencyItem->title }}</span>
                                        </span>
                                        @if ($gemCurrencyItem->symbol && $gemCurrencyItem->symbol !== $gemCurrencyItem->title)
                                            <span class="gem-header__currency-symbol">{{ $gemCurrencyItem->symbol }}</span>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                            @if ($gemCurrencySearchable)
                                <p class="gem-header__currency-empty" id="gemHeaderCurrencyEmpty" hidden>
                                    {{ trans('plugins/real-estate::currency.no_currency_found') }}
                                </p>
                            @endif
                        </div>
                    </div>
                @endif
            @endif
        </div>
    </div>
</div>
