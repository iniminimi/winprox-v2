<?php

declare(strict_types=1);

namespace App\Livewire\Pages;

use App\Actions\Messages\ListConversationsAction;
use App\Actions\Messages\ListMessageContactsAction;
use App\Actions\Messages\MarkConversationReadAction;
use App\Actions\Messages\SendDirectMessageAction;
use App\Actions\Messages\ShowConversationAction;
use App\Data\Messages\MessageParticipant;
use App\Data\Messages\SendMessageData;
use App\Http\Requests\Messages\SendDirectMessageRequest;
use App\Models\DirectMessage;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Berichten in het beheer: eigen gesprekken van de ingelogde medewerker.
 * Lijst → gesprek (zelfde opbouw als op het gsm-portaal). Privé: geen
 * manier om gesprekken van anderen te openen.
 */
#[Layout('components.layouts.app')]
#[Title('WinProx')]
class Messages extends Component
{
    use AuthorizesRequests;

    /** Open gesprek: "worker:12" of "user:7"; leeg = lijst. */
    #[Url(as: 'met')]
    public string $with = '';

    public bool $contactsOpen = false;

    public string $description = '';

    public function mount(): void
    {
        $this->authorize('viewAny', DirectMessage::class);

        if ($this->with !== '' && MessageParticipant::fromKey($this->with) === null) {
            $this->with = '';
        }

        $this->markOpenConversationRead();
    }

    public function openConversation(string $key): void
    {
        $this->authorize('viewAny', DirectMessage::class);

        if (MessageParticipant::fromKey($key) === null) {
            return;
        }

        $this->with = $key;
        $this->contactsOpen = false;
        $this->description = '';
        $this->resetErrorBag();
        $this->markOpenConversationRead();
    }

    public function closeConversation(): void
    {
        $this->with = '';
        $this->description = '';
        $this->resetErrorBag();
    }

    public function openContacts(): void
    {
        $this->authorize('create', DirectMessage::class);
        $this->contactsOpen = true;
    }

    public function closeContacts(): void
    {
        $this->contactsOpen = false;
    }

    /** Poll terwijl een gesprek open staat: nieuwe berichten meteen gelezen. */
    public function refreshConversation(): void
    {
        $this->markOpenConversationRead();
    }

    public function send(SendDirectMessageAction $send): void
    {
        $this->authorize('create', DirectMessage::class);

        $partner = MessageParticipant::fromKey($this->with);
        if ($partner === null) {
            return;
        }

        $validated = Validator::make(
            ['description' => $this->description],
            SendDirectMessageRequest::descriptionRules(),
        )->validate();

        try {
            $send->handle($this->tenant(), $this->actor(), new SendMessageData($partner, (string) $validated['description']));
        } catch (\InvalidArgumentException $e) {
            $this->addError('description', __(match ($e->getMessage()) {
                'recipient_not_allowed' => 'messages.errors.not_allowed',
                'messages_disabled' => 'messages.errors.disabled',
                default => 'messages.errors.generic',
            }));

            return;
        }

        $this->description = '';
    }

    private function markOpenConversationRead(): void
    {
        $partner = MessageParticipant::fromKey($this->with);
        if ($partner === null) {
            return;
        }

        app(MarkConversationReadAction::class)->handle($this->tenant(), $this->actor(), $partner);
    }

    private function actor(): MessageParticipant
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return MessageParticipant::user($user);
    }

    private function tenant(): Tenant
    {
        $tenant = auth()->user()?->tenant;
        abort_unless($tenant instanceof Tenant, 403);

        return $tenant;
    }

    public function render(
        ListConversationsAction $conversations,
        ListMessageContactsAction $contacts,
        ShowConversationAction $show,
    ) {
        $tenant = $this->tenant();
        $actor = $this->actor();
        $partner = MessageParticipant::fromKey($this->with);

        $conversation = null;
        if ($partner !== null) {
            try {
                $conversation = $show->handle($tenant, $actor, $partner);
            } catch (\InvalidArgumentException) {
                $this->with = '';
            }
        }

        return view('livewire.pages.messages', [
            'actor' => $actor,
            'conversation' => $conversation,
            'conversations' => $conversation === null ? $conversations->handle($tenant, $actor) : collect(),
            'contacts' => $this->contactsOpen ? $contacts->handle($tenant, $actor) : null,
        ]);
    }
}
