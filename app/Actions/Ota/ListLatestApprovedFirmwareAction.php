<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Enums\FirmwareReleaseStatus;
use App\Enums\FirmwareVariant;
use App\Models\FirmwareRelease;

/** De nieuwste goedgekeurde versie per variant (één query per variant). */
final class ListLatestApprovedFirmwareAction
{
    /** @return array<string, FirmwareRelease> variant => versie */
    public function handle(): array
    {
        $latest = [];
        foreach (FirmwareVariant::cases() as $variant) {
            $release = FirmwareRelease::query()
                ->where('status', FirmwareReleaseStatus::Approved->value)
                ->where('variant', $variant->value)
                ->latest('id')
                ->first();
            if ($release !== null) {
                $latest[$variant->value] = $release;
            }
        }

        return $latest;
    }
}
