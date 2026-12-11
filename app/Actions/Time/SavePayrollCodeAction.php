<?php

namespace App\Actions\Time;

use App\Data\Time\SavePayrollCodeData;
use App\Events\Time\PayrollCodeSaved;
use App\Models\AbsenceRequest;
use App\Models\PayrollCode;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Support\Time\TimeModuleAccess;
use App\Support\Validation\TextDescriptionLimits;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Looncode van de tenant aanmaken of wijzigen. De codetekst en de soort
 * liggen vast zodra de code gebruikt is (label en omschrijving niet).
 * Wissen bestaat niet: deactiveren via SetPayrollCodeActiveAction.
 */
class SavePayrollCodeAction
{
    public function handle(Tenant $tenant, SavePayrollCodeData $data, ?int $actorUserId, ?int $payrollCodeId = null): PayrollCode
    {
        TimeModuleAccess::assertEnabledForTenantId((int) $tenant->id);

        $code = trim($data->code);
        if ($code === '' || mb_strlen($code) > PayrollCode::CODE_MAX || ! preg_match('/^[A-Za-z0-9._\/-]+$/', $code)) {
            throw new InvalidArgumentException('time.payroll_codes.errors.invalid_code');
        }

        $label = trim($data->label);
        if ($label === '' || mb_strlen($label) > PayrollCode::LABEL_MAX) {
            throw new InvalidArgumentException('time.payroll_codes.errors.invalid_label');
        }

        $description = trim((string) $data->description);
        $description = $description === '' ? null : mb_substr($description, 0, TextDescriptionLimits::MAX);

        $payrollCode = DB::transaction(function () use ($tenant, $data, $payrollCodeId, $code, $label, $description) {
            $existing = $payrollCodeId !== null
                ? PayrollCode::query()->where('tenant_id', $tenant->id)->whereKey($payrollCodeId)->lockForUpdate()->firstOrFail()
                : null;

            $taken = PayrollCode::query()
                ->where('tenant_id', $tenant->id)
                ->where('code', $code)
                ->when($existing !== null, fn ($query) => $query->whereKeyNot($existing->id))
                ->exists();
            if ($taken) {
                throw new InvalidArgumentException('time.payroll_codes.errors.code_taken');
            }

            if ($existing instanceof PayrollCode) {
                $used = $this->isUsed((int) $tenant->id, (int) $existing->id);
                if ($used && $existing->code !== $code) {
                    throw new InvalidArgumentException('time.payroll_codes.errors.code_in_use');
                }
                if ($existing->kind !== $data->kind && ($used || $this->isDefault((int) $tenant->id, (int) $existing->id))) {
                    throw new InvalidArgumentException('time.payroll_codes.errors.kind_in_use');
                }

                $existing->update([
                    'code' => $code,
                    'label' => $label,
                    'kind' => $data->kind,
                    'description' => $description,
                    'sort_order' => max(0, $data->sortOrder),
                ]);

                return $existing;
            }

            return PayrollCode::query()->create([
                'tenant_id' => $tenant->id,
                'code' => $code,
                'label' => $label,
                'kind' => $data->kind,
                'is_active' => true,
                'sort_order' => max(0, $data->sortOrder),
                'description' => $description,
            ]);
        });

        $fresh = $payrollCode->fresh();
        event(new PayrollCodeSaved($fresh, $actorUserId));

        return $fresh;
    }

    /** Op een roosterdag of een aanvraag gebruikt: de codetekst ligt vast. */
    public function isUsed(int $tenantId, int $payrollCodeId): bool
    {
        return PlannedShift::query()->where('tenant_id', $tenantId)->where('payroll_code_id', $payrollCodeId)->exists()
            || AbsenceRequest::query()->where('tenant_id', $tenantId)->where('payroll_code_id', $payrollCodeId)->exists();
    }

    private function isDefault(int $tenantId, int $payrollCodeId): bool
    {
        return ShiftType::query()->where('tenant_id', $tenantId)->where('default_payroll_code_id', $payrollCodeId)->exists();
    }
}
