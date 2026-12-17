<?php

declare(strict_types=1);

namespace App\Actions\Portal;

use App\Actions\Time\ClearWorkerClockPinAction;
use App\Models\InternalTeam;
use App\Models\Worker;
use InvalidArgumentException;

/**
 * Teamleader op de werkvloer: de pincode van een collega van het eigen team
 * wissen, zodat die bij de volgende aanmelding een nieuwe kiest.
 */
class TeamleaderReleaseWorkerClockPinAction
{
    public function __construct(private ClearWorkerClockPinAction $clearPin) {}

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

        return $this->clearPin->handle($target, (int) $team->tenant_id);
    }
}
