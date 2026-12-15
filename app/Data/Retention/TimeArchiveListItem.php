<?php

namespace App\Data\Retention;

use App\Models\TenantTimeArchive;

/** Eén zipbestand op Abonnement, klaar om te tonen. */
final readonly class TimeArchiveListItem
{
    public function __construct(
        public TenantTimeArchive $archive,
        public string $label,
        public string $lastDay,
    ) {}
}
