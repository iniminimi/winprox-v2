<?php

declare(strict_types=1);

namespace App\Http\Requests\Cameras;

use Illuminate\Foundation\Http\FormRequest;

class StoreCameraCardListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'files' => ['present', 'array', 'max:50'],
            'files.*.name' => ['required', 'string', 'regex:/^p\d{4}\.jpg$/'],
            'files.*.bytes' => ['required', 'integer', 'min:1', 'max:1500000'],
        ];
    }
}
