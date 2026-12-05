<?php

declare(strict_types=1);

namespace App\Http\Requests\Ota;

use App\Support\Validation\TextDescriptionLimits;
use Illuminate\Foundation\Http\FormRequest;

class RejectFirmwareReleaseRequest extends FormRequest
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
            'reason' => ['required', 'string', 'min:3', 'max:'.TextDescriptionLimits::MAX],
        ];
    }
}
