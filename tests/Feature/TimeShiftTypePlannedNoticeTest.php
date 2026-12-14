<?php

declare(strict_types=1);

use App\Actions\Time\CountPlannedShiftsForShiftTypeAction;
use App\Enums\PlannedShiftStatus;
use App\Enums\ShiftTypeKind;
use App\Livewire\Time\ShiftTypesIndex;
use App\Models\InternalTeam;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Support\Tenancy;
use Carbon\Carbon;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

/**
 * @return array{0: Tenant, 1: User, 2: ShiftType, 3: InternalTeam}
 */
function plannedNoticeSetup(): array
{
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => User::ROLE_ADMIN]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $type = ShiftType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'V1',
        'label' => 'Vroegen 1',
        'kind' => ShiftTypeKind::Work,
        'start_time' => '07:30',
        'end_time' => '15:30',
        'break_minutes' => 30,
        'is_active' => true,
    ]);

    return [$tenant, $admin, $type, $team];
}

function plannedNoticeShift(Tenant $tenant, InternalTeam $team, ShiftType $type, string $date, ?Worker $worker = null): Worker
{
    $worker ??= Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'is_active' => true,
    ]);
    PlannedShift::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => $date,
        'status' => PlannedShiftStatus::Published,
        'kind' => ShiftTypeKind::Work,
        'shift_type_id' => $type->id,
        'start_time' => '07:30',
        'end_time' => '15:30',
        'break_minutes' => 30,
    ]);

    return $worker;
}

function plannedNoticeText(int $days, int $workers, string $range): string
{
    return __('time.schedule.types.planned_hours_notice', [
        'code' => 'V1',
        'days' => trans_choice('time.schedule.types.planned_days', $days, ['count' => $days]),
        'range' => $range,
        'workers' => trans_choice('time.schedule.types.planned_workers', $workers, ['count' => $workers]),
        'hours' => '07:30–15:30',
    ]);
}

it('telt dagen, uitvoerders en eerste/laatste datum vanaf vandaag', function () {
    [$tenant, , $type, $team] = plannedNoticeSetup();
    $d1 = now()->addDays(2)->toDateString();
    $d2 = now()->addDays(5)->toDateString();
    $a = plannedNoticeShift($tenant, $team, $type, $d1);
    plannedNoticeShift($tenant, $team, $type, $d2, $a);
    plannedNoticeShift($tenant, $team, $type, $d1);
    plannedNoticeShift($tenant, $team, $type, now()->subDays(3)->toDateString(), $a);

    $count = app(CountPlannedShiftsForShiftTypeAction::class)->handle($tenant->id, $type->id);

    expect($count)->toBe([
        'shifts' => 3,
        'days' => 2,
        'workers' => 2,
        'first' => $d1,
        'last' => $d2,
    ]);
});

it('waarschuwt bij gewijzigde uren als het type al in het uurrooster staat, ook na opslaan', function () {
    [$tenant, $admin, $type, $team] = plannedNoticeSetup();
    $d1 = now()->addDays(1);
    $d2 = now()->addDays(4);
    $a = plannedNoticeShift($tenant, $team, $type, $d1->toDateString());
    plannedNoticeShift($tenant, $team, $type, $d2->toDateString(), $a);
    plannedNoticeShift($tenant, $team, $type, $d2->toDateString());

    $notice = plannedNoticeText(2, 2, $d1->format('d/m').'–'.$d2->format('d/m'));

    $component = Livewire::actingAs($admin)
        ->test(ShiftTypesIndex::class)
        ->call('openEdit', $type->id)
        ->assertDontSeeHtml('data-wp-type-planned-notice')
        ->set('typeStart', '06:30')
        ->assertSee($notice)
        ->call('save')
        ->assertSet('showOrgConfirm', true)
        ->call('confirmSave')
        ->assertSet('showModal', false)
        // Na opslaan: dezelfde telling als melding boven de lijst.
        ->assertSee($notice);
    // Enkel melden: de diensten houden hun uren.
    expect(PlannedShift::query()->pluck('start_time')->map(fn ($t) => ShiftType::formatTime($t))->unique()->all())
        ->toBe(['07:30']);
    expect(ShiftType::formatTime($type->fresh()->start_time))->toBe('06:30');
});

it('waarschuwt ook bij een andere pauze', function () {
    [$tenant, $admin, $type, $team] = plannedNoticeSetup();
    $date = now()->addDays(3);
    plannedNoticeShift($tenant, $team, $type, $date->toDateString());

    Livewire::actingAs($admin)
        ->test(ShiftTypesIndex::class)
        ->call('openEdit', $type->id)
        ->set('typeBreak', 45)
        ->assertSee(plannedNoticeText(1, 1, $date->format('d/m')));
});

it('waarschuwt niet bij dezelfde uren', function () {
    [$tenant, $admin, $type, $team] = plannedNoticeSetup();
    plannedNoticeShift($tenant, $team, $type, now()->addDays(3)->toDateString());

    Livewire::actingAs($admin)
        ->test(ShiftTypesIndex::class)
        ->call('openEdit', $type->id)
        ->set('typeLabel', 'Vroeg')
        ->set('typeStart', '7:30')
        ->assertDontSeeHtml('data-wp-type-planned-notice')
        ->call('save')
        ->call('confirmSave')
        ->assertSet('showModal', false)
        ->assertDontSeeHtml('data-wp-type-planned-notice');
});

it('waarschuwt niet als het type alleen in het verleden gepland staat', function () {
    [$tenant, $admin, $type, $team] = plannedNoticeSetup();
    plannedNoticeShift($tenant, $team, $type, Carbon::yesterday()->toDateString());

    Livewire::actingAs($admin)
        ->test(ShiftTypesIndex::class)
        ->call('openEdit', $type->id)
        ->set('typeStart', '06:30')
        ->assertDontSeeHtml('data-wp-type-planned-notice');
});

it('waarschuwt niet bij een nieuw type', function () {
    [$tenant, $admin, $type, $team] = plannedNoticeSetup();
    plannedNoticeShift($tenant, $team, $type, now()->addDays(3)->toDateString());

    Livewire::actingAs($admin)
        ->test(ShiftTypesIndex::class)
        ->call('openCreate')
        ->set('typeCode', 'V2')
        ->set('typeLabel', 'Vroegen 2')
        ->set('typeStart', '06:30')
        ->assertDontSeeHtml('data-wp-type-planned-notice');
});
