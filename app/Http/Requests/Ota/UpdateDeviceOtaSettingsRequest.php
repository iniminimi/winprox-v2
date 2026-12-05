<?php

declare(strict_types=1);

namespace App\Http\Requests\Ota;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDeviceOtaSettingsRequest extends FormRequest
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
            'is_test_device' => ['boolean'],
            'window_from' => ['nullable', 'required_with:window_until', 'date_format:H:i'],
            'window_until' => ['nullable', 'required_with:window_from', 'date_format:H:i', 'different:window_from'],
        ];
    }
}
