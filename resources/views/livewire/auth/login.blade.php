@php
    $hasLoginError = $errors->any() || session()->has('error');
@endphp
<div class="wp-auth-login">
    <div class="wp-auth-brand" wire:key="login-brand-{{ $hasLoginError ? 'attention' : 'logo' }}">
        @if ($hasLoginError)
            <div class="wp-auth-logo-link wp-auth-logo-link--static" role="img" aria-label="{{ __('welcome.back_home') }}">
                <span class="wp-page-icon wp-page-icon--assistant" aria-hidden="true">
                    <video
                        class="wp-page-icon__video"
                        src="{{ asset('video/assistant_attention.mp4') }}"
                        width="80"
                        height="80"
                        autoplay
                        loop
                        muted
                        playsinline
                        preload="auto"
                    ></video>
                </span>
                <span class="wp-auth-tagline">{{ __('common.brand.tagline') }}</span>
            </div>
        @else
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
        @endif
    </div>

    @if (session('status'))
        <div class="wp-auth-notice wp-auth-notice--success" role="status">{{ session('status') }}</div>
    @endif

    @if (session('error'))
        <div class="wp-auth-notice wp-auth-notice--error" role="alert">{{ session('error') }}</div>
    @endif

    @if ($errors->any())
        <div class="wp-auth-notice wp-auth-notice--error" role="alert">
            {{ $errors->first() }}
        </div>
    @endif

    <form wire:submit="login" class="wp-auth-form wp-stack" x-data="{ show: false }">
        <input
            type="email"
            id="email"
            class="wp-input"
            wire:model="email"
            placeholder="{{ __('auth.email') }}"
            aria-label="{{ __('auth.email') }}"
            autocomplete="{{ $passkeyOnDevice ? 'username webauthn' : 'username' }}"
            autofocus
        >
        @error('email')
            <p class="wp-error">{{ $message }}</p>
        @enderror

        <div class="wp-input-group">
            <input
                type="password"
                :type="show ? 'text' : 'password'"
                id="password"
                class="wp-input"
                wire:model="password"
                placeholder="{{ __('auth.password') }}"
                aria-label="{{ __('auth.password') }}"
                autocomplete="current-password"
            >
            <button
                type="button"
                class="wp-input-reveal"
                @click="show = !show"
                :aria-label="show ? '{{ __('auth.hide_password') }}' : '{{ __('auth.show_password') }}'"
            >
                <x-wp-icon name="eye" class="wp-icon" x-show="!show" />
                <x-wp-icon name="eye-slash" class="wp-icon" x-show="show" x-cloak />
            </button>
        </div>
        @error('password')
            <p class="wp-error">{{ $message }}</p>
        @enderror

        <div class="wp-auth-forgot">
            <a href="{{ route('password.request') }}">{{ __('auth.forgot_link') }}</a>
        </div>

        <button type="submit" class="btn btn--primary btn--block" wire:loading.attr="disabled" wire:target="login">
            <x-wp-spinner wire:loading wire:target="login" class="wp-mr-2" />
            <span wire:loading.remove wire:target="login">{{ __('auth.submit') }}</span>
            <span wire:loading wire:target="login">{{ __('auth.loading') }}</span>
        </button>
    </form>

    @if ($passkeyOnDevice)
        <div
            class="wp-auth-secondary wp-stack-tight"
            wire:ignore
            x-data="wpPasskeyLogin({
                urls: {
                    options: @js(route('login.passkey.options')),
                    login: @js(route('login.passkey')),
                },
                i18n: @js([
                    'failed' => __('auth.passkey.errors.failed'),
                    'cancelled' => __('auth.passkey.errors.cancelled'),
                    'unsupported' => __('auth.passkey.errors.unsupported'),
                ]),
            })"
        >
            <x-wp-tooltip :text="__('auth.passkey.balloon_login')" wrap class="wp-tooltip--full" x-bind:class="{ 'wp-tooltip--open': busy }">
                <button type="button" class="btn btn--ghost btn--block wp-passkey-btn" @click="useButton()" :disabled="busy">
                    <x-wp-icon name="fingerprint" />
                    <span>{{ __('auth.passkey.submit') }}</span>
                </button>
            </x-wp-tooltip>
            <p class="wp-error" role="alert" x-show="error" x-text="error" x-cloak></p>
        </div>
    @endif

    @if ($entraEnabled)
        <div class="wp-auth-secondary">
            <a href="{{ route('auth.microsoft.redirect') }}" class="btn btn--ghost btn--block">
                {{-- Officieel Microsoft-vierkant; 1rem zodat .btn-hoogte (2.5rem) gelijk blijft. --}}
                <svg class="wp-ms-logo" viewBox="0 0 21 21" aria-hidden="true" focusable="false">
                    <rect x="1" y="1" width="9" height="9" fill="#f25022" />
                    <rect x="11" y="1" width="9" height="9" fill="#7fba00" />
                    <rect x="1" y="11" width="9" height="9" fill="#00a4ef" />
                    <rect x="11" y="11" width="9" height="9" fill="#ffb900" />
                </svg>
                {{ __('auth.microsoft.submit') }}
            </a>
        </div>
    @endif

    <div class="wp-auth-secondary">
        <a href="{{ route('register') }}" class="btn btn--ghost btn--block">{{ __('auth.register_cta') }}</a>
    </div>
</div>
