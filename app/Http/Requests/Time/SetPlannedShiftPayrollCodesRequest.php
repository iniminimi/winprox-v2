<?php

namespace App\Http\Requests\Time;

use Illuminate\Foundation\Http\FormRequest;

class SetPlannedShiftPayrollCodesRequest extends FormRequest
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
            'assignments' => ['required', 'array', 'min:1', 'max:500'],
            'assignments.*.planned_shift_id' => ['required', 'integer', 'min:1'],
            'assignments.*.payroll_code_id' => ['present', 'nullable', 'integer', 'min:1'],
        ];
    }
}
