<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Time\ListPayrollCodesAction;
use App\Actions\Time\SavePayrollCodeAction;
use App\Actions\Time\SetPayrollCodeActiveAction;
use App\Actions\Time\SetPlannedShiftPayrollCodeAction;
use App\Actions\Time\SetTenantPayrollCodesRequiredFromAction;
use App\Data\Time\SavePayrollCodeData;
use App\Enums\ShiftTypeKind;
use App\Exceptions\RosterValidationException;
use App\Http\Requests\Time\SavePayrollCodeRequest;
use App\Http\Requests\Time\SetPayrollCodesRequiredFromRequest;
use App\Http\Requests\Time\SetPlannedShiftPayrollCodesRequest;
use App\Models\PayrollCode;
use App\Models\PlannedShift;
use App\Models\Tenant;
use App\Support\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Looncodes van de organisatie (code, label, soort) en de dag vanaf
 * wanneer een code verplicht is op een afwezigheidsdag.
 */
class PayrollCodeController extends Controller
{
    public function index(Request $request, ListPayrollCodesAction $list): JsonResponse
    {
        $this->authorize('viewAny', PayrollCode::class);
        $kind = ShiftTypeKind::tryFrom((string) $request->query('kind', ''));
        $tenant = Tenant::query()->findOrFail(Tenancy::id());

        return $this->success([
            'required_from' => $tenant->payroll_codes_required_from?->toDateString(),
            'codes' => array_map(
                fn (PayrollCode $code) => $this->payload($code),
                $list->handle((int) $tenant->id, $kind, $request->boolean('active_only')),
            ),
        ]);
    }

    public function store(SavePayrollCodeRequest $request, SavePayrollCodeAction $save): JsonResponse
    {
        $this->authorize('create', PayrollCode::class);
        $code = $this->persist($request, $save, null);

        return $this->success($this->payload($code), 201);
    }

    public function update(SavePayrollCodeRequest $request, PayrollCode $payrollCode, SavePayrollCodeAction $save): JsonResponse
    {
        $this->authorize('update', $payrollCode);
        $code = $this->persist($request, $save, $payrollCode);

        return $this->success($this->payload($code));
    }

    public function setActive(Request $request, PayrollCode $payrollCode, SetPayrollCodeActiveAction $setActive): JsonResponse
    {
        $this->authorize('update', $payrollCode);
        $code = $setActive->handle($payrollCode, $request->boolean('is_active'), $request->user()?->id);

        return $this->success($this->payload($code));
    }

    /**
     * Looncode op één of meer roosterdagen zetten (ook achteraf).
     */
    public function assignDays(SetPlannedShiftPayrollCodesRequest $request, SetPlannedShiftPayrollCodeAction $set): JsonResponse
    {
        $this->authorize('update', PlannedShift::class);

        try {
            $count = $set->handle(
                Tenant::query()->findOrFail(Tenancy::id()),
                $request->validated()['assignments'],
                $request->user()?->id,
                $request->user()?->accessibleLocationIds(),
            );
        } catch (RosterValidationException|InvalidArgumentException $e) {
            return response()->json(['message' => __($e->getMessage())], 422);
        }

        return $this->success(['count' => $count]);
    }

    public function requiredFrom(SetPayrollCodesRequiredFromRequest $request, SetTenantPayrollCodesRequiredFromAction $set): JsonResponse
    {
        $this->authorize('create', PayrollCode::class);
        $tenant = $set->handle(
            Tenant::query()->findOrFail(Tenancy::id()),
            $request->validated()['required_from'] ?? null,
            $request->user()?->id,
        );

        return $this->success(['required_from' => $tenant->payroll_codes_required_from?->toDateString()]);
    }

    private function persist(SavePayrollCodeRequest $request, SavePayrollCodeAction $save, ?PayrollCode $existing): PayrollCode
    {
        $validated = $request->validated();

        try {
            return $save->handle(
                Tenant::query()->findOrFail(Tenancy::id()),
                new SavePayrollCodeData(
                    $validated['code'],
                    $validated['label'],
                    ShiftTypeKind::from($validated['kind']),
                    array_key_exists('description', $validated) ? $validated['description'] : $existing?->description,
                    (int) ($validated['sort_order'] ?? $existing?->sort_order ?? 0),
                ),
                $request->user()?->id,
                $existing?->id,
            );
        } catch (InvalidArgumentException $e) {
            abort(response()->json(['message' => __($e->getMessage()), 'code' => last(explode('.', $e->getMessage()))], 422));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(PayrollCode $code): array
    {
        return [
            'id' => (int) $code->id,
            'code' => $code->code,
            'label' => $code->label,
            'kind' => $code->kind->value,
            'is_active' => (bool) $code->is_active,
            'sort_order' => (int) $code->sort_order,
            'description' => $code->description,
        ];
    }
}
