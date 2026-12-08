<?php

declare(strict_types=1);

namespace App\Http\Requests\Sense;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSenseTemperatureOffsetRequest extends FormRequest
{
    public const MIN = -5.0;

    public const MAX = 5.0;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return self::ruleSet();
    }

    /**
     * @return array<string, mixed>
     */
    public static function ruleSet(): array
    {
        return [
            'offset' => ['required', 'numeric', 'min:'.self::MIN, 'max:'.self::MAX],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{offset: float}
     */
    public static function validatePayload(array $input): array
    {
        $validated = validator($input, self::ruleSet(), [
            'offset.*' => __('sense.offset.invalid', ['min' => self::MIN, 'max' => self::MAX]),
        ])->validate();

        return ['offset' => round((float) $validated['offset'], 1)];
    }
}
