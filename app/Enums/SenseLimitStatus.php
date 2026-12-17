<?php

declare(strict_types=1);

namespace App\Enums;

/** Hoe een meetwaarde zich verhoudt tot de grenzen van het lokaal. */
enum SenseLimitStatus: string
{
    case Within = 'within';
    case Warning = 'warning';
    case Outside = 'outside';

    public function labelKey(): string
    {
        return 'sense.overview.status.'.$this->value;
    }

    public function pillVariant(): string
    {
        return match ($this) {
            self::Within => 'wp-pill--done',
            self::Warning => 'wp-pill--progress',
            self::Outside => 'wp-pill--danger',
        };
    }
}
