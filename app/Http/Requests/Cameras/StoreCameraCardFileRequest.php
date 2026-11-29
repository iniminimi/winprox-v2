<?php

declare(strict_types=1);

namespace App\Http\Requests\Cameras;

use Illuminate\Foundation\Http\FormRequest;

class StoreCameraCardFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => $this->header('X-WinProx-File'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'regex:/^(?:p\d{4}|s0001|l0001|b000[1-3])\.jpg$/'],
        ];
    }
}
