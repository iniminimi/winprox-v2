<?php

declare(strict_types=1);

namespace App\Http\Requests\Ota;

use Illuminate\Foundation\Http\FormRequest;

class StoreFirmwareReleaseRequest extends FormRequest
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
            'firmware' => ['required', 'file', 'max:'.(int) ceil((int) config('ota.max_size') / 1024)],
            'manifest' => ['required', 'file', 'max:4'],
        ];
    }

    /**
     * Velden van handtekening.json (sign_release.py), na json_decode.
     *
     * @return array<string, mixed>
     */
    public static function manifestRules(): array
    {
        return [
            'variant' => ['required', 'string', 'in:d1,d1s'],
            'version' => ['required', 'string', 'regex:/^[A-Za-z0-9._]{1,24}$/'],
            'size' => ['required', 'integer', 'min:1', 'max:'.(int) config('ota.max_size')],
            'sha256' => ['required', 'string', 'regex:/^[0-9a-fA-F]{64}$/'],
            'sig' => ['required', 'string', 'max:200'],
            'bewijs' => ['required', 'string', 'min:10', 'max:500'],
            'bewijs_sig' => ['required', 'string', 'max:200'],
        ];
    }
}
