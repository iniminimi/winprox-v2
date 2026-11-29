<?php

declare(strict_types=1);

namespace App\Actions\Cameras;

use App\Models\Camera;
use App\Models\ClockPoint;

/**
 * Het scherm mag zijn wifi (en daarna een ticket) aan een camera geven zolang
 * dit clock point geen camera met een eigen sleutel heeft. Een stille camera
 * heropent dat niet meer vanzelf: ontkoppel of reset haar in WinProx.
 */
final class BoxCameraShareAction
{
    public function handle(ClockPoint $point): bool
    {
        if ($point->display_paired_at === null) {
            return false;
        }

        $camera = Camera::query()
            ->withoutGlobalScopes()
            ->where('clock_point_id', $point->id)
            ->first();

        return $camera === null || ! $camera->isLinked() || $camera->key_fingerprint === null;
    }
}
