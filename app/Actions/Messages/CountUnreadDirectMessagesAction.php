<?php

namespace App\Actions\Messages;

use App\Data\Messages\MessageParticipant;
use App\Models\DirectMessage;

/** Aantal ongelezen berichten voor de teller op de tegel en in het menu. */
class CountUnreadDirectMessagesAction
{
    public function handle(int $tenantId, MessageParticipant $participant): int
    {
        return DirectMessage::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->receivedBy($participant)
            ->whereNull('read_at')
            ->count();
    }
}
