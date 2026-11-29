<?php

declare(strict_types=1);

namespace App\Actions\Retention;

use App\Models\Camera;
use App\Models\CameraPhoto;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;

final class PruneCameraPhotosAction
{
    /**
     * @return array{scanned: int, removed: int}
     */
    public function handle(bool $dryRun = false, ?CarbonInterface $now = null): array
    {
        $days = max(1, (int) config('camera.retention_days', 30));
        $cutoff = ($now ?? now())->copy()->subDays($days);
        // Foto's van de camera in de doos blijven korter: alleen om even te bekijken.
        $boxHours = max(1, (int) config('camera.box_retention_hours', 24));
        $boxCutoff = ($now ?? now())->copy()->subHours($boxHours);
        $disk = Storage::disk(CameraPhoto::DISK);
        $stats = ['scanned' => 0, 'removed' => 0];

        CameraPhoto::query()
            ->withoutGlobalScopes()
            ->where(fn ($query) => $query
                ->where('created_at', '<', $cutoff)
                ->orWhere(fn ($box) => $box
                    ->where('created_at', '<', $boxCutoff)
                    ->whereIn('camera_id', Camera::query()->withoutGlobalScopes()->whereNotNull('key_fingerprint')->select('id'))))
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($dryRun, $disk, &$stats): void {
                foreach ($rows as $row) {
                    $stats['scanned']++;
                    $stats['removed']++;
                    if (! $dryRun) {
                        $disk->delete((string) $row->path);
                        $row->delete();
                    }
                }
            });

        return $stats;
    }
}
