<?php

declare(strict_types=1);

namespace App\Http\Requests\Ota;

use Illuminate\Foundation\Http\FormRequest;

class StartFirmwareRolloutRequest extends FormRequest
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
            'release_id' => ['required', 'integer', 'exists:firmware_releases,id'],
            'device_ids' => ['required', 'array', 'min:1', 'max:50'],
            'device_ids.*' => ['integer', 'distinct', 'exists:hardware_devices,id'],
        ];
    }
}
