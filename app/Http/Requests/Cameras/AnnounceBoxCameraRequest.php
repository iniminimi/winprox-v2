<?php

declare(strict_types=1);

namespace App\Http\Requests\Cameras;

use Illuminate\Foundation\Http\FormRequest;

class AnnounceBoxCameraRequest extends FormRequest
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
            'screen' => ['required', 'string', 'max:17'],
            'camera' => ['required', 'string', 'max:17'],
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
