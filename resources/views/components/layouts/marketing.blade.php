@props([
    'title' => null,
    'socialTitle' => null,
    'socialDescription' => null,
    'socialImage' => null,
    'socialUrl' => null,
    'jsonLdGraphs' => [],
    'promoEngagePage' => null,
    'promoTrackingToken' => null,
    'promoHasVideo' => false,
])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" translate="no" data-theme="standard">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="wp-date-locale" content="{{ \App\Support\Translation\LocaleSupport::dateInputLang() }}">
    <title>@if (app()->environment('staging'))[TEST] @endif{{ $title ?? __('welcome.meta_title') }}</title>
    @include('partials.social-meta', [
        'title' => $socialTitle ?? __('welcome.social.og_title'),
        'description' => $socialDescription ?? __('welcome.social.og_description'),
        'image' => $socialImage['url'] ?? null,
        'imageWidth' => $socialImage['width'] ?? null,
        'imageHeight' => $socialImage['height'] ?? null,
        'imageType' => $socialImage['type'] ?? null,
        'url' => $socialUrl ?? url()->current(),
    ])
    @include('partials.wp-json-ld', ['graphs' => $jsonLdGraphs ?? []])
    @include('partials.favicon')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body
    class="wp-shell wp-welcome-shell"
    @if (! empty($promoEngagePage) && ! empty($promoTrackingToken))
        data-promo-engage-url="{{ route('promo.track.engage') }}"
        data-promo-engage-page="{{ $promoEngagePage }}"
    @endif
    @if (! empty($promoTrackingToken) && ! empty($promoHasVideo))
        data-promo-tracking="1"
        data-promo-track-url="{{ route('promo.track.video') }}"
    @endif
>
    <x-environment-banner />
    <div class="wp-welcome-top">
        @include('partials.wp-welcome-nav')
    </div>

    <main class="wp-welcome-marketing-main">
        {{ $slot }}
    </main>

    @livewireScripts
</body>
</html>
