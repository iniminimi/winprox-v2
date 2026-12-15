<div wire:poll.visible.60s>
    <a href="{{ route('messages.index') }}"
       class="wp-nav-link {{ $active ? 'is-active' : '' }}"
       @click="nav = false">
        <x-wp-icon name="chat-bubble" class="wp-nav-icon" />
        <span>{{ __('common.nav.messages') }}</span>
        @if ($unread > 0)
            <span class="wp-pill wp-pill--new">{{ $unread }}</span>
        @endif
    </a>
</div>
