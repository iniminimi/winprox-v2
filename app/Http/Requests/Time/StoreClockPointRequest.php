<?php

namespace App\Http\Requests\Time;

use Illuminate\Foundation\Http\FormRequest;

class StoreClockPointRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:120'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
            'homescreen_shortcut' => ['nullable', 'boolean'],
            'album_photos_enabled' => ['nullable', 'boolean'],
        ];
    }
}
