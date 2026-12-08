<?php

declare(strict_types=1);

namespace App\Actions\Sense;

use App\Http\Requests\Sense\UpdateSenseTemperatureOffsetRequest;
use App\Models\SensePoint;
use App\Support\Audit\AuditRecorder;

/**
 * Temperatuurcorrectie van een Sense-punt. De prikklok (D1S) krijgt ze in de ping,
 * telt ze op bij de gemeten temperatuur en rekent de vochtigheid mee om.
 */
class UpdateSenseTemperatureOffsetAction
{
    public function __construct(private AuditRecorder $audit) {}

    public function handle(SensePoint $point, mixed $offset, int $tenantId, ?int $actorUserId = null): SensePoint
    {
        $offset = UpdateSenseTemperatureOffsetRequest::validatePayload(['offset' => $offset])['offset'];

        if (round((float) $point->temperature_offset, 1) === $offset) {
            return $point;
        }

        $point->temperature_offset = $offset;
        $point->save();

        $this->audit->record(
            userId: $actorUserId,
            tenantId: $tenantId,
            action: 'sense_point.temperature_offset_updated',
            modelType: SensePoint::class,
            modelId: (int) $point->id,
            payload: ['temperature_offset' => $offset],
        );

        return $point->fresh() ?? $point;
    }
}
