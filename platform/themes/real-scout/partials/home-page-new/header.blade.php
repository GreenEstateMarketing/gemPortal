{{--
    Path in theme:  platform/themes/YOUR_THEME/partials/home-page-new/header.blade.php
    Rendered via:   {!! Theme::partial('home-page-new/header') !!}

    This partial opens <html>, <head> and <body> since it's the first thing
    rendered on the home page. Whichever partial you render last on this page
    (e.g. a footer partial) needs to close </body></html>.
--}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta content="width=device-width, initial-scale=1, minimum-scale=1, maximum-scale=5, user-scalable=1"
        name="viewport" />

    {{-- Theme::header() outputs the <title>, SEO meta tags, and the theme's registered CSS/JS.
         Do not add a separate <title> tag here - it's already handled below. --}}
    {!! Theme::header() !!}

    {{-- Header-specific stylesheet for this design --}}
    <link rel="stylesheet" href="{{ Theme::asset()->url('css/home-page-new/header.css') }}">

    {{-- "USP Showcase" section stylesheet (the GREEN PROPERTIES-experience
         section right after the hero) - same dependency on header.css's
         :root custom properties, and reuses its .btn-primary class. --}}
    <link rel="stylesheet" href="{{ Theme::asset()->url('css/home-page-new/usp-showcase.css') }}">

    {{-- "Our Parent Companies" section stylesheet - same dependency on
         header.css's :root custom properties. --}}
    <link rel="stylesheet" href="{{ Theme::asset()->url('css/home-page-new/our-parent-companies.css') }}">

    {{-- "How It Works" section stylesheet - same dependency on header.css's
         :root custom properties. --}}
    <link rel="stylesheet" href="{{ Theme::asset()->url('css/home-page-new/how-it-works.css') }}">

    {{-- "About Us" section stylesheet - same dependency on header.css's
         :root custom properties. --}}
    <link rel="stylesheet" href="{{ Theme::asset()->url('css/home-page-new/about-us.css') }}">

    {{-- "Search By Property Type" section stylesheet - same dependency on
         header.css's :root custom properties (and reuses --how-bg from
         how-it-works.css, with its own fallback value). --}}
    <link rel="stylesheet" href="{{ Theme::asset()->url('css/home-page-new/property-categories.css') }}">

    {{-- "Meet Our Expert Agents" section stylesheet - same dependencies. --}}
    <link rel="stylesheet" href="{{ Theme::asset()->url('css/home-page-new/meet-agents.css') }}">

    {{-- "What Our Clients Say" section stylesheet - same dependencies. --}}
    <link rel="stylesheet" href="{{ Theme::asset()->url('css/home-page-new/testimonials.css') }}">

    {{-- "Ready To Make Your Move" CTA section - same dependencies, also
         reuses the shared .btn-outline class defined above. --}}
    <link rel="stylesheet" href="{{ Theme::asset()->url('css/home-page-new/cta-move.css') }}">

    {{-- Green theme overrides for every home section - must load last. --}}
    <link rel="stylesheet" href="{{ Theme::asset()->url('css/home-page-new/home-green.css') }}?v={{ @filemtime(public_path('themes/real-scout/css/home-page-new/home-green.css')) }}">

    {{-- Site footer stylesheet is now registered globally in config.php's
         beforeRenderTheme (so the footer renders the same on every public
         page), so it's loaded via Theme::header() above - no separate
         <link> needed here. --}}

    {{-- Display fonts used in the hero headline / nav text. Swap for theme_option('primary_font')
         if you'd rather keep this on the same font system as the rest of the theme. --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Source+Sans+Pro:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>

<body @if (current_site_direction() == 'rtl') dir="rtl" @endif class="home-page-new">

<header class="site-header">

    {!! Theme::partial('site-header') !!}

    {{-- ============ HERO SECTION ============ --}}
    <div class="hero">
        <div class="hero__overlay"></div>
        <div class="container hero__inner">

            <div class="hero__content">
                <span class="hero__eyebrow">
                    <i class="icon-home"></i>
                    {{ __('Find Your Perfect Space') }}
                </span>
                @php
                    // Same visibility rules as the public listing
                    // (PropertyRepository: approved, not unpublished, inside the
                    // publish window, not expired/disabled), cached like Meet Agents.
                    $heroPropertyCount = \Illuminate\Support\Facades\Cache::remember('home_hero_property_count', now()->addMinutes(15), function () {
                        return \Botble\RealEstate\Models\Property::query()
                            ->notExpired()
                            ->notDisabled()
                            ->where('status', '!=', \Botble\RealEstate\Enums\PropertyStatusEnum::UNPUBLISHED)
                            ->where('moderation_status', \Botble\RealEstate\Enums\ModerationStatusEnum::APPROVED)
                            ->where('date_published', '>=', \Botble\RealEstate\Models\Property::publishWindowCutoff())
                            ->count();
                    });
                @endphp
                <h1 class="hero__heading">
                    {{ __('Start your search with') }}<br>
                    <span class="hero__heading--accent">{{ __(':count verified listings from trusted local realtors', ['count' => number_format($heroPropertyCount)]) }}</span>
                </h1>
                <p class="hero__text">
                    {{ __('Discover premium homes, apartments, commercial properties and plots with GREEN PROPERTIES. Your trusted partner for buying, selling and renting real estate.') }}
                </p>
                <div class="hero__actions">
                    <a href="{{ route('public.properties') }}" class="btn-primary">
                        {{ __('Explore Properties') }}
                        <i class="icon-arrow-right"></i>
                    </a>
                    <a href="{{ route('public.agent.list') }}" class="btn-outline">{{ __('Talk to an Agent') }}</a>
                </div>
            </div>

            <div class="hero__search-wrapper">
                {!! Theme::partial('home-page-new/search-bar') !!}
            </div>

        </div>
    </div>

</header>