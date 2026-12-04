<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" translate="no" data-theme="{{ $uiTheme ?? 'simple' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@if (app()->environment('staging'))[TEST] @endif{{ $title ?? 'WinProx' }}</title>
    @include('partials.social-meta')
    @include('partials.favicon')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="wp-shell wp-auth-body">
    <x-environment-banner />
    <div class="wp-auth">
        <div class="wp-auth-card wp-card">
            <div class="wp-auth-top">
                @include('partials.wp-lang-switch', ['variant' => 'inline'])
            </div>

            @unless ($hideAuthLogo ?? false)
                <a href="{{ route('welcome') }}" class="wp-auth-logo-link" aria-label="{{ __('welcome.back_home') }}">
                    <span class="wp-auth-logo-frame">
                        @if (file_exists(public_path('images/Winprox_logo_200.png')))
                            <img src="{{ asset('images/Winprox_logo_200.png') }}" alt="" class="wp-auth-logo-img" width="180" height="auto" />
                        @elseif (file_exists(public_path('images/Winprox_logo_300.png')))
                            <img src="{{ asset('images/Winprox_logo_300.png') }}" alt="" class="wp-auth-logo-img" width="120" height="120" />
                        @else
                            <span class="wp-auth-logo">WinProx</span>
                        @endif
                    </span>
                    <span class="wp-auth-tagline">{{ __('common.brand.tagline') }}</span>
                </a>
            @endunless

            <div class="wp-auth-content">
                {{ $slot }}
            </div>

            @include('partials.wp-auth-legal-links')

            <p class="wp-auth-copyright">&copy; {{ date('Y') }} WinProx</p>
            <x-deployed-version />
        </div>
    </div>

    @livewireScripts
</body>
</html>
