<?php

declare(strict_types=1);

namespace App\Enums;

/** Een opgeladen prikklokversie wacht op de superuser: goedkeuren of afwijzen. */
enum FirmwareReleaseStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    /** Eén pil-variant per status (wp-pill--*). */
    public function pillClass(): string
    {
        return match ($this) {
            self::Pending => 'wp-pill--new',
            self::Approved => 'wp-pill--done',
            self::Rejected => 'wp-pill--closed',
        };
    }
}
