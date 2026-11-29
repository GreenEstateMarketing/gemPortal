{{--
    Shared site navbar, included via {!! Theme::partial('site-header') !!} from:
    - partials/header.blade.php and partials/inner-header.blade.php (every public page)
    - plugins/real-estate::member.layouts.member_skeleton (member dashboard)
    - plugins/real-estate::account.layouts.skeleton (agent dashboard)

    One markup/CSS/JS source for all three contexts (Theme::partial() resolves
    the active theme from a persisted setting, not from an active Theme::scope(),
    so it works fine from the plugin-owned dashboard skeletons too).

    Nav links are hardcoded (Projects/Properties/Agents/Add Property/Wanted) to
    match what the old member/account dashboard headers already hardcoded -
    the DB-configurable "main-menu" Menu location has different, unrelated
    seeded links (News/Careers/Contact) and no route for Agents/Wanted, so it
    isn't used here. "Add Property" keeps the existing guard-aware routing
    (member wizard / account wizard / guest wizard) copied from those headers.

    Uses the site's real logo asset (theme_option('logo'), same as every
    other header) rather than a hand-drawn mark, since that file already is
    the icon + "GEMlisting" + tagline lockup.

    No Bootstrap-JS dependency (dropdown/hamburger use plain classList
    toggles in site-header.js) because the two dashboard skeletons don't
    reliably load Bootstrap's JS bundle the way theme pages do.
--}}
<header class="gem-header" id="gem-site-header">
    <div class="gem-header__inner">
        <a class="gem-header__brand" href="{{ route('public.single') }}">
            @if (theme_option('logo'))
                <img src="{{ RvMedia::getImageUrl(theme_option('logo')) }}" alt="{{ theme_option('site_title') }}">
            @else
                <span class="gem-header__brand-text">{{ theme_option('site_title') }}</span>
            @endif
        </a>

        <button type="button" class="gem-header__toggle" id="gemHeaderToggle" aria-label="{{ __('Toggle navigation') }}" aria-expanded="false">
            <span></span><span></span><span></span>
        </button>

        <nav class="gem-header__nav" id="gemHeaderNav">
            <ul class="gem-header__links">
                <li><a href="{{ route('public.projects') }}">{{ __('Projects') }}</a></li>
                <li><a href="{{ route('public.properties') }}">{{ __('Properties') }}</a></li>
                <li><a href="/agents">{{ __('Agents') }}</a></li>
                <li>
                    <a href="{{ auth('member')->check() ? route('public.member.properties.wizard.show') : (auth('account')->check() ? route('public.account.properties.wizard.show') : route('general-property-wizard.show')) }}">
                        <svg class="gem-header__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/></svg>
                        {{ __('Add Property') }}
                    </a>
                </li>
                <li>
                    <a href="{{ route('wanted') }}">
                        <svg class="gem-header__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                        {{ __('Wanted') }}
                    </a>
                </li>

                <li class="gem-header__locale">
                    <a href="{{ route('locale.switch', 'en') }}" class="{{ app()->getLocale() === 'en' ? 'is-active' : '' }}">English</a>
                    <span class="gem-header__locale-sep">|</span>
                    <a href="{{ route('locale.switch', 'ur') }}" class="{{ app()->getLocale() === 'ur' ? 'is-active' : '' }}">اردو</a>
                </li>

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
                        <li class="gem-header__currency">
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
                        </li>
                    @endif
                @endif

                @if (auth('account')->check() || auth('member')->check())
                    @php
                        $gemHeaderGuard = auth('account')->check() ? 'account' : 'member';
                        $gemHeaderUser = auth($gemHeaderGuard)->user();
                        $gemHeaderName = $gemHeaderGuard === 'member' ? $gemHeaderUser->full_name : $gemHeaderUser->getFullName();
                        $gemHeaderAvatar = $gemHeaderGuard === 'account' && $gemHeaderUser->image_path
                            ? url('storage/' . $gemHeaderUser->image_path)
                            : $gemHeaderUser->avatar_url;
                        $gemHeaderDashboard = $gemHeaderGuard === 'member' ? route('member.dashboard') : route('public.account.dashboard');
                        $gemHeaderSettings = $gemHeaderGuard === 'member' ? route('member.settings') : route('public.account.settings');
                        $gemHeaderLogout = $gemHeaderGuard === 'member' ? route('public.member.logout') : route('public.account.logout');
                    @endphp
                    <li class="gem-header__account">
                        <button type="button" class="gem-header__account-toggle" id="gemHeaderAccountToggle" aria-expanded="false">
                            <img src="{{ $gemHeaderAvatar }}" alt="{{ $gemHeaderName }}">
                            <span>{{ $gemHeaderName }}</span>
                        </button>
                        <div class="gem-header__account-menu" id="gemHeaderAccountMenu">
                            <a href="{{ $gemHeaderDashboard }}">{{ __('Dashboard') }}</a>
                            <a href="{{ $gemHeaderSettings }}">{{ __('Edit Profile') }}</a>
                            <form action="{{ $gemHeaderLogout }}" method="POST" id="gemHeaderLogoutForm">
                                @csrf
                                <button type="submit">{{ __('Log Out') }}</button>
                            </form>
                        </div>
                    </li>
                @else
                    <li class="gem-header__auth">
                        <a class="gem-header__login" href="{{ route('member.login') }}">
                            <svg class="gem-header__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3"/></svg>
                            {{ __('Login') }}
                        </a>
                        <a class="gem-header__register" href="{{ route('member.register') }}">{{ __('Register') }}</a>
                    </li>
                @endif
            </ul>
        </nav>
    </div>
</header>
