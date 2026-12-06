<div class="wp-stack">
    <p class="wp-muted">{{ __('settings.passkeys.hint') }}</p>

    @if ($credentials->isEmpty())
        <p class="wp-text-body">{{ __('settings.passkeys.empty') }}</p>
    @else
        <div class="wp-list">
            @foreach ($credentials as $credential)
                <div class="wp-row wp-row--wrap" wire:key="my-passkey-{{ $credential->id }}">
                    <div class="wp-grow wp-stack-tight">
                        <span class="wp-text-body"><strong>{{ $credential->device_label }}</strong></span>
                        <span class="wp-muted">
                            {{ __('settings.passkeys.added', ['date' => $credential->created_at?->timezone('Europe/Brussels')->format('d-m-Y')]) }}
                            ·
                            @if ($credential->last_used_at)
                                {{ __('settings.passkeys.last_used', ['date' => $credential->last_used_at->timezone('Europe/Brussels')->format('d-m-Y H:i')]) }}
                            @else
                                {{ __('settings.passkeys.never_used') }}
                            @endif
                        </span>
                    </div>
                    <button
                        type="button"
                        class="btn btn--ghost btn--sm"
                        wire:click="revoke({{ $credential->id }})"
                        wire:confirm="{{ __('settings.passkeys.remove_confirm') }}"
                    >{{ __('settings.passkeys.remove') }}</button>
                </div>
            @endforeach
        </div>
    @endif

    @if ($organisationAllows)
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
                    <button type="button" class="btn btn--primary btn--sm wp-passkey-btn" @click="register()" :disabled="busy">
                        <x-wp-icon name="fingerprint" />
                        <span>{{ __('settings.passkeys.add') }}</span>
                    </button>
                </x-wp-tooltip>
            </div>
            <p class="wp-hint">{{ __('dashboard.passkey_offer.shared') }}</p>
            <p class="wp-text-body" role="status" x-show="done" x-cloak>{{ __('auth.passkey.registered') }}</p>
            <p class="wp-error" role="alert" x-show="error" x-text="error" x-cloak></p>
        </div>
    @else
        <p class="wp-hint">{{ __('settings.passkeys.disabled') }}</p>
    @endif
</div>
