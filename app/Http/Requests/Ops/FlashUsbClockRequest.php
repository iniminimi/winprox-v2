<?php

declare(strict_types=1);

namespace App\Http\Requests\Ops;

use Illuminate\Foundation\Http\FormRequest;

class FlashUsbClockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->routeIs('platform.usb-flash.run')
            ? self::runRules()
            : self::boardRules();
    }

    /** @return array<string, mixed> */
    public static function boardRules(): array
    {
        return [
            'board' => ['required', 'string', 'in:d1,d1s,cam'],
        ];
    }

    /** @return array<string, mixed> */
    public static function runRules(): array
    {
        return [
            'board' => ['required', 'string', 'in:d1,d1s,cam'],
            'mac' => ['required', 'string', 'regex:/^[0-9A-Fa-f]{12}$/'],
        ];
    }
}
