<?php

namespace App\Http\Requests\Time;

use App\Enums\ShiftTypeColor;
use App\Enums\ShiftTypeKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveShiftTypeRequest extends FormRequest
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
            'code' => ['required', 'string', 'max:8'],
            'label' => ['required', 'string', 'max:80'],
            'kind' => ['required', Rule::enum(ShiftTypeKind::class)],
            'start_time' => ['required_if:kind,'.ShiftTypeKind::Work->value, 'nullable', 'string', 'max:5'],
            'end_time' => ['required_if:kind,'.ShiftTypeKind::Work->value, 'nullable', 'string', 'max:5'],
            'break_minutes' => ['required_if:kind,'.ShiftTypeKind::Work->value, 'nullable', 'integer', 'min:0', 'max:720'],
            'glide_in_start' => ['nullable', 'string', 'max:5'],
            'glide_in_end' => ['nullable', 'string', 'max:5'],
            'glide_break_start' => ['nullable', 'string', 'max:5'],
            'glide_break_end' => ['nullable', 'string', 'max:5'],
            'glide_out_start' => ['nullable', 'string', 'max:5'],
            'glide_out_end' => ['nullable', 'string', 'max:5'],
            // Te presteren netto minuten bij glijdende uren; verplicht zodra er glijvensters zijn.
            'planned_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'color' => ['required', Rule::enum(ShiftTypeColor::class)],
            'is_active' => ['sometimes', 'boolean'],
            'is_replacement_pool' => ['sometimes', 'boolean'],
            'all_locations' => ['sometimes', 'boolean'],
            'location_ids' => ['sometimes', 'array', 'max:500'],
            'location_ids.*' => ['integer', 'min:1'],
            'default_payroll_code_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            // Ook de geplande diensten vanaf deze dag de nieuwe uren geven (verleden blijft vergrendeld).
            'apply_to_planned_from' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ];
    }

    /**
     * Te presteren uren zoals het venster ze vraagt (7:36, 7u36 of 7,6),
     * vóór de omzetting naar planned_minutes.
     *
     * @return list<string>
     */
    public static function plannedHoursRules(): array
    {
        return ['required', 'string', 'max:8', 'regex:/^\d{1,2}(?:[:u]\d{2}|[.,]\d{1,2})?u?$/'];
    }
}
