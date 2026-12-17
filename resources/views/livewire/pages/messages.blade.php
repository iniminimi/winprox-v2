<div class="wp-stack">
    <x-wp-page-head-title
        icon="chat-bubble"
        :title="__('portal.messages.title')"
        help-page="messages"
        :subtitle="__('portal.messages.subtitle')"
    />

    @if ($conversation !== null)
        <div class="wp-card wp-card-pad wp-stack">
            <div class="wp-cluster">
                <button type="button" class="btn btn--ghost btn--sm" wire:click="closeConversation">&larr; {{ __('portal.back') }}</button>
                <h2 class="wp-subhead">{{ $conversation['name'] }}</h2>
            </div>
            @include('partials.wp-messages-conversation', [
                'conversation' => $conversation,
                'actor' => $actor,
                'sendMethod' => 'send',
                'model' => 'description',
                'pollMethod' => 'refreshConversation',
            ])
        </div>
    @else
        <div class="wp-card wp-card-pad">
            @include('partials.wp-messages-conversations', [
                'conversations' => $conversations,
                'openMethod' => 'openConversation',
                'newMethod' => 'openContacts',
            ])
        </div>
    @endif

    @if ($contacts !== null)
        <x-wp-modal closeMethod="closeContacts" aria-labelledby="messages-contacts-title">
            <div class="wp-card wp-modal-card wp-modal-card--wide">
                <div class="wp-modal-head wp-modal-head--bordered">
                    <h2 id="messages-contacts-title" class="wp-section-title">{{ __('portal.messages.contacts_title') }}</h2>
                    <x-wp-modal-close wire:click="closeContacts" />
                </div>
                <div class="wp-modal-body">
                    @include('partials.wp-messages-contacts', [
                        'contacts' => $contacts,
                        'openMethod' => 'openConversation',
                    ])
                </div>
            </div>
        </x-wp-modal>
    @endif
</div>
