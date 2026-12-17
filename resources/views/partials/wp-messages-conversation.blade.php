{{-- Berichten: één gesprek (gsm-portaal en beheer).
     Parameters: $conversation, $actor, $sendMethod, $model, $pollMethod, optioneel $backMethod. --}}
{{-- Zoals een chat-app: bij openen staat het laatste bericht in beeld, net boven het
     invoerveld. Bij een nieuw bericht (poll of verzenden) opnieuw; een poll zonder nieuw
     bericht laat de scrollpositie met rust. De wire:key per partner zorgt dat Livewire dit
     blok vers opbouwt in plaats van de lijst ervoor om te vormen; anders start Alpine niet. --}}
<div class="wp-stack" wire:key="messages-conversation-{{ $conversation['partner']->key() }}" wire:poll.visible.20s="{{ $pollMethod }}"
     x-data="{
         count: -1,
         toLatest() {
             const log = this.$refs.log;
             const n = log.querySelectorAll('.wp-help-chat-bubble').length;
             if (n <= this.count) { this.count = n; return; }
             this.count = n;
             const go = () => {
                 log.scrollTop = log.scrollHeight;
                 this.$root.lastElementChild?.scrollIntoView({ block: 'end' });
             };
             requestAnimationFrame(go);
             setTimeout(go, 150);
         },
     }"
     x-init="$nextTick(() => toLatest()); new MutationObserver(() => toLatest()).observe($refs.log, { childList: true })">
    <div>
        <div class="wp-help-chat-messages" role="log" aria-live="polite" x-ref="log">
            @forelse ($conversation['messages'] as $message)
                @php $mine = $message->isSentBy($actor); @endphp
                <div @class(['wp-help-chat-bubble', 'wp-help-chat-bubble--user' => $mine, 'wp-help-chat-bubble--assistant' => ! $mine]) wire:key="direct-message-{{ $message->id }}">
                    <p>{!! nl2br(e($message->description)) !!}</p>
                    <p class="wp-muted wp-text-sm">{{ $message->created_at?->isoFormat('D MMM HH:mm') }}</p>
                </div>
            @empty
                <p class="wp-muted">{{ __('portal.messages.conversation_empty') }}</p>
            @endforelse
        </div>
    </div>

    @if ($conversation['can_reply'])
        <form wire:submit="{{ $sendMethod }}" class="wp-stack-tight">
            <label class="wp-field">
                <span class="wp-label">{{ __('portal.messages.placeholder') }}</span>
                <textarea class="wp-textarea" rows="3" maxlength="500" wire:model="{{ $model }}"></textarea>
            </label>
            @error($model) <p class="wp-error">{{ $message }}</p> @enderror
            <button type="submit" class="btn btn--primary btn--block" wire:loading.attr="disabled" wire:target="{{ $sendMethod }}">
                {{ __('portal.messages.send') }}
            </button>
        </form>
    @else
        <p class="wp-muted">{{ __('portal.messages.read_only') }}</p>
    @endif
    @isset($backMethod)
        {{-- Gsm-portaal: ook onderaan terug, want het gesprek opent bij het laatste bericht. --}}
        <x-wp-portal-back wire:click="{{ $backMethod }}" />
    @endisset
</div>
