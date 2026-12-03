<?php

declare(strict_types=1);

namespace App\Http\Requests\Ops;

use Illuminate\Foundation\Http\FormRequest;

class AssignBoxCameraRequest extends FormRequest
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
            'camera_device_id' => ['required', 'integer', 'exists:hardware_devices,id'],
            'screen_device_id' => ['required', 'integer', 'exists:hardware_devices,id'],
        ];
    }
}
