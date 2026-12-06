<div>
    @if ($show)
        <section class="wp-card wp-card-pad wp-stack-tight">
            @if ($done)
                <p class="wp-text-body" role="status">{{ __('auth.passkey.registered') }}</p>
            @else
                <h2 class="wp-section-title">{{ __('dashboard.passkey_offer.title') }}</h2>
                <p class="wp-text-body">{{ __('dashboard.passkey_offer.body') }}</p>
                <p class="wp-muted">{{ __('dashboard.passkey_offer.shared') }}</p>
                <div
                    class="wp-stack-tight"
                    wire:ignore
                    x-data="wpPasskeyRegister({
                        urls: {
                            options: @js(route('passkeys.options')),
                            register: @js(route('passkeys.store')),
                            known: @js(route('passkeys.known')),
                        },
                        i18n: @js([
                            'failed' => __('auth.passkey.errors.register_failed'),
                            'cancelled' => __('auth.passkey.errors.cancelled'),
                            'unsupported' => __('auth.passkey.errors.unsupported_register'),
                            'exists' => __('auth.passkey.errors.exists'),
                        ]),
                    })"
                >
                    <div class="wp-cluster">
                        <x-wp-tooltip :text="__('auth.passkey.balloon_register')" wrap x-bind:class="{ 'wp-tooltip--open': busy }">
                            <button type="button" class="btn btn--primary wp-passkey-btn" @click="register()" :disabled="busy">
                                <x-wp-icon name="fingerprint" />
                                <span>{{ __('dashboard.passkey_offer.yes') }}</span>
                            </button>
                        </x-wp-tooltip>
                        <button type="button" class="btn btn--ghost" wire:click="later" :disabled="busy">{{ __('dashboard.passkey_offer.later') }}</button>
                        <button type="button" class="btn btn--ghost" wire:click="decline" :disabled="busy">{{ __('dashboard.passkey_offer.never') }}</button>
                    </div>
                    <p class="wp-error" role="alert" x-show="error" x-text="error" x-cloak></p>
                </div>
            @endif
        </section>
    @endif
</div>
