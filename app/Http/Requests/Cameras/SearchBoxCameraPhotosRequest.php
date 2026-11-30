<?php

declare(strict_types=1);

namespace App\Http\Requests\Cameras;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Dag en tijdvenster waarin een beheerder de foto's van de camera zoekt.
 * Leeg = alle bewaarde foto's.
 */
class SearchBoxCameraPhotosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public static function fieldRules(): array
    {
        return [
            'photoDate' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'photoFrom' => ['nullable', 'required_with:photoDate', 'date_format:H:i'],
            'photoUntil' => ['nullable', 'required_with:photoDate', 'date_format:H:i', 'after:photoFrom'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return self::fieldRules();
    }
}
