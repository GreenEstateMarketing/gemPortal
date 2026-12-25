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

    Brand = the admin-uploaded logo (theme_option('logo')) plus the
    "Green Properties" wordmark next to it. The green utility bar above
    (tagline, contact, language, currency) is partials/top-bar.blade.php.

    No Bootstrap-JS dependency (dropdown/hamburger use plain classList
    toggles in site-header.js) because the two dashboard skeletons don't
    reliably load Bootstrap's JS bundle the way theme pages do.
--}}
{!! Theme::partial('top-bar') !!}
{!! Theme::partial('js-translations') !!}
<header class="gem-header" id="gem-site-header">
    <div class="gem-header__inner">
        <a class="gem-header__brand" href="{{ route('public.single') }}" aria-label="{{ __('Green Properties') }}">
            @if (theme_option('logo'))
                <img src="{{ RvMedia::getImageUrl(theme_option('logo')) }}" alt="">
                <span class="gem-header__brand-divider" aria-hidden="true"></span>
            @endif
            <span class="gem-header__brand-name"><span class="is-accent">{{ __('Green') }}</span> {{ __('Properties') }}</span>
        </a>

        <button type="button" class="gem-header__toggle" id="gemHeaderToggle" aria-label="{{ __('Toggle navigation') }}" aria-expanded="false">
            <span></span><span></span><span></span>
        </button>

        <nav class="gem-header__nav" id="gemHeaderNav">
            <ul class="gem-header__links">
                @php
                    $gemNavActive = fn (...$patterns) => request()->routeIs(...$patterns) ? 'is-active' : '';
                @endphp
                <li>
                    <a href="{{ route('public.projects') }}" class="{{ $gemNavActive('public.projects', 'public.project.*', 'public.project-by-city') }}">
                        <svg class="gem-header__icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M4 21V5a1 1 0 0 1 1-1h8a1 1 0 0 1 1 1v4h5a1 1 0 0 1 1 1v11h-2v-2h-3v2h-3v-2H9v2H4zm3-13v2h2V8H7zm4 0v2h2V8h-2zm-4 4v2h2v-2H7zm4 0v2h2v-2h-2zm5 0v2h2v-2h-2z"/></svg>
                        {{ __('Projects') }}
                    </a>
                </li>
                <li>
                    <a href="{{ route('public.properties') }}" class="{{ $gemNavActive('public.properties', 'public.properties-by-city', 'public.property.*', 'public.property-category') }}">
                        <svg class="gem-header__icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 3 2 11.5h3V21h5.5v-6h3v6H19v-9.5h3z"/></svg>
                        {{ __('Properties') }}
                    </a>
                </li>
                <li>
                    <a href="/agents" class="{{ $gemNavActive('public.agent', 'public.agent.*', 'public.agent-application.*') }}">
                        <svg class="gem-header__icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm7 0a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM1 20c0-3.3 3.6-6 8-6s8 2.7 8 6v1H1v-1zm17 1v-1c0-1.7-.6-3.2-1.7-4.4C20.3 15.9 23 17.7 23 20v1h-5z"/></svg>
                        {{ __('Agents') }}
                    </a>
                </li>
                <li>
                    <a class="gem-header__cta" href="{{ auth('member')->check() ? route('public.member.properties.wizard.show') : (auth('account')->check() ? route('public.account.properties.wizard.show') : route('general-property-wizard.show')) }}">
                        <svg class="gem-header__icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm1 14h-2v-3H8v-2h3V8h2v3h3v2h-3v3z"/></svg>
                        {{ __('Add Property') }}
                    </a>
                </li>
                <li>
                    <a href="{{ route('wanted') }}" class="{{ $gemNavActive('wanted') }}">
                        <svg class="gem-header__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9z"/></svg>
                        {{ __('Wanted') }}
                    </a>
                </li>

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
                            <img src="{{ $gemHeaderAvatar }}" style="object-position: {{ $gemHeaderGuard === 'account' ? $gemHeaderUser->photo_position : '50% 50%' }};" alt="{{ $gemHeaderName }}">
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
                        <a class="gem-header__register" href="{{ route('member.register') }}">{{ __('Register') }}</a>
                        <a class="gem-header__login" href="{{ route('member.login') }}">{{ __('Login') }}</a>
                    </li>
                @endif
            </ul>
        </nav>
    </div>
</header>
