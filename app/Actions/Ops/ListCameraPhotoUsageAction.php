<?php

declare(strict_types=1);

namespace App\Actions\Ops;

use App\Models\CameraPhoto;
use App\Models\Tenant;

/**
 * Platform (superuser): hoeveel camerafoto's elke organisatie op de server heeft
 * en hoeveel ruimte ze innemen. Bewust over alle tenants heen (geen tenant-scope).
 */
final class ListCameraPhotoUsageAction
{
    /**
     * @return list<array{tenant: string, photos: int, bytes: int}>
     */
    public function handle(): array
    {
        $rows = CameraPhoto::withoutGlobalScope('tenant')
            ->selectRaw('tenant_id, count(*) as photos, coalesce(sum(bytes), 0) as bytes')
            ->groupBy('tenant_id')
            ->orderByDesc('bytes')
            ->get();

        $names = Tenant::query()->whereIn('id', $rows->pluck('tenant_id'))->pluck('name', 'id');

        return $rows->map(fn ($row): array => [
            'tenant' => (string) ($names[$row->tenant_id] ?? '#'.$row->tenant_id),
            'photos' => (int) $row->photos,
            'bytes' => (int) $row->bytes,
        ])->values()->all();
    }
}
