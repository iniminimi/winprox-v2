<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTenantMessagesSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function ruleSet(): array
    {
        return [
            'messages_enabled' => ['required', 'boolean'],
            'messages_contact_scope' => ['required', 'string', 'in:location,tenant'],
        ];
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return self::ruleSet();
    }
}
