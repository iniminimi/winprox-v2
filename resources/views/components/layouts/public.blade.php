@props([
    'portalBgUrl' => null,
    'showAssistant' => false,
    'bodyClass' => null,
    'socialTitle' => null,
    'socialDescription' => null,
    'socialUrl' => null,
    'socialImage' => null,
    'ogContext' => 'portal',
    'promoTrackingToken' => null,
])

@php
    use App\Enums\UiTheme;
    use App\Support\Ui\UiThemeResolver;

    $tenant = \App\Support\Tenancy::id() ? \App\Models\Tenant::find(\App\Support\Tenancy::id()) : null;
    $portalTheme = $uiTheme ?? UiThemeResolver::resolvePortal();
    $tenantCustomThemeVars = '';

    if ($tenant && $tenant->custom_theme_active) {
        $bg = $tenant->custom_theme_bg ?? '#e7e8ec';
        $btn = $tenant->custom_theme_btn ?? '#059669';
        $tenantCustomThemeVars = "--wp-bg: {$bg}; --wp-accent: {$btn}; --wp-accent-strong: {$btn};";
    }

    $applyTenantCustomTheme = $tenantCustomThemeVars !== ''
        && UiTheme::tryFromString($portalTheme) === UiTheme::Simple;

    if ($portalBgUrl === null) {
        $portalBgUrl = $tenant ? $tenant->portalBackgroundPublicUrl() : null;
    }

    $winproxSiteLocale = \App\Support\Translation\LocaleSupport::normalize(app()->getLocale());
    $winproxSiteUrl = 'https://www.winprox.app/'.$winproxSiteLocale;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" translate="no"
      data-theme="{{ $portalTheme }}"
      @if ($applyTenantCustomTheme || $portalBgUrl)
          style="{{ $tenantCustomThemeVars }}{{ $portalBgUrl ? ' --wp-portal-bg: url(\'' . $portalBgUrl . '?v=' . now()->timestamp . '\');' : '' }}"
      @endif
      x-data="{
          tenantCustomTheme: @js($tenantCustomThemeVars !== '' ? $tenantCustomThemeVars : null),
          portalBgStyle: @js($portalBgUrl ? '--wp-portal-bg: url(\'' . $portalBgUrl . '?v=' . now()->timestamp . '\');' : null)
      }"
      x-on:ui-theme-changed.window="
          document.documentElement.dataset.theme = $event.detail.theme;
          let styles = [];
          if ($event.detail.theme === 'simple' && tenantCustomTheme) {
              styles.push(tenantCustomTheme);
          }
          if ($event.detail.theme !== 'dark' && portalBgStyle) {
              styles.push(portalBgStyle);
          }
          document.documentElement.style.cssText = styles.join(' ');
      ">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta http-equiv="Permissions-Policy" content="geolocation=(self)">
    <title>@if (app()->environment('staging'))[TEST] @endif{{ $title ?? 'WinProx' }}</title>
    @include('partials.social-meta', [
        'title' => $socialTitle ?? __('portal.social.og_title'),
        'description' => $socialDescription ?? __('portal.social.og_description'),
        'url' => $socialUrl,
        'image' => $socialImage,
        'ogContext' => $ogContext,
    ])
    @include('partials.favicon')
    @stack('head')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script>
        if (window.matchMedia('(display-mode: standalone)').matches
            || window.matchMedia('(display-mode: fullscreen)').matches
            || window.matchMedia('(display-mode: minimal-ui)').matches
            || window.navigator.standalone === true) {
            document.documentElement.classList.add('wp-pwa-standalone');
        }
        try {
            window.localStorage.removeItem('wp-push-decided');
        } catch (e) {}
        if ('Notification' in window) {
            if (Notification.permission === 'granted') {
                document.documentElement.classList.add('wp-push-ready');
            } else if (Notification.permission === 'denied') {
                document.documentElement.classList.add('wp-push-blocked');
            }
        }
    </script>
    <style>
        html:not(.wp-pwa-standalone) [data-wp-push-enable],
        html:not(.wp-pwa-standalone) [data-wp-push-blocked],
        html.wp-push-ready [data-wp-push-enable],
        html.wp-push-ready [data-wp-push-blocked],
        html.wp-push-asking [data-wp-push-enable] { display: none !important; }
    </style>
    @livewireStyles
</head>
<body class="wp-shell {{ $bodyClass ?? 'wp-public-body' }}"
      @if ($promoTrackingToken) data-promo-tracking="1" data-promo-track-url="{{ route('promo.track.video') }}" data-promo-engage-url="{{ route('promo.track.engage') }}" @endif>
    <x-environment-banner />
    @if ($showAssistant && config('portal.assistant_enabled'))
        <x-wp-help-assistant :portal="true" />
    @endif
    <main class="wp-portal">
        {{ $slot }}
        
        <div class="wp-portal-footer">
            <a
                href="{{ $winproxSiteUrl }}"
                class="wp-portal-footer__link"
                target="_blank"
                rel="noopener noreferrer"
            >{{ __('portal.powered_by') }}</a>
            <x-deployed-version />
        </div>
    </main>

    @livewireScripts
    <script>
        window.__translations = window.__translations || {};
        window.__translations['portal.unit.upload_failed_offline'] = @json(__('portal.unit.upload_failed_offline'));
        window.__translations['portal.field_sync.online'] = @json(__('portal.field_sync.online'));
        window.__translations['portal.field_sync.saved_on_device'] = @json(__('portal.field_sync.saved_on_device'));
        window.__translations['portal.field_sync.syncing'] = @json(__('portal.field_sync.syncing'));
        window.__translations['portal.field_sync.synced'] = @json(__('portal.field_sync.synced'));
        window.__translations['portal.field_sync.error'] = @json(__('portal.field_sync.error'));
        window.__translations['portal.field_sync.queue_full'] = @json(__('portal.field_sync.queue_full'));
        window.__translations['portal.field_sync.will_sync'] = @json(__('portal.field_sync.will_sync'));
        window.__translations['common.photo.crop_title'] = @json(__('common.photo.crop_title'));
        window.__translations['common.photo.crop_apply'] = @json(__('common.photo.crop_apply'));
        window.__translations['common.button.cancel'] = @json(__('common.button.cancel'));
        window.__wpFieldSync = Object.assign(window.__wpFieldSync || {}, {
            url: @json(route('portal.field-sync')),
        });
        if ('serviceWorker' in navigator) {
            const path = window.location.pathname;
            if (path.startsWith('/melden') || path.startsWith('/time') || path.startsWith('/cp/') || path.startsWith('/ops')) {
                navigator.serviceWorker.register('/sw-portal.js?v=6', { scope: '/', updateViaCache: 'none' }).catch(() => {});
            }
        }
    </script>
</body>
</html>