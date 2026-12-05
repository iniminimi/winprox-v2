<?php

declare(strict_types=1);

namespace App\Http\Requests\Ota;

use App\Enums\HardwareDeviceType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** "Nu bijwerken": één bestaande prikklok. Of het mag, beslist UpdateDeviceFirmwareNowAction. */
class UpdateDeviceFirmwareNowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return self::ruleSet();
    }

    /** @return array<string, mixed> */
    public static function ruleSet(): array
    {
        return [
            'device_id' => ['required', 'integer', Rule::exists('hardware_devices', 'id')->where('type', HardwareDeviceType::ClockDisplay->value)],
        ];
    }
}
