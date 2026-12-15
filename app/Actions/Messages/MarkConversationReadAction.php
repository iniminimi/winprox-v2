<?php

namespace App\Actions\Messages;

use App\Data\Messages\MessageParticipant;
use App\Models\DirectMessage;
use App\Models\Tenant;

/**
 * Zet de ongelezen berichten van een partner aan deze deelnemer op gelezen.
 * Geeft het aantal bijgewerkte berichten terug.
 */
class MarkConversationReadAction
{
    public function handle(Tenant $tenant, MessageParticipant $actor, MessageParticipant $partner): int
    {
        return DirectMessage::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', (int) $tenant->id)
            ->sentBy($partner)
            ->receivedBy($actor)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
}
