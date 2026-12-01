<?php

declare(strict_types=1);

namespace App\Actions\PhotoAlbum;

use App\Models\Unit;
use App\Models\UnitAlbumPhoto;
use App\Support\Audit\AuditRecorder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use ZipArchive;

/**
 * Bundelt geselecteerde albumfoto's van één unit in een tijdelijk zip-bestand
 * om te downloaden. Alleen foto's van die tenant en unit; ontbreekt er één
 * (in de databank of op de disk), dan komt er geen half zip-bestand maar
 * `photos_unavailable`. De aanroeper ruimt het tijdelijke bestand op.
 */
final class BuildUnitAlbumZipAction
{
    public function __construct(private AuditRecorder $audit) {}

    /**
     * @param  list<int>  $photoIds
     * @return array{path: string, name: string}
     */
    public function handle(int $tenantId, int $unitId, array $photoIds, int $actorUserId): array
    {
        $unit = Unit::query()->where('tenant_id', $tenantId)->find($unitId);
        if ($unit === null || ! $unit->allowsPhotoAlbum()) {
            throw new InvalidArgumentException('unit_unavailable');
        }

        $photoIds = array_values(array_unique(array_map('intval', $photoIds)));
        $photos = UnitAlbumPhoto::query()
            ->where('tenant_id', $tenantId)
            ->where('unit_id', $unit->id)
            ->whereIn('id', $photoIds)
            ->orderBy('taken_on')
            ->orderBy('id')
            ->get();

        $disk = Storage::disk(UnitAlbumPhoto::DISK);
        if ($photos->isEmpty()
            || $photos->count() !== count($photoIds)
            || $photos->contains(fn (UnitAlbumPhoto $photo) => ! $disk->exists((string) $photo->path))) {
            throw new InvalidArgumentException('photos_unavailable');
        }

        $unitSlug = Str::slug($unit->localizedName()) ?: 'unit-'.$unit->id;
        $path = tempnam(sys_get_temp_dir(), 'wp-album-');
        if ($path === false) {
            throw new RuntimeException('zip_tmp_failed');
        }

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($path);
            throw new RuntimeException('zip_open_failed');
        }

        $sequence = [];
        foreach ($photos as $photo) {
            $day = $photo->taken_on?->toDateString() ?? 'foto';
            $sequence[$day] = ($sequence[$day] ?? 0) + 1;
            $extension = strtolower(pathinfo((string) $photo->path, PATHINFO_EXTENSION)) ?: 'jpg';
            $zip->addFromString(
                sprintf('%s-%s-%02d.%s', $unitSlug, $day, $sequence[$day], preg_replace('/[^a-z0-9]/', '', $extension) ?: 'jpg'),
                (string) $disk->get((string) $photo->path),
            );
        }
        $zip->close();

        $days = $photos->map(fn (UnitAlbumPhoto $photo) => $photo->taken_on?->toDateString())->filter()->unique()->sort()->values();
        $dayPart = match ($days->count()) {
            0 => now()->toDateString(),
            1 => $days->first(),
            default => $days->first().'-'.$days->last(),
        };

        $this->audit->record(
            userId: $actorUserId,
            tenantId: $tenantId,
            action: 'unit_album.photos_downloaded',
            modelType: Unit::class,
            modelId: (int) $unit->id,
            payload: [
                'unit_id' => (int) $unit->id,
                'photo_count' => $photos->count(),
                'photo_ids' => $photos->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            ],
        );

        return [
            'path' => $path,
            'name' => 'fotoalbum-'.$unitSlug.'-'.$dayPart.'.zip',
        ];
    }
}
