<?php

declare(strict_types=1);

namespace App\Http\Requests\Sense;

use App\Enums\SenseMetric;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Correctie van een Sense-punt: temperatuur in °C, vochtigheid in procentpunt.
 */
class UpdateSenseCorrectionRequest extends FormRequest
{
    /** @var array<string, array{min: float, max: float}> */
    public const RANGES = [
        'temperature' => ['min' => -5.0, 'max' => 5.0],
        'humidity' => ['min' => -10.0, 'max' => 10.0],
    ];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return self::ruleSet((string) $this->input('metric'));
    }

    /**
     * @return array<string, mixed>
     */
    public static function ruleSet(string $metric): array
    {
        $range = self::RANGES[$metric] ?? self::RANGES['temperature'];

        return [
            'metric' => ['required', 'string', Rule::in([SenseMetric::Temperature->value, SenseMetric::Humidity->value])],
            'value' => ['required', 'numeric', 'min:'.$range['min'], 'max:'.$range['max']],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{metric: SenseMetric, value: float}
     */
    public static function validatePayload(array $input): array
    {
        $metric = (string) ($input['metric'] ?? '');
        $range = self::RANGES[$metric] ?? self::RANGES['temperature'];
        $validated = validator($input, self::ruleSet($metric), [
            'value.*' => __('sense.offset.invalid_'.($metric === SenseMetric::Humidity->value ? 'humidity' : 'temperature'), [
                'min' => $range['min'],
                'max' => $range['max'],
            ]),
        ])->validate();

        return [
            'metric' => SenseMetric::from((string) $validated['metric']),
            'value' => round((float) $validated['value'], 1),
        ];
    }
}
