<?php

declare(strict_types=1);

namespace App\Actions\Portal;

use App\Actions\Workers\UnlockWorkerAction;
use App\Models\InternalTeam;
use App\Models\Worker;
use InvalidArgumentException;

/**
 * Teamleader op de werkvloer: na eigen bevestiging een geblokkeerde collega
 * van het eigen team ontgrendelen. Icoon, pincode en gsm blijven staan.
 */
class TeamleaderUnlockWorkerAction
{
    public function __construct(private UnlockWorkerAction $unlock) {}

    public function handle(InternalTeam $team, Worker $actingTeamleader, Worker $target): Worker
    {
        if (! $actingTeamleader->is_teamleader || ! $actingTeamleader->is_active) {
            throw new InvalidArgumentException('not_teamleader');
        }

        if ((int) $actingTeamleader->internal_team_id !== (int) $team->id
            || (int) $target->internal_team_id !== (int) $team->id
            || (int) $target->tenant_id !== (int) $team->tenant_id) {
            throw new InvalidArgumentException('wrong_team');
        }

        if ((int) $actingTeamleader->id === (int) $target->id) {
            throw new InvalidArgumentException('cannot_release_self');
        }

        return $this->unlock->handle($target, (int) $team->tenant_id, null, (int) $actingTeamleader->id);
    }
}
