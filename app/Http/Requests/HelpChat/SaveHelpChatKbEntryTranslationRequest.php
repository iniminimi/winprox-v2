<?php

declare(strict_types=1);

namespace App\Http\Requests\HelpChat;

use Illuminate\Foundation\Http\FormRequest;

class SaveHelpChatKbEntryTranslationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return self::rulesFor();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rulesFor(string $prefix = ''): array
    {
        return [
            $prefix.'patterns' => ['required', 'string', 'max:2000'],
            $prefix.'answer' => ['required', 'string', 'max:5000'],
        ];
    }
}
