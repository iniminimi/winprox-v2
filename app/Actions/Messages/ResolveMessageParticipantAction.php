<?php

namespace App\Actions\Messages;

use App\Data\Messages\MessageParticipant;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use InvalidArgumentException;

/**
 * Zoekt de persoon achter een deelnemer binnen deze tenant (ook als die
 * intussen gedeactiveerd is). Onbekend of andere tenant → participant_not_found.
 */
class ResolveMessageParticipantAction
{
    public function handle(Tenant $tenant, MessageParticipant $participant): Worker|User
    {
        $person = $participant->isWorker()
            ? Worker::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->whereKey($participant->id)->first()
            : User::query()->where('tenant_id', $tenant->id)->where('is_superuser', false)->whereKey($participant->id)->first();

        if ($person === null) {
            throw new InvalidArgumentException('participant_not_found');
        }

        return $person;
    }

    public static function displayName(Worker|User $person): string
    {
        return $person instanceof Worker ? $person->displayName() : trim((string) $person->name);
    }
}
