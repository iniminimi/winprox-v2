<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Firmware-variant in esp_app_desc (project_name winprox-<variant>): de prikklokken
 * (D1, D1S) en de camera in de doos. Elk toestel bij een klant krijgt updates op afstand
 * (WINPROX_RULES.md §17).
 */
enum FirmwareVariant: string
{
    case D1 = 'd1';
    case D1S = 'd1s';
    case Camera = 'camera';

    public function projectName(): string
    {
        return 'winprox-'.$this->value;
    }

    public function label(): string
    {
        return $this === self::Camera ? 'Camera' : strtoupper($this->value);
    }

    /** Soort toestel in de inventaris dat deze firmware draait. */
    public function deviceType(): HardwareDeviceType
    {
        return $this === self::Camera ? HardwareDeviceType::Camera : HardwareDeviceType::ClockDisplay;
    }

    /** Grootste beeld: één app-plaats van de OTA-partitietabel van dit toestel. */
    public function maxSize(): int
    {
        return $this === self::Camera ? (int) config('ota.max_size_camera') : (int) config('ota.max_size');
    }
}
