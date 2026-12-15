<?php

namespace App\Http\Requests\Messages;

use App\Support\Validation\TextDescriptionLimits;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Berichten versturen (gsm-portaal en beheer): alleen de tekst, de ontvanger
 * is het open gesprek. Bewust geen API: een API-sleutel hangt aan de oudste
 * beheerder van de organisatie, en dan zou een andere beheerder via de API
 * diens privéberichten kunnen lezen.
 */
class SendDirectMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function descriptionRules(): array
    {
        return [
            'description' => ['required', 'string', 'max:'.TextDescriptionLimits::MAX],
        ];
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return self::descriptionRules();
    }
}
