<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Actions\Messages\CountUnreadDirectMessagesAction;
use App\Actions\Messages\ListConversationsAction;
use App\Actions\Messages\ListMessageContactsAction;
use App\Actions\Messages\MarkConversationReadAction;
use App\Actions\Messages\SendDirectMessageAction;
use App\Actions\Messages\ShowConversationAction;
use App\Data\Messages\MessageParticipant;
use App\Data\Messages\SendMessageData;
use App\Http\Requests\Messages\SendDirectMessageRequest;
use App\Models\Tenant;
use App\Models\Worker;
use Illuminate\Support\Facades\Validator;

/**
 * Berichten op het gsm-portaal (Clock Point): tegel → gesprekken → gesprek.
 * Het portaal bepaalt de aangemelde uitvoerder; alle logica zit in Actions.
 */
trait ManagesPortalMessages
{
    public bool $messagesOpen = false;

    /** Open gesprek ("worker:12" / "user:7"); leeg = gesprekkenlijst. */
    public string $messagesWith = '';

    public bool $messagesContactsOpen = false;

    public string $messageDescription = '';

    abstract protected function portalMessagesWorker(): ?Worker;

    public function openMessages(): void
    {
        if ($this->portalMessagesContext() === null) {
            return;
        }

        $this->messagesOpen = true;
        $this->messagesWith = '';
        $this->messagesContactsOpen = false;
        $this->messageDescription = '';
        $this->resetErrorBag('messageDescription');
    }

    public function closeMessages(): void
    {
        if ($this->messagesWith !== '' || $this->messagesContactsOpen) {
            $this->messagesWith = '';
            $this->messagesContactsOpen = false;
            $this->messageDescription = '';
            $this->resetErrorBag('messageDescription');

            return;
        }

        $this->messagesOpen = false;
    }

    public function openMessageContacts(): void
    {
        if ($this->portalMessagesContext() === null) {
            return;
        }

        $this->messagesContactsOpen = true;
    }

    public function openMessageConversation(string $key): void
    {
        $context = $this->portalMessagesContext();
        $partner = MessageParticipant::fromKey($key);
        if ($context === null || $partner === null) {
            return;
        }

        $this->messagesOpen = true;
        $this->messagesWith = $key;
        $this->messagesContactsOpen = false;
        $this->messageDescription = '';
        $this->resetErrorBag('messageDescription');
        app(MarkConversationReadAction::class)->handle($context[0], $context[1], $partner);
    }

    /** Poll terwijl een gesprek open staat: nieuwe berichten meteen gelezen. */
    public function refreshMessageConversation(): void
    {
        $context = $this->portalMessagesContext();
        $partner = MessageParticipant::fromKey($this->messagesWith);
        if ($context === null || $partner === null) {
            return;
        }

        app(MarkConversationReadAction::class)->handle($context[0], $context[1], $partner);
    }

    public function sendPortalMessage(SendDirectMessageAction $send): void
    {
        $context = $this->portalMessagesContext();
        $partner = MessageParticipant::fromKey($this->messagesWith);
        if ($context === null || $partner === null) {
            return;
        }

        $validated = Validator::make(
            ['messageDescription' => $this->messageDescription],
            ['messageDescription' => SendDirectMessageRequest::descriptionRules()['description']],
        )->validate();

        try {
            $send->handle($context[0], $context[1], new SendMessageData($partner, (string) $validated['messageDescription']));
        } catch (\InvalidArgumentException $e) {
            $this->addError('messageDescription', __(match ($e->getMessage()) {
                'recipient_not_allowed' => 'portal.messages.errors.not_allowed',
                'messages_disabled' => 'portal.messages.errors.disabled',
                default => 'portal.messages.errors.generic',
            }));

            return;
        }

        $this->messageDescription = '';
    }

    /**
     * Viewdata voor tegel en schermen. Zonder Berichten of zonder aangemelde
     * uitvoerder: niets tonen.
     *
     * @return array<string, mixed>
     */
    protected function portalMessagesView(): array
    {
        $context = $this->portalMessagesContext();
        if ($context === null) {
            return ['messagesAvailable' => false, 'messagesUnreadCount' => 0];
        }

        [$tenant, $actor] = $context;
        $view = [
            'messagesAvailable' => true,
            'messagesUnreadCount' => app(CountUnreadDirectMessagesAction::class)->handle((int) $tenant->id, $actor),
            'messagesActor' => $actor,
        ];

        if (! $this->messagesOpen) {
            return $view;
        }

        $partner = MessageParticipant::fromKey($this->messagesWith);
        $conversation = null;
        if ($partner !== null) {
            try {
                $conversation = app(ShowConversationAction::class)->handle($tenant, $actor, $partner);
            } catch (\InvalidArgumentException) {
                $this->messagesWith = '';
            }
        }

        return $view + [
            'messagesConversation' => $conversation,
            'messagesContacts' => $this->messagesContactsOpen && $conversation === null
                ? app(ListMessageContactsAction::class)->handle($tenant, $actor)
                : null,
            'messagesConversations' => $conversation === null && ! $this->messagesContactsOpen
                ? app(ListConversationsAction::class)->handle($tenant, $actor)
                : collect(),
        ];
    }

    /**
     * @return array{0: Tenant, 1: MessageParticipant}|null
     */
    private function portalMessagesContext(): ?array
    {
        $worker = $this->portalMessagesWorker();
        if ($worker === null || ! $worker->is_active) {
            return null;
        }

        $tenant = Tenant::query()->find((int) $worker->tenant_id);
        if (! $tenant instanceof Tenant || ! $tenant->messagesEnabled()) {
            return null;
        }

        return [$tenant, MessageParticipant::worker($worker)];
    }
}
