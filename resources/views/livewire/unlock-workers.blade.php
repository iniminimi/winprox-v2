<div class="wp-dashboard-unlock-workers">
    @if ($allowed && $open && $workers !== null)
        <x-wp-modal closeMethod="closeModal" aria-labelledby="unlock-workers-title">
            <div class="wp-card wp-card-pad wp-stack wp-modal-card wp-modal-card--wide">
                <div class="wp-modal-head">
                    <h2 id="unlock-workers-title" class="wp-section-title">{{ __('dashboard.unlock_workers.title') }}</h2>
                    <x-wp-modal-close wire:click="closeModal" />
                </div>
                <p class="wp-muted">{{ __('dashboard.unlock_workers.intro') }}</p>

                @if ($flash)
                    <div class="wp-flash wp-flash--success">{{ $flash }}</div>
                @endif
                @error('unlock') <p class="wp-error">{{ $message }}</p> @enderror

                <div class="wp-list wp-list--entity-rows">
                    @forelse ($workers as $worker)
                        <div class="wp-issue-row" wire:key="unlock-worker-{{ $worker->id }}">
                            <div class="wp-grow wp-stack-tight">
                                <p class="wp-issue-card-title">{{ $worker->displayName() }}</p>
                                <p class="wp-issue-card-meta">{{ $worker->team?->name }}</p>
                            </div>
                            <button type="button"
                                    class="btn btn--primary btn--sm"
                                    wire:click="unlock({{ $worker->id }})"
                                    wire:confirm="{{ __($resetsPin ? 'dashboard.unlock_workers.confirm_pin' : 'dashboard.unlock_workers.confirm_icon', ['name' => $worker->displayName()]) }}">
                                {{ __('dashboard.unlock_workers.action') }}
                            </button>
                        </div>
                    @empty
                        <p class="wp-muted">{{ __('dashboard.unlock_workers.empty') }}</p>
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
