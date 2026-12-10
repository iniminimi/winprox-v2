<?php

declare(strict_types=1);

namespace App\Actions\Sense;

use App\Enums\SenseMetric;
use App\Http\Requests\Sense\UpdateSenseCorrectionRequest;
use App\Models\SensePoint;
use App\Support\Audit\AuditRecorder;

/**
 * Correctie van een Sense-punt. De prikklok (D1S) krijgt ze in de ping: de
 * temperatuur krijgt temperature_offset (°C), de vochtigheid wordt omgerekend
 * en krijgt daarna humidity_offset (procentpunt).
 */
class UpdateSenseCorrectionAction
{
    public function __construct(private AuditRecorder $audit) {}

    public function handle(SensePoint $point, string $metric, mixed $value, int $tenantId, ?int $actorUserId = null): SensePoint
    {
        $validated = UpdateSenseCorrectionRequest::validatePayload(['metric' => $metric, 'value' => $value]);
        $column = $validated['metric'] === SenseMetric::Humidity ? 'humidity_offset' : 'temperature_offset';
        $value = $validated['value'];

        if (round((float) $point->{$column}, 1) === $value) {
            return $point;
        }

        $point->{$column} = $value;
        $point->save();

        $this->audit->record(
            userId: $actorUserId,
            tenantId: $tenantId,
            action: 'sense_point.correction_updated',
            modelType: SensePoint::class,
            modelId: (int) $point->id,
            payload: [$column => $value],
        );

        return $point->fresh() ?? $point;
    }
}
