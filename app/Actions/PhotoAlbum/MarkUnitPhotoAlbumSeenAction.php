<?php

declare(strict_types=1);

namespace App\Actions\PhotoAlbum;

use App\Models\UnitAlbumPhoto;
use App\Models\User;

/**
 * Onthoudt dat de gebruiker het fotoalbum bekeek: alle foto's tot nu tellen
 * niet meer als nieuw op het beginscherm.
 */
final class MarkUnitPhotoAlbumSeenAction
{
    public function handle(User $actor, int $tenantId): void
    {
        $latestId = (int) UnitAlbumPhoto::query()
            ->where('tenant_id', $tenantId)
            ->max('id');

        if ($latestId <= (int) ($actor->photo_album_last_seen_id ?? 0)) {
            return;
        }

        $actor->forceFill(['photo_album_last_seen_id' => $latestId])->saveQuietly();
    }
}
