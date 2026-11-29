<?php

declare(strict_types=1);

namespace App\Http\Requests\Cameras;

use Illuminate\Foundation\Http\FormRequest;

class StoreBoxCameraPhotoRequest extends FormRequest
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
        $max = max(1, (int) config('camera.max_upload_kb', 8192));

        return [
            'photo' => ['required', 'file', 'max:'.$max],
            'name' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9_.-]+$/'],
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
