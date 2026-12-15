<?php

namespace App\Actions\Messages;

use App\Data\Messages\MessageParticipant;
use App\Models\DirectMessage;
use App\Models\Tenant;
use Illuminate\Support\Collection;

/**
 * Eén gesprek tussen de deelnemer en een gesprekspartner: de laatste
 * berichten in volgorde, de naam van de partner en of antwoorden nog kan.
 */
class ShowConversationAction
{
    public const MAX_MESSAGES = 200;

    public function __construct(
        private ResolveMessageParticipantAction $resolve,
        private ListMessageContactsAction $contacts,
    ) {}

    /**
     * @return array{partner: MessageParticipant, name: string, can_reply: bool, messages: Collection<int, DirectMessage>}
     */
    public function handle(Tenant $tenant, MessageParticipant $actor, MessageParticipant $partner): array
    {
        $person = $this->resolve->handle($tenant, $partner);

        $messages = DirectMessage::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', (int) $tenant->id)
            ->between($actor, $partner)
            ->orderByDesc('id')
            ->limit(self::MAX_MESSAGES)
            ->get()
            ->reverse()
            ->values();

        $match = $this->contacts->handle($tenant, $actor, $partner);

        return [
            'partner' => $partner,
            'name' => ResolveMessageParticipantAction::displayName($person),
            'can_reply' => $tenant->messagesEnabled() && ($match['workers']->isNotEmpty() || $match['users']->isNotEmpty()),
            'messages' => $messages,
        ];
    }
}
