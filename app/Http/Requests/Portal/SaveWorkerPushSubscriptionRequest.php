<?php

namespace App\Http\Requests\Portal;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveWorkerPushSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Chrome stuurt base64url, sommige Android-browsers gewone base64 mét opvulling.
        $this->merge([
            'public_key' => $this->browserPushKey($this->input('public_key')),
            'auth_token' => $this->browserPushKey($this->input('auth_token')),
        ]);
    }

    private function browserPushKey(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        return rtrim(strtr(trim($value), '+/', '-_'), '=');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'endpoint' => ['required', 'string', 'max:1024', 'starts_with:https://'],
            'public_key' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+$/'],
            'auth_token' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+$/'],
            'locale' => ['required', 'string', Rule::in(config('locales.portal'))],
        ];
    }
}
