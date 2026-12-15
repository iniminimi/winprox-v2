{{-- Berichten: gesprekkenlijst (gsm-portaal en beheer). Parameters: $conversations, $openMethod, $newMethod. --}}
<div class="wp-stack" wire:key="messages-conversations">
    <button type="button" class="btn btn--primary btn--block" wire:click="{{ $newMethod }}">
        {{ __('portal.messages.new') }}
    </button>
    <div class="wp-list">
        @forelse ($conversations as $item)
            <button type="button" class="wp-tile" wire:click="{{ $openMethod }}('{{ $item['partner']->key() }}')" wire:key="conversation-{{ $item['partner']->key() }}">
                <span class="wp-cluster">
                    <span class="wp-tile-title">{{ $item['name'] }}</span>
                    @if ($item['unread'] > 0)
                        <span class="wp-pill wp-pill--new">{{ $item['unread'] }}</span>
                    @endif
                </span>
                <span class="wp-tile-sub">{{ \Illuminate\Support\Str::limit((string) $item['last']->description, 80) }}</span>
                <span class="wp-tile-sub">{{ $item['last']->created_at?->isoFormat('D MMM HH:mm') }}</span>
            </button>
        @empty
            <div class="wp-card wp-card-pad"><p class="wp-muted">{{ __('portal.messages.empty') }}</p></div>
        @endforelse
    </div>
</div>
