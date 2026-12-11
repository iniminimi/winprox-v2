<?php

namespace App\Http\Requests\Time;

use App\Enums\ShiftTypeKind;
use App\Models\PayrollCode;
use App\Support\Validation\TextDescriptionLimits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePayrollCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return self::rulesFor();
    }

    /**
     * @return array<string, mixed>
     */
    public static function rulesFor(): array
    {
        return [
            'code' => ['required', 'string', 'max:'.PayrollCode::CODE_MAX],
            'label' => ['required', 'string', 'max:'.PayrollCode::LABEL_MAX],
            'kind' => ['required', Rule::enum(ShiftTypeKind::class)],
            'description' => ['nullable', 'string', 'max:'.TextDescriptionLimits::MAX],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
        ];
    }
}
