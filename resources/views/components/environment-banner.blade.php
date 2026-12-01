{{-- Testomgeving (APP_ENV=staging): vaste balk bovenaan; de spacer duwt de inhoud naar beneden. --}}
@if (app()->environment('staging'))
    <div class="wp-env-banner" role="status">
        <span class="wp-env-banner__label">{{ __('common.env_banner.label') }}</span>
        <span>{{ __('common.env_banner.staging') }}</span>
    </div>
    <div class="wp-env-banner-spacer" aria-hidden="true"></div>
@endif
