<?php

declare(strict_types=1);

namespace App\Http\Requests\Cameras;

use Illuminate\Foundation\Http\FormRequest;

class EnrollBoxCameraRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public static function fieldRules(): array
    {
        return [
            'ticket' => ['required', 'string', 'max:64'],
            'public_key' => ['required', 'string', 'max:120'],
            'signature' => ['required', 'string', 'max:200'],
            'mac' => ['nullable', 'string', 'max:17'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return self::fieldRules();
    }
}
