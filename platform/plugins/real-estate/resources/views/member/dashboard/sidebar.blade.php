@php
    $currentRoute = Route::currentRouteName();
    $isWizard = Str::startsWith($currentRoute, 'public.member.properties.wizard.')
        || in_array($currentRoute, ['public.member.properties.create', 'public.member.properties.edit']);
@endphp
<div class="col-12 col-md-3 col-xl-2 sidebar-layout dashboard-nav">
  <button type="button" class="dashboard-sidebar__toggle" id="dashboardSidebarToggle" aria-expanded="false" aria-controls="dashboardSidebarMenu">
    <i class="fas fa-bars dashboard-sidebar__icon"></i>
    <span>{{ trans('plugins/real-estate::dashboard.dashboard_sidebar_title') }}</span>
    <i class="fas fa-chevron-down dashboard-sidebar__chevron"></i>
  </button>
  <nav class="list-group sidebar-layout dashboard-nav__menu" id="dashboardSidebarMenu" aria-label="{{ __('Dashboard menu') }}">
    <a class="list-group-item list-group-item-action dashboard-nav__item @if ($currentRoute == 'member.dashboard') active @endif"
      href="{{ route('member.dashboard') }}" @if ($currentRoute == 'member.dashboard') aria-current="page" @endif>
      <i class="fas fa-home"></i><span class="dashboard-nav__label">{{ trans('plugins/real-estate::dashboard.dashboard_sidebar_title') }}</span>
    </a>
    <a class="list-group-item list-group-item-action dashboard-nav__item @if ($currentRoute == 'public.member.properties.index') active @endif"
      href="{{ route('public.member.properties.index') }}" @if ($currentRoute == 'public.member.properties.index') aria-current="page" @endif>
      <i class="far fa-newspaper"></i><span class="dashboard-nav__label">{{ trans('plugins/real-estate::account-property.properties') }}</span>
    </a>
    @if (auth('member')->user()->canPost())
      <a class="list-group-item list-group-item-action dashboard-nav__item @if ($isWizard) active @endif"
        href="{{ route('public.member.properties.wizard.show') }}" @if ($isWizard) aria-current="page" @endif>
        <i class="far fa-edit"></i><span class="dashboard-nav__label">{{ trans('plugins/real-estate::account-property.write_property') }}</span>
      </a>
    @endif
    <a class="list-group-item list-group-item-action dashboard-nav__item @if ($currentRoute == 'public.member.notes') active @endif"
      href="{{ route('public.member.notes') }}" @if ($currentRoute == 'public.member.notes') aria-current="page" @endif>
      <i class="far fa-sticky-note"></i><span class="dashboard-nav__label">{{ __('Notes') }}</span>
    </a>
    <a class="list-group-item list-group-item-action dashboard-nav__item @if ($currentRoute == 'public.member.favourites') active @endif"
      href="{{ route('public.member.favourites') }}" @if ($currentRoute == 'public.member.favourites') aria-current="page" @endif>
      <i class="far fa-heart"></i><span class="dashboard-nav__label">{{ __('Favourite Properties') }}</span>
    </a>
    <a class="list-group-item list-group-item-action dashboard-nav__item @if ($currentRoute == 'public.member.packages') active @endif"
      href="{{ route('public.member.packages') }}" @if ($currentRoute == 'public.member.packages') aria-current="page" @endif>
      <i class="far fa-credit-card"></i><span class="dashboard-nav__label">{{ trans('plugins/real-estate::account.buy_credits') }}</span>
      <span class="badge badge-info dashboard-nav__badge">{{ auth('member')->user()->credits }} {{ trans('plugins/real-estate::account.credits') }}</span>
    </a>

    <span class="dashboard-nav__section">{{ __('Account') }}</span>
    <a href="{{ route('member.settings') }}"
      class="list-group-item list-group-item-action dashboard-nav__item @if (in_array($currentRoute, ['member.settings', 'public.member.settings'])) active @endif">
      <i class="fas fa-user-circle"></i><span class="dashboard-nav__label">{{ trans('plugins/real-estate::dashboard.sidebar_information') }}</span>
    </a>
    <a href="{{ route('public.member.security') }}"
      class="list-group-item list-group-item-action dashboard-nav__item @if ($currentRoute == 'public.member.security') active @endif">
      <i class="fas fa-user-lock"></i><span class="dashboard-nav__label">{{ trans('plugins/real-estate::dashboard.sidebar_security') }}</span>
    </a>
  </nav>
</div>
