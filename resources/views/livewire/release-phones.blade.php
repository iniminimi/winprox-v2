<div class="wp-dashboard-release-phones">
    @if ($allowed && $open && $workers !== null)
        <x-wp-modal closeMethod="closeModal" aria-labelledby="release-phones-title">
            <div class="wp-card wp-card-pad wp-stack wp-modal-card wp-modal-card--wide">
                <div class="wp-modal-head">
                    <h2 id="release-phones-title" class="wp-section-title">{{ __('dashboard.release_phone.title') }}</h2>
                    <x-wp-modal-close wire:click="closeModal" />
                </div>
                <p class="wp-muted">{{ __('dashboard.release_phone.intro') }}</p>

                @if ($flash)
                    <div class="wp-flash wp-flash--success">{{ $flash }}</div>
                @endif
                @error('release') <p class="wp-error">{{ $message }}</p> @enderror

                <div class="wp-field">
                    <label class="wp-label" for="release-phones-search">{{ __('dashboard.release_phone.search') }}</label>
                    <input id="release-phones-search" type="search" class="wp-input" wire:model.live.debounce.300ms="search" autocomplete="off">
                </div>

                <div class="wp-list wp-list--entity-rows">
                    @forelse ($workers as $worker)
                        @php
                            $parts = array_values(array_filter([
                                $worker->clock_device_id !== null ? __('dashboard.release_phone.has_phone') : null,
                                $worker->hasClockPin() ? __('dashboard.release_phone.has_pin') : null,
                                $worker->passkey_credentials_exists ? __('dashboard.release_phone.has_passkey') : null,
                                $worker->field_icon_locked_at !== null ? __('dashboard.release_phone.locked') : null,
                            ]));
                        @endphp
                        <div class="wp-issue-row" wire:key="release-phone-{{ $worker->id }}">
                            <div class="wp-grow wp-stack-tight">
                                <p class="wp-issue-card-title">{{ $worker->displayName() }}</p>
                                <p class="wp-issue-card-meta">{{ implode(' · ', array_filter([$worker->team?->name, implode(', ', $parts)])) }}</p>
                            </div>
                            <button type="button"
                                    class="btn btn--primary btn--sm"
                                    wire:click="release({{ $worker->id }})"
                                    wire:confirm="{{ __('dashboard.release_phone.confirm', ['name' => $worker->displayName()]) }}">
                                {{ __('dashboard.release_phone.action') }}
                            </button>
                        </div>
                    @empty
                        <p class="wp-muted">{{ __('dashboard.release_phone.empty') }}</p>
                    @endforelse
                </div>

                @if ($workers->hasPages())
                    <div class="wp-pagination">
                        {{ $workers->links() }}
                    </div>
                @endif
            </div>
        </x-wp-modal>
    @endif
</div>
