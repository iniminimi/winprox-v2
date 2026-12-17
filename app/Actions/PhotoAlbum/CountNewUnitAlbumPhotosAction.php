<?php

declare(strict_types=1);

namespace App\Actions\PhotoAlbum;

use App\Models\Tenant;
use App\Models\UnitAlbumPhoto;
use App\Models\User;

/**
 * Aantal albumfoto's die de gebruiker nog niet zag: binnen de bewaartermijn,
 * in actieve units waar hij bij kan, en nieuwer dan zijn laatste bezoek aan het album.
 */
final class CountNewUnitAlbumPhotosAction
{
    public function handle(User $actor, int $tenantId): int
    {
        $tenant = Tenant::query()->find($tenantId);
        if ($tenant === null || ! $tenant->photoAlbumEnabled()) {
            return 0;
        }

        $retention = max(1, (int) config('data_retention.unit_album_photos_days', 7));

        return UnitAlbumPhoto::query()
            ->where('tenant_id', $tenantId)
            ->where('created_at', '>=', now()->subDays($retention))
            ->where('id', '>', (int) ($actor->photo_album_last_seen_id ?? 0))
            ->whereHas('unit', fn ($unit) => $unit
                ->where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->accessibleTo($actor))
            ->count();
    }
}
