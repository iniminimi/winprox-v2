<?php

declare(strict_types=1);

namespace App\Enums;

/** Prikklok-variant in esp_app_desc (project_name winprox-<variant>). */
enum FirmwareVariant: string
{
    case D1 = 'd1';
    case D1S = 'd1s';

    public function projectName(): string
    {
        return 'winprox-'.$this->value;
    }

    public function label(): string
    {
        return strtoupper($this->value);
    }
}
