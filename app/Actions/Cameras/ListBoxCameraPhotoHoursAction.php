<?php

declare(strict_types=1);

namespace App\Actions\Cameras;

use App\Models\Camera;
use App\Models\CameraPhoto;
use Illuminate\Support\Carbon;

/**
 * Dagen en uren (lokale tijd) waarin de camera foto's heeft, voor de
 * keuzelijsten. Alleen de tijdstippen worden gelezen, geen foto's.
 */
final class ListBoxCameraPhotoHoursAction
{
    /**
     * @return array<string, list<int>> dag (Y-m-d, nieuwste eerst) => uren (oplopend)
     */
    public function handle(Camera $camera): array
    {
        $tz = (string) config('app.timezone');
        $hours = [];
        foreach (CameraPhoto::query()->where('camera_id', $camera->id)->orderByDesc('created_at')->pluck('created_at') as $at) {
            $local = Carbon::parse($at)->timezone($tz);
            $hours[$local->format('Y-m-d')][(int) $local->format('G')] = true;
        }

        $days = [];
        foreach ($hours as $day => $set) {
            $list = array_keys($set);
            sort($list);
            $days[$day] = $list;
        }

        return $days;
    }
}
