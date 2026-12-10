<?php

namespace App\Http\Requests\Time;

use App\Enums\BalanceCheckpointReason;
use App\Support\Validation\TextDescriptionLimits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveBalanceCheckpointRequest extends FormRequest
{
    /** Grens in minuten (± 9999 uur). */
    public const MAX_MINUTES = 599940;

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
            'reason' => ['required', Rule::enum(BalanceCheckpointReason::class)],
            'balance_minutes' => ['required', 'integer', 'between:-'.self::MAX_MINUTES.','.self::MAX_MINUTES],
            'description' => ['nullable', 'string', 'max:'.TextDescriptionLimits::MAX],
        ];
    }
}
