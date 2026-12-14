<?php

declare(strict_types=1);

namespace App\Http\Requests\Ota;

use App\Enums\FirmwareVariant;
use App\Support\Validation\TextDescriptionLimits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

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
     * handtekening.json lezen en controleren (formulier én API). BOM of Windows-regeleinden
     * mogen een geldig manifest niet doen falen. Ongeldig: null, met een waarschuwing in het
     * log zonder inhoud (§16): alleen vorm en welke velden faalden.
     *
     * @return array<string, mixed>|null
     */
    public static function decodeManifest(string $raw): ?array
    {
        $manifest = json_decode(trim(preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? ''), true);
        $check = Validator::make(is_array($manifest) ? $manifest : [], self::manifestRules());
        if ($check->fails()) {
            Log::warning('ota.manifest_invalid', [
                'bytes' => strlen($raw),
                'bom' => str_starts_with($raw, "\xEF\xBB\xBF"),
                'json_error' => json_last_error_msg(),
                'failed_fields' => $check->errors()->keys(),
            ]);

            return null;
        }

        return $check->validated();
    }

    /**
     * Velden van handtekening.json (sign_release.py), na json_decode.
     *
     * @return array<string, mixed>
     */
    public static function manifestRules(): array
    {
        return [
            'variant' => ['required', 'string', Rule::in(array_map(fn (FirmwareVariant $v): string => $v->value, FirmwareVariant::cases()))],
            'version' => ['required', 'string', 'regex:/^[A-Za-z0-9._]{1,24}$/'],
            'size' => ['required', 'integer', 'min:1', 'max:'.(int) config('ota.max_size')],
            'sha256' => ['required', 'string', 'regex:/^[0-9a-fA-F]{64}$/'],
            'sig' => ['required', 'string', 'max:200'],
            'bewijs' => ['required', 'string', 'min:10', 'max:500'],
            'bewijs_sig' => ['required', 'string', 'max:200'],
            // Oude pakketten hebben geen veranderingstekst: de Action geeft dan een duidelijke melding.
            'veranderingen' => ['nullable', 'string', 'max:'.TextDescriptionLimits::MAX],
            'veranderingen_sig' => ['nullable', 'string', 'max:200'],
        ];
    }
}
