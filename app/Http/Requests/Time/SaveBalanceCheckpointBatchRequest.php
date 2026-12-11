<?php

namespace App\Http\Requests\Time;

use App\Enums\BalanceCheckpointReason;
use App\Support\Validation\TextDescriptionLimits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveBalanceCheckpointBatchRequest extends FormRequest
{
    public const MAX_ROWS = 500;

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
        $max = SaveBalanceCheckpointRequest::MAX_MINUTES;

        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', Rule::enum(BalanceCheckpointReason::class)],
            'description' => ['nullable', 'string', 'max:'.TextDescriptionLimits::MAX],
            'rows' => ['required', 'array', 'min:1', 'max:'.self::MAX_ROWS],
            'rows.*.worker_id' => ['required', 'integer'],
            'rows.*.balance_minutes' => ['required', 'integer', 'between:-'.$max.','.$max],
        ];
    }
}
