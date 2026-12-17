<?php

declare(strict_types=1);

namespace App\Http\Requests\Sense;

use App\Enums\SenseMetric;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShowSenseReadingsOverviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return self::rulesFor();
    }

    /**
     * Zelfde periode als de lijst (hoogstens 31 dagen, via ListSenseReadingsRequest::bounds) plus de gekozen meetwaarde.
     *
     * @return array<string, mixed>
     */
    public static function rulesFor(): array
    {
        return ListSenseReadingsRequest::rulesFor() + [
            'metric' => ['nullable', Rule::in(self::metricValues())],
        ];
    }

    /** Een onbekende of lege meetwaarde valt terug op CO₂. */
    public static function metric(?string $value): SenseMetric
    {
        $metric = SenseMetric::tryFrom((string) $value);

        return $metric !== null && in_array($metric->value, self::metricValues(), true)
            ? $metric
            : SenseMetric::Co2;
    }

    /** @return list<string> */
    public static function metricValues(): array
    {
        return [
            SenseMetric::Temperature->value,
            SenseMetric::Humidity->value,
            SenseMetric::Co2->value,
            SenseMetric::Voc->value,
        ];
    }
}
