{{-- Berichten: één gesprek (gsm-portaal en beheer).
     Parameters: $conversation, $actor, $sendMethod, $model, $pollMethod. --}}
<div class="wp-stack" wire:poll.visible.20s="{{ $pollMethod }}">
    <div>
        <div class="wp-help-chat-messages" role="log" aria-live="polite">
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
</div>
