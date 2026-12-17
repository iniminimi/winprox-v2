<?php

namespace App\Http\Requests\Time;

use App\Enums\WorkerLockoutRelease;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTenantTimeClockSecurityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return self::ruleSet();
    }

    /**
     * @return array<string, mixed>
     */
    public static function ruleSet(): array
    {
        return [
            'time_require_worker_pin' => ['required', 'boolean'],
            'time_worker_passkeys' => ['required', 'boolean'],
            'time_gps_on_clock' => ['required', 'boolean'],
            'time_gps_visits' => ['required', 'boolean'],
            'time_gps_visit_radius_meters' => ['nullable', 'integer', 'min:10', 'max:2000'],
            'time_evacuation_list' => ['required', 'boolean'],
            'time_backoffice_clock' => ['required', 'boolean'],
            'time_team_roster' => ['required', 'boolean'],
            'time_roster_enabled' => ['required', 'boolean'],
            'time_allow_external_workers' => ['required', 'boolean'],
            'time_clock_reminders' => ['sometimes', 'boolean'],
            'time_clock_reminder_minutes' => ['sometimes', 'integer', 'min:1', 'max:60'],
            'worker_lockout_release_minutes' => ['sometimes', 'integer', Rule::enum(WorkerLockoutRelease::class)],
        ];
    }
}
