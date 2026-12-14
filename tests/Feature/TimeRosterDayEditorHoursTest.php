<?php

declare(strict_types=1);

use App\Enums\PlannedShiftStatus;
use App\Enums\ShiftTypeKind;
use App\Livewire\Time\RosterIndex;
use App\Models\InternalTeam;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Support\Tenancy;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

/**
 * @return array{0: User, 1: Worker, 2: ShiftType, 3: string}
 */
function dayEditorHoursSetup(string $shiftStart): array
{
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => User::ROLE_ADMIN]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'is_active' => true,
    ]);
    // Het type kreeg intussen nieuwe uren: 06:30–15:30.
    $type = ShiftType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'V1',
        'start_time' => '06:30',
        'end_time' => '15:30',
        'is_active' => true,
    ]);
    $date = now()->addWeek()->startOfWeek()->addDays(3)->toDateString();
    PlannedShift::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => $date,
        'status' => PlannedShiftStatus::Published,
        'kind' => ShiftTypeKind::Work,
        'shift_type_id' => $type->id,
        'start_time' => $shiftStart,
        'end_time' => '15:30',
        'break_minutes' => 0,
    ]);

    return [$admin, $worker, $type, $date];
}

it('meldt in Dag bewerken dat een dienst nog op de oude uren van het shifttype staat', function () {
    [$admin, $worker, $type, $date] = dayEditorHoursSetup('07:30');

    $notice = __('time.schedule.day_editor.type_hours_changed', [
        'block' => '07:30–15:30',
        'code' => 'V1',
        'type' => '06:30–15:30',
    ]);

    $component = Livewire::actingAs($admin)
        ->test(RosterIndex::class)
        ->call('openDayEditor', $worker->id, $date)
        ->assertSee($notice)
        ->assertSeeHtml('data-wp-roster-hours-notice');

    // Opslaan neemt de uren van het type over; daarna is de melding weg.
    $component->call('saveDayEditor')->assertSet('showDayEditor', false);
    $shift = PlannedShift::query()->where('worker_id', $worker->id)->firstOrFail();
    expect(ShiftType::formatTime($shift->start_time))->toBe('06:30');

    $component->call('openDayEditor', $worker->id, $date)
        ->assertDontSeeHtml('data-wp-roster-hours-notice');
});

it('toont geen melding als de dienst de uren van het shifttype heeft', function () {
    [$admin, $worker, , $date] = dayEditorHoursSetup('06:30');

    Livewire::actingAs($admin)
        ->test(RosterIndex::class)
        ->call('openDayEditor', $worker->id, $date)
        ->assertSet('showDayEditor', true)
        ->assertDontSeeHtml('data-wp-roster-hours-notice');
});

it('zet het label van Dag bewerken in de HTML van het rechtsklikmenu', function () {
    [$admin] = dayEditorHoursSetup('06:30');

    // Morph mag het label niet kunnen wissen: het staat in de server-HTML.
    Livewire::actingAs($admin)
        ->test(RosterIndex::class)
        ->assertSeeHtml('data-label-edit="'.e(__('time.schedule.edit_day')).'"')
        ->assertSeeHtml('data-wp-roster-menu hidden wire:ignore');
});
