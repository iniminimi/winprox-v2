<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Enums\FirmwareReleaseStatus;
use App\Enums\FirmwareRolloutStatus;
use App\Models\FirmwareRelease;
use App\Models\FirmwareRollout;
use Illuminate\Support\Collection;

/**
 * Melding voor de superuser na het inloggen: versies die op goedkeuring wachten en
 * uitrollen die WinProx de laatste 3 dagen vanzelf stopte.
 */
final class ListFirmwareAttentionAction
{
    /**
     * @return array{pending: Collection<int, FirmwareRelease>, stopped: Collection<int, FirmwareRollout>}
     */
    public function handle(): array
    {
        return [
            'pending' => FirmwareRelease::query()
                ->where('status', FirmwareReleaseStatus::Pending->value)
                ->latest('id')
                ->limit(5)
                ->get(['id', 'variant', 'version', 'created_at']),
            'stopped' => FirmwareRollout::query()
                ->where('status', FirmwareRolloutStatus::Stopped->value)
                ->whereNull('stopped_by')
                ->where('stopped_at', '>=', now()->subDays(3))
                ->with('release:id,variant,version')
                ->latest('stopped_at')
                ->limit(3)
                ->get(),
        ];
    }
}
