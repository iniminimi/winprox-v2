<?php

namespace App\Http\Requests\Time;

use Illuminate\Foundation\Http\FormRequest;

/** Overzicht per dag van één maand van het overurensaldo. */
class ShowOvertimeDaysRequest extends FormRequest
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
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ];
    }
}
