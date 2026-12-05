<?php

declare(strict_types=1);

namespace App\Http\Requests\Ota;

use App\Enums\FirmwareRolloutMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApproveFirmwareReleaseRequest extends FormRequest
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
            'mode' => ['required', Rule::enum(FirmwareRolloutMode::class)->only(FirmwareRolloutMode::approvalModes())],
            'date' => ['nullable', 'required_if:mode,'.FirmwareRolloutMode::Scheduled->value, 'date_format:Y-m-d'],
            'time' => ['nullable', 'required_if:mode,'.FirmwareRolloutMode::Scheduled->value, 'date_format:H:i'],
        ];
    }
}
