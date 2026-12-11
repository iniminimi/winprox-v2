<?php

declare(strict_types=1);

use App\Actions\Time\SavePayrollCodeAction;
use App\Actions\Time\SaveShiftTypeAction;
use App\Actions\Time\SetPayrollCodeActiveAction;
use App\Actions\Time\SetTenantPayrollCodesRequiredFromAction;
use App\Data\Time\SavePayrollCodeData;
use App\Data\Time\SaveShiftTypeData;
use App\Enums\ShiftTypeColor;
use App\Enums\ShiftTypeKind;
use App\Exceptions\RosterValidationException;
use App\Livewire\Time\PayrollCodesPanel;
use App\Livewire\Time\ShiftTypesIndex;
use App\Models\AuditLog;
use App\Models\PayrollCode;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Models\Worker;
use App\Support\Tenancy;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

afterEach(function () {
    Tenancy::forget();
});

function payrollTenant(): array
{
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => User::ROLE_ADMIN]);

    return [$tenant, $admin];
}

function payrollCodeData(string $code, ShiftTypeKind $kind = ShiftTypeKind::Leave, string $label = 'Opleidingsverlof'): SavePayrollCodeData
{
    return new SavePayrollCodeData($code, $label, $kind);
}

it('maakt een looncode met audit en webhook', function () {
    Queue::fake();
    Http::fake(['*' => Http::response('ok', 200)]);
    [$tenant, $admin] = payrollTenant();
    WebhookEndpoint::factory()->create([
        'tenant_id' => $tenant->id,
        'events' => ['time.payroll_code.saved'],
        'is_active' => true,
    ]);

    $code = app(SavePayrollCodeAction::class)->handle($tenant, payrollCodeData(' 001 '), $admin->id);

    expect($code->code)->toBe('001')
        ->and($code->kind)->toBe(ShiftTypeKind::Leave)
        ->and($code->is_active)->toBeTrue()
        ->and(AuditLog::query()->where('action', 'time.payroll_code.saved')->where('model_id', $code->id)->exists())->toBeTrue()
        ->and(WebhookEndpoint::AVAILABLE_EVENTS)->toContain('time.payroll_code.saved');
    $this->assertDatabaseHas('webhook_deliveries', [
        'tenant_id' => $tenant->id,
        'event' => 'time.payroll_code.saved',
    ]);
});

it('weigert een dubbele of ongeldige code', function () {
    [$tenant, $admin] = payrollTenant();
    $save = app(SavePayrollCodeAction::class);
    $save->handle($tenant, payrollCodeData('001'), $admin->id);

    expect(fn () => $save->handle($tenant, payrollCodeData('001', ShiftTypeKind::Sick), $admin->id))
        ->toThrow(InvalidArgumentException::class, 'time.payroll_codes.errors.code_taken')
        ->and(fn () => $save->handle($tenant, payrollCodeData('00 1'), $admin->id))
        ->toThrow(InvalidArgumentException::class, 'time.payroll_codes.errors.invalid_code')
        ->and(fn () => $save->handle($tenant, payrollCodeData(str_repeat('9', 17)), $admin->id))
        ->toThrow(InvalidArgumentException::class, 'time.payroll_codes.errors.invalid_code');
});

it('houdt codes per tenant gescheiden', function () {
    [$tenant, $admin] = payrollTenant();
    app(SavePayrollCodeAction::class)->handle($tenant, payrollCodeData('001'), $admin->id);

    $other = Tenant::factory()->create(['has_time_module' => true]);
    $otherCode = app(SavePayrollCodeAction::class)->handle($other, payrollCodeData('001'), null);

    expect($otherCode->tenant_id)->toBe($other->id)
        ->and(PayrollCode::query()->count())->toBe(1);
});

it('zet code en soort vast zodra de code gebruikt is, maar laat het label wijzigen', function () {
    [$tenant, $admin] = payrollTenant();
    $save = app(SavePayrollCodeAction::class);
    $code = $save->handle($tenant, payrollCodeData('001'), $admin->id);
    $worker = Worker::factory()->create(['tenant_id' => $tenant->id]);
    PlannedShift::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => '2026-12-14',
        'kind' => ShiftTypeKind::Leave,
        'start_time' => null,
        'end_time' => null,
        'payroll_code_id' => $code->id,
    ]);

    expect(fn () => $save->handle($tenant, payrollCodeData('002'), $admin->id, $code->id))
        ->toThrow(InvalidArgumentException::class, 'time.payroll_codes.errors.code_in_use')
        ->and(fn () => $save->handle($tenant, payrollCodeData('001', ShiftTypeKind::Sick), $admin->id, $code->id))
        ->toThrow(InvalidArgumentException::class, 'time.payroll_codes.errors.kind_in_use');

    $renamed = $save->handle($tenant, payrollCodeData('001', ShiftTypeKind::Leave, 'Seniorverlof'), $admin->id, $code->id);
    expect($renamed->label)->toBe('Seniorverlof');

    // Niet wisbaar zolang hij gebruikt is.
    expect(fn () => $code->delete())->toThrow(\Illuminate\Database\QueryException::class);
});

it('deactiveert een code', function () {
    [$tenant, $admin] = payrollTenant();
    $code = app(SavePayrollCodeAction::class)->handle($tenant, payrollCodeData('001'), $admin->id);

    $inactive = app(SetPayrollCodeActiveAction::class)->handle($code, false, $admin->id);

    expect($inactive->is_active)->toBeFalse();
});

it('koppelt een standaardcode van dezelfde soort aan een shifttype', function () {
    [$tenant, $admin] = payrollTenant();
    $leaveCode = app(SavePayrollCodeAction::class)->handle($tenant, payrollCodeData('001'), $admin->id);
    $sickCode = app(SavePayrollCodeAction::class)->handle($tenant, payrollCodeData('003', ShiftTypeKind::Sick, 'Arbeidsongeval'), $admin->id);

    $data = fn (?int $codeId) => new SaveShiftTypeData(
        code: 'V',
        label: 'Verlof',
        startTime: null,
        endTime: null,
        breakMinutes: 0,
        color: ShiftTypeColor::default(),
        kind: ShiftTypeKind::Leave,
        defaultPayrollCodeId: $codeId,
    );

    $type = app(SaveShiftTypeAction::class)->handle($tenant, $data($leaveCode->id), $admin->id);
    expect((int) $type->default_payroll_code_id)->toBe((int) $leaveCode->id);

    expect(fn () => app(SaveShiftTypeAction::class)->handle($tenant, $data($sickCode->id), $admin->id, $type->id))
        ->toThrow(RosterValidationException::class, 'time.payroll_codes.errors.default_kind_mismatch');

    // De soort van een standaardcode ligt vast.
    expect(fn () => app(SavePayrollCodeAction::class)->handle($tenant, payrollCodeData('001', ShiftTypeKind::Recup), $admin->id, $leaveCode->id))
        ->toThrow(InvalidArgumentException::class, 'time.payroll_codes.errors.kind_in_use');
});

it('bewaart de startdatum van de plicht en zet ze weer uit', function () {
    [$tenant, $admin] = payrollTenant();
    $set = app(SetTenantPayrollCodesRequiredFromAction::class);

    expect($set->handle($tenant, '2027-01-01', $admin->id)->payrollCodesRequiredFrom())->toBe('2027-01-01')
        ->and($set->handle($tenant, null, $admin->id)->payrollCodesRequiredFrom())->toBeNull()
        ->and(AuditLog::query()->where('action', 'tenant.payroll_codes_required_from')->count())->toBe(2);
});

it('beheert looncodes via het tabblad onder shifttypes', function () {
    [$tenant, $admin] = payrollTenant();

    Livewire::actingAs($admin)
        ->withQueryParams(['tab' => 'codes'])
        ->test(ShiftTypesIndex::class)
        ->assertSet('tab', 'codes')
        ->assertSee(__('time.payroll_codes.org_warning'));

    Livewire::actingAs($admin)
        ->test(PayrollCodesPanel::class)
        ->call('openCreate')
        ->set('code', '002')
        ->set('label', 'Seniorverlof')
        ->set('kind', 'leave')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Seniorverlof')
        ->set('requiredFrom', '2027-01-01')
        ->call('saveRequiredFrom')
        ->assertHasNoErrors();

    expect(PayrollCode::query()->where('code', '002')->exists())->toBeTrue()
        ->and($tenant->fresh()->payrollCodesRequiredFrom())->toBe('2027-01-01');
});

it('kiest de standaardcode op het shifttype-formulier', function () {
    [$tenant, $admin] = payrollTenant();
    $code = app(SavePayrollCodeAction::class)->handle($tenant, payrollCodeData('001'), $admin->id);

    Livewire::actingAs($admin)
        ->test(ShiftTypesIndex::class)
        ->call('openCreate')
        ->set('typeCode', 'OV')
        ->set('typeLabel', 'Opleidingsverlof')
        ->set('typeKind', 'leave')
        ->set('typeDefaultPayrollCodeId', (string) $code->id)
        ->call('confirmSave')
        ->assertHasNoErrors();

    expect((int) ShiftType::query()->where('code', 'OV')->value('default_payroll_code_id'))->toBe((int) $code->id);
});

it('leest en bewaart looncodes via de API', function () {
    [$tenant, $admin] = payrollTenant();
    $token = $admin->createToken('codes', ['time:read', 'time:write'])->plainTextToken;

    $id = $this->withToken($token)
        ->postJson('/api/v1/time/payroll-codes', ['code' => '003', 'label' => 'Arbeidsongeval', 'kind' => 'sick'])
        ->assertCreated()
        ->assertJsonPath('data.code', '003')
        ->json('data.id');

    $this->withToken($token)
        ->patchJson("/api/v1/time/payroll-codes/{$id}", ['code' => '003', 'label' => 'Arbeidsongeval (AO)', 'kind' => 'sick'])
        ->assertOk()
        ->assertJsonPath('data.label', 'Arbeidsongeval (AO)');

    $this->withToken($token)
        ->postJson('/api/v1/time/payroll-codes', ['code' => '003', 'label' => 'Dubbel', 'kind' => 'sick'])
        ->assertStatus(422);

    $this->withToken($token)
        ->postJson("/api/v1/time/payroll-codes/{$id}/active", ['is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    $this->withToken($token)
        ->putJson('/api/v1/time/payroll-codes/required-from', ['required_from' => '2027-01-01'])
        ->assertOk()
        ->assertJsonPath('data.required_from', '2027-01-01');

    $this->withToken($token)
        ->getJson('/api/v1/time/payroll-codes?kind=sick')
        ->assertOk()
        ->assertJsonPath('data.required_from', '2027-01-01')
        ->assertJsonPath('data.codes.0.code', '003');
});

it('verbergt looncodes voor een Checkmate-tenant', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => true, 'checkmate_mode' => true]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => User::ROLE_ADMIN]);

    expect($admin->can('viewAny', PayrollCode::class))->toBeFalse();
});
