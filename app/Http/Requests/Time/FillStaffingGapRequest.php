<?php

namespace App\Http\Requests\Time;

use Illuminate\Foundation\Http\FormRequest;

class FillStaffingGapRequest extends FormRequest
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
            'date' => ['required', 'date_format:Y-m-d'],
            'location_id' => ['required', 'integer'],
            'shift_type_id' => ['required', 'integer'],
            'worker_id' => ['sometimes', 'integer'],
            'worker_ids' => ['required', 'array'],
            'worker_ids.*' => ['integer'],
        ];
    }
}
