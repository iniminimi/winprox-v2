<?php

declare(strict_types=1);

namespace App\Actions\Cameras;

use App\Models\Camera;
use App\Models\ClockPoint;

/**
 * Het scherm mag zijn wifi opnieuw aanbieden als de camera van dat scherm
 * een paar minuten niets van zich laat horen, of als er nog geen camera is.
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

        if ($camera === null || ! $camera->isLinked()) {
            return true;
        }

        return $camera->last_seen_at === null || $camera->last_seen_at->lt(now()->subMinutes(2));
    }
}
