<?php

declare(strict_types=1);

namespace App\Http\Requests\Ota;

use Illuminate\Foundation\Http\FormRequest;

class SetFirmwareBatchSizeRequest extends FormRequest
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
            'batch_size' => ['required', 'integer', 'min:1', 'max:50'],
        ];
    }
}
