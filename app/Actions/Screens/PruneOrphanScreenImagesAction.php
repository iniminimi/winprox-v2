<?php

declare(strict_types=1);

namespace App\Actions\Screens;

use App\Models\ClockDisplayImage;
use Illuminate\Support\Facades\Storage;

/**
 * Screensaverfoto's op schijf zonder record (bv. van een verwijderde unit of
 * organisatie). Zonder $delete alleen tonen; met $delete wissen.
 */
class PruneOrphanScreenImagesAction
{
    public const DIRECTORY = 'clock-display-album';

    /**
     * @return array{files: list<string>, bytes: int}
     */
    public function handle(bool $delete): array
    {
        $disk = Storage::disk('public');

        $known = array_flip(
            ClockDisplayImage::query()
                ->withoutGlobalScopes()
                ->pluck('path')
                ->map(fn ($path): string => (string) $path)
                ->all(),
        );

        $orphans = [];
        $bytes = 0;
        foreach ($disk->allFiles(self::DIRECTORY) as $file) {
            if (isset($known[$file])) {
                continue;
            }

            $orphans[] = $file;
            $bytes += (int) $disk->size($file);
        }

        if ($delete && $orphans !== []) {
            $disk->delete($orphans);
        }

        return ['files' => $orphans, 'bytes' => $bytes];
    }
}
