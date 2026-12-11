<?php

namespace App\Livewire\Time;

use App\Actions\Time\ListPayrollCodesAction;
use App\Actions\Time\SavePayrollCodeAction;
use App\Actions\Time\SetPayrollCodeActiveAction;
use App\Actions\Time\SetTenantPayrollCodesRequiredFromAction;
use App\Data\Time\SavePayrollCodeData;
use App\Enums\ShiftTypeKind;
use App\Http\Requests\Time\SavePayrollCodeRequest;
use App\Http\Requests\Time\SetPayrollCodesRequiredFromRequest;
use App\Models\PayrollCode;
use App\Models\Tenant;
use App\Support\Tenancy;
use App\Support\Time\TimeModuleAccess;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use InvalidArgumentException;
use Livewire\Component;

/**
 * Tabblad Looncodes onder Time → Shifttypes: de codes van de organisatie
 * en de dag vanaf wanneer een code verplicht is.
 */
class PayrollCodesPanel extends Component
{
    use AuthorizesRequests;

    public bool $showModal = false;

    public ?int $editingId = null;

    public string $code = '';

    public string $label = '';

    public string $kind = 'leave';

    public string $description = '';

    public bool $codeLocked = false;

    public string $requiredFrom = '';

    public function boot(): void
    {
        abort_unless(TimeModuleAccess::rosterEnabledForTenantId((int) Tenancy::id()), 403);
    }

    public function mount(): void
    {
        $this->authorize('viewAny', PayrollCode::class);
        $this->requiredFrom = $this->tenant()->payroll_codes_required_from?->toDateString() ?? '';
    }

    public function openCreate(): void
    {
        $this->authorize('create', PayrollCode::class);
        $this->resetForm();
        $this->showModal = true;
    }

    public function openEdit(int $id, SavePayrollCodeAction $save): void
    {
        $payrollCode = PayrollCode::query()->findOrFail($id);
        $this->authorize('update', $payrollCode);
        $this->resetForm();
        $this->editingId = (int) $payrollCode->id;
        $this->code = $payrollCode->code;
        $this->label = $payrollCode->label;
        $this->kind = $payrollCode->kind->value;
        $this->description = (string) $payrollCode->description;
        $this->codeLocked = $save->isUsed((int) $payrollCode->tenant_id, (int) $payrollCode->id);
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetForm();
    }

    public function save(SavePayrollCodeAction $save): void
    {
        $existing = $this->editingId !== null ? PayrollCode::query()->findOrFail($this->editingId) : null;
        $existing !== null
            ? $this->authorize('update', $existing)
            : $this->authorize('create', PayrollCode::class);

        $rules = SavePayrollCodeRequest::rulesFor();
        $validated = $this->validate([
            'code' => $rules['code'],
            'label' => $rules['label'],
            'kind' => $rules['kind'],
            'description' => $rules['description'],
        ], [], [
            'code' => __('time.payroll_codes.code'),
            'label' => __('time.payroll_codes.label'),
            'kind' => __('time.payroll_codes.kind'),
            'description' => __('time.payroll_codes.description'),
        ]);

        try {
            $save->handle(
                $this->tenant(),
                new SavePayrollCodeData(
                    $validated['code'],
                    $validated['label'],
                    ShiftTypeKind::from($validated['kind']),
                    $validated['description'] ?? null,
                    (int) ($existing?->sort_order ?? 0),
                ),
                auth()->id(),
                $existing?->id,
            );
        } catch (InvalidArgumentException $e) {
            $this->addError(str_contains($e->getMessage(), 'kind') ? 'kind' : 'code', __($e->getMessage()));

            return;
        }

        $this->closeModal();
        session()->flash('payroll_codes_flash', __('time.payroll_codes.saved'));
    }

    public function toggleActive(int $id, SetPayrollCodeActiveAction $setActive): void
    {
        $payrollCode = PayrollCode::query()->findOrFail($id);
        $this->authorize('update', $payrollCode);
        $setActive->handle($payrollCode, ! $payrollCode->is_active, auth()->id());
    }

    public function saveRequiredFrom(SetTenantPayrollCodesRequiredFromAction $set): void
    {
        $this->authorize('create', PayrollCode::class);
        $value = trim($this->requiredFrom);
        $this->validate(
            ['requiredFrom' => SetPayrollCodesRequiredFromRequest::rulesFor()['required_from']],
            [],
            ['requiredFrom' => __('time.payroll_codes.required_from')],
        );

        $set->handle($this->tenant(), $value === '' ? null : $value, auth()->id());
        session()->flash('payroll_codes_flash', $value === ''
            ? __('time.payroll_codes.required_off_saved')
            : __('time.payroll_codes.required_saved'));
    }

    public function render(ListPayrollCodesAction $list)
    {
        return view('livewire.time.payroll-codes-panel', [
            'codes' => $list->handle((int) Tenancy::id()),
            'kinds' => ShiftTypeKind::cases(),
        ]);
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->code = '';
        $this->label = '';
        $this->kind = ShiftTypeKind::Leave->value;
        $this->description = '';
        $this->codeLocked = false;
        $this->resetErrorBag();
    }

    private function tenant(): Tenant
    {
        return Tenant::query()->findOrFail(Tenancy::id());
    }
}
