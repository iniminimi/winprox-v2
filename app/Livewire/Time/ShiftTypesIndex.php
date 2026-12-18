<?php

namespace App\Livewire\Time;

use App\Actions\Time\ApplyShiftTypeHoursToPlannedShiftsAction;
use App\Actions\Time\CountPlannedShiftsForShiftTypeAction;
use App\Actions\Time\ListPayrollCodesAction;
use App\Actions\Time\ListShiftTypesAction;
use App\Actions\Time\SaveShiftTypeAction;
use App\Actions\Time\SetShiftTypeActiveAction;
use App\Actions\Time\SetTenantReplacementIncludeUnplannedAction;
use App\Data\Time\SaveShiftTypeData;
use App\Enums\ShiftTypeColor;
use App\Enums\ShiftTypeKind;
use App\Exceptions\RosterValidationException;
use App\Http\Requests\Time\SaveShiftTypeRequest;
use App\Livewire\Concerns\ProvidesTimeNavAlarmCount;
use App\Models\Location;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Support\Tenancy;
use App\Support\Time\RosterHistoryLock;
use App\Support\Time\TimeModuleAccess;
use App\Support\Time\WorkDurationFormatter;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('WinProx')]
class ShiftTypesIndex extends Component
{
    use AuthorizesRequests;
    use ProvidesTimeNavAlarmCount;

    /** Uur zoals het uurrooster het leest: 7:30, 07:30 of 0730 (00:00 t/m 23:59). */
    private const TIME_PATTERN = '/^\s*([01]?\d|2[0-3]):?[0-5]\d\s*$/';

    /** Tijdvelden van het formulier; elk toont zijn eigen foutmelding. */
    private const TIME_FIELDS = [
        'typeStart',
        'typeEnd',
        'typeGlideInStart',
        'typeGlideInEnd',
        'typeGlideBreakStart',
        'typeGlideBreakEnd',
        'typeGlideOutStart',
        'typeGlideOutEnd',
    ];

    public bool $showModal = false;

    public bool $showOrgConfirm = false;

    public ?int $editingTypeId = null;

    public string $typeCode = '';

    public string $typeLabel = '';

    public string $typeStart = '07:00';

    public string $typeEnd = '15:00';

    public int $typeBreak = 0;

    public string $typeGlideInStart = '';

    public string $typeGlideInEnd = '';

    public string $typeGlideBreakStart = '';

    public string $typeGlideBreakEnd = '';

    public string $typeGlideOutStart = '';

    public string $typeGlideOutEnd = '';

    public bool $typeGlide = false;

    /** Te presteren netto uren van een glijdienst (u:mm, zonder pauze). */
    public string $typePlannedHours = '';

    public ?string $typeStartBeforeGlide = null;

    public ?string $typeEndBeforeGlide = null;

    public string $typeColor = 'none';

    public string $typeKind = 'work';

    public bool $typeReplacementPool = false;

    public bool $typeAllLocations = true;

    /** Standaard-looncode van dezelfde soort ('' = geen). */
    public string $typeDefaultPayrollCodeId = '';

    /** @var list<int|string> */
    public array $typeLocationIds = [];

    /** Bestaand type met dezelfde code en uren: bewaren deelt dat type. */
    public ?string $shareWithCode = null;

    public ?string $locationFilter = '';

    /** Tabblad: shifttypes of looncodes. */
    #[Url(as: 'tab')]
    public string $tab = 'types';

    public bool $includeUnplanned = false;

    /** Bij gewijzigde uren: ook de geplande diensten vanaf applyFrom aanpassen. */
    public bool $applyToPlanned = false;

    /** Y-m-d, minimum vandaag. */
    public string $applyFrom = '';

    public function boot(): void
    {
        abort_unless(TimeModuleAccess::rosterEnabledForTenantId((int) Tenancy::id()), 403);
    }

    public function mount(): void
    {
        $this->authorize('viewAny', ShiftType::class);
        $this->setTab($this->tab);
        $tenant = Tenant::query()->find(Tenancy::id());
        $this->includeUnplanned = (bool) ($tenant?->time_replacement_include_unplanned ?? false);
    }

    public function setTab(string $tab): void
    {
        $this->tab = $tab === 'codes' ? 'codes' : 'types';
    }

    public function updatedIncludeUnplanned(bool $value, SetTenantReplacementIncludeUnplannedAction $set): void
    {
        $this->authorize('create', ShiftType::class);
        $set->handle(
            Tenant::query()->findOrFail(Tenancy::id()),
            $value,
            auth()->id(),
        );
    }

    public function openCreate(): void
    {
        $this->authorize('create', ShiftType::class);
        $this->resetForm();
        $this->applyDefaultLocations();
        $this->showModal = true;
    }

    public function openEdit(int $typeId): void
    {
        $type = ShiftType::query()->findOrFail($typeId);
        $this->authorize('update', $type);
        $this->editingTypeId = $type->id;
        $this->typeCode = $type->code;
        $this->typeLabel = $type->label;
        $this->typeStart = $type->start_time ?? '07:00';
        $this->typeEnd = $type->end_time ?? '15:00';
        $this->typeBreak = (int) $type->break_minutes;
        $this->typeGlideInStart = ShiftType::formatTime($type->glide_in_start);
        $this->typeGlideInEnd = ShiftType::formatTime($type->glide_in_end);
        $this->typeGlideBreakStart = ShiftType::formatTime($type->glide_break_start);
        $this->typeGlideBreakEnd = ShiftType::formatTime($type->glide_break_end);
        $this->typeGlideOutStart = ShiftType::formatTime($type->glide_out_start);
        $this->typeGlideOutEnd = ShiftType::formatTime($type->glide_out_end);
        $this->typeGlide = $type->hasGlide();
        $this->typePlannedHours = $type->planned_minutes !== null ? WorkDurationFormatter::input((int) $type->planned_minutes) : '';
        $this->typeColor = $type->color->value;
        $this->typeKind = $type->kind->value;
        $this->typeReplacementPool = (bool) $type->is_replacement_pool;
        $this->typeAllLocations = (bool) $type->all_locations;
        $this->typeLocationIds = $type->locationIds();
        $this->typeDefaultPayrollCodeId = $type->default_payroll_code_id !== null ? (string) $type->default_payroll_code_id : '';
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->showOrgConfirm = false;
        $this->resetForm();
    }

    public function save(SaveShiftTypeAction $save): void
    {
        $this->followGlideHours();
        $validated = $this->validatedType();
        if ($validated === null) {
            $this->showOrgConfirm = false;

            return;
        }

        try {
            $shareWith = $save->assertSavable(
                Tenant::query()->findOrFail(Tenancy::id()),
                $this->typeData($validated),
                $this->editingTypeId,
                $this->actorLocationIds(),
            );
        } catch (RosterValidationException|InvalidArgumentException $e) {
            $this->showOrgConfirm = false;
            $this->addTypeError($e);

            return;
        }

        $this->shareWithCode = $shareWith?->code;

        $this->showOrgConfirm = true;
    }

    public function dismissOrgConfirm(): void
    {
        $this->showOrgConfirm = false;
    }

    public function updatedTypeGlide(bool $on): void
    {
        if (! $on) {
            $this->clearGlideFields();
            if ($this->typeStartBeforeGlide !== null) {
                $this->typeStart = $this->typeStartBeforeGlide;
                $this->typeEnd = $this->typeEndBeforeGlide ?? $this->typeEnd;
                $this->typeStartBeforeGlide = null;
                $this->typeEndBeforeGlide = null;
            }

            return;
        }

        if ($this->glideFieldsBlank()) {
            $this->typeGlideInStart = '07:30';
            $this->typeGlideInEnd = '09:00';
            $this->typeGlideBreakStart = '11:30';
            $this->typeGlideBreakEnd = '14:00';
            $this->typeGlideOutStart = '16:00';
            $this->typeGlideOutEnd = '18:00';
        }

        if ($this->typeStartBeforeGlide === null) {
            $this->typeStartBeforeGlide = $this->typeStart;
            $this->typeEndBeforeGlide = $this->typeEnd;
        }

        $this->followGlideHours();
    }

    /** Een andere soort past niet bij de gekozen standaardcode. */
    public function updatedTypeKind(): void
    {
        $this->typeDefaultPayrollCodeId = '';
    }

    public function updatedTypeGlideInStart(): void
    {
        $this->followGlideHours();
    }

    public function updatedTypeGlideOutEnd(): void
    {
        $this->followGlideHours();
    }

    public function confirmSave(SaveShiftTypeAction $save): void
    {
        $this->followGlideHours();
        $validated = $this->validatedType();
        if ($validated === null) {
            $this->showOrgConfirm = false;

            return;
        }

        // Vóór het bewaren: daarna heeft het type al de nieuwe uren.
        $plannedNotice = $this->plannedHoursNotice();
        $applyFrom = $plannedNotice !== null && $this->applyToPlanned ? $this->validatedApplyFrom() : null;
        if ($plannedNotice !== null && $this->applyToPlanned && $applyFrom === null) {
            return;
        }
        if ($applyFrom !== null) {
            $this->authorize('update', PlannedShift::class);
        }

        try {
            if ($this->editingTypeId) {
                $type = ShiftType::query()->findOrFail($this->editingTypeId);
                $this->authorize('update', $type);
                $save->handle(
                    Tenant::query()->findOrFail(Tenancy::id()),
                    $this->typeData($validated),
                    auth()->id(),
                    $type->id,
                    $this->actorLocationIds(),
                );
            } else {
                $this->authorize('create', ShiftType::class);
                $saved = $save->handle(
                    Tenant::query()->findOrFail(Tenancy::id()),
                    $this->typeData($validated),
                    auth()->id(),
                    null,
                    $this->actorLocationIds(),
                );
                $shared = ! $saved->wasRecentlyCreated;
            }
        } catch (RosterValidationException|InvalidArgumentException $e) {
            $this->showOrgConfirm = false;
            $this->addTypeError($e);

            return;
        }

        $flash = ($shared ?? false)
            ? __('time.schedule.types.shared', ['code' => $saved->code])
            : __('time.schedule.types.saved');
        $warning = $plannedNotice;

        if ($applyFrom !== null && isset($type)) {
            try {
                $result = app(ApplyShiftTypeHoursToPlannedShiftsAction::class)->handle(
                    Tenant::query()->findOrFail(Tenancy::id()),
                    $type->fresh(),
                    $applyFrom,
                    auth()->id(),
                    $this->actorLocationIds(),
                );
            } catch (RosterValidationException $e) {
                $this->closeModal();
                session()->flash('time_flash', $flash);
                session()->flash('time_warning', __($e->getMessage()));

                return;
            }
            $flash .= ' '.$this->applyResultMessage($result);
            $warning = $this->applySkippedMessage($result['skipped']);
        }

        $this->closeModal();
        session()->flash('time_flash', $flash);
        if ($warning !== null) {
            session()->flash('time_warning', $warning);
        }
    }

    public function updatedApplyToPlanned(bool $on): void
    {
        if ($on && $this->applyFrom === '') {
            $this->applyFrom = RosterHistoryLock::today();
        }
        $this->resetErrorBag('applyFrom');
    }

    public function updatedApplyFrom(): void
    {
        $this->resetErrorBag('applyFrom');
        $this->validatedApplyFrom();
    }

    private function validatedApplyFrom(): ?string
    {
        try {
            $validated = $this->validate(
                ['applyFrom' => ['required', ...SaveShiftTypeRequest::rulesFor()['apply_to_planned_from']]],
                [],
                ['applyFrom' => __('time.schedule.types.apply_from')],
            );
        } catch (ValidationException $e) {
            $this->showOrgConfirm = false;
            $this->setErrorBag($e->validator->errors());

            return null;
        }

        return (string) $validated['applyFrom'];
    }

    /**
     * @param  array{updated: int, days: int, workers: int, from: string}  $result
     */
    private function applyResultMessage(array $result): string
    {
        if ($result['updated'] === 0) {
            return __('time.schedule.types.apply_none');
        }

        return trans_choice('time.schedule.types.apply_done', $result['updated'], [
            'shifts' => trans_choice('time.schedule.types.planned_shifts', $result['updated'], ['count' => $result['updated']]),
            'days' => trans_choice('time.schedule.types.planned_days', $result['days'], ['count' => $result['days']]),
            'date' => Carbon::parse($result['from'])->format('d/m'),
        ]);
    }

    /**
     * @param  list<array{worker_id: int, worker: string, date: string}>  $skipped
     */
    private function applySkippedMessage(array $skipped): ?string
    {
        if ($skipped === []) {
            return null;
        }

        $list = collect($skipped)
            ->take(10)
            ->map(fn (array $item) => trim($item['worker'].' '.Carbon::parse($item['date'])->format('d/m')))
            ->implode(', ');
        $more = count($skipped) - 10;
        if ($more > 0) {
            $list .= ' '.__('time.schedule.types.apply_skipped_more', ['count' => $more]);
        }

        return trans_choice('time.schedule.types.apply_skipped', count($skipped), [
            'count' => count($skipped),
            'list' => $list,
        ]);
    }

    /**
     * Live telling voor de gekozen datum in het venster.
     */
    private function applyCountText(): ?string
    {
        if (! $this->applyToPlanned || $this->editingTypeId === null || $this->getErrorBag()->has('applyFrom')) {
            return null;
        }

        $type = ShiftType::query()->find($this->editingTypeId);
        if ($type === null) {
            return null;
        }

        $from = $this->applyFrom !== '' ? $this->applyFrom : RosterHistoryLock::today();
        $from = max(RosterHistoryLock::today(), $from);
        $count = app(CountPlannedShiftsForShiftTypeAction::class)->handle(
            (int) Tenancy::id(),
            (int) $type->id,
            $this->actorLocationIds(),
            $from,
        );
        $date = Carbon::parse($from)->format('d/m');
        if ($count['shifts'] === 0) {
            return __('time.schedule.types.apply_count_none', ['code' => $type->code, 'date' => $date]);
        }

        $start = $this->clock($this->typeStart) ?? $this->typeStart;
        $end = $this->clock($this->typeEnd) ?? $this->typeEnd;

        return trans_choice('time.schedule.types.apply_count', $count['shifts'], [
            'date' => $date,
            'shifts' => trans_choice('time.schedule.types.planned_shifts', $count['shifts'], ['count' => $count['shifts']]),
            'days' => trans_choice('time.schedule.types.planned_days', $count['days'], ['count' => $count['days']]),
            'workers' => trans_choice('time.schedule.types.planned_workers', $count['workers'], ['count' => $count['workers']]),
            'hours' => $start.'–'.$end,
        ]);
    }

    /**
     * Wijzigt dit venster de uren of pauze van een bestaand werktype dat al
     * in het uurrooster staat (vanaf vandaag), dan zegt deze melding op
     * hoeveel dagen. Die diensten houden hun uren: niets past zich vanzelf aan.
     */
    private function plannedHoursNotice(): ?string
    {
        if ($this->editingTypeId === null || $this->typeKind !== ShiftTypeKind::Work->value) {
            return null;
        }

        $type = ShiftType::query()->find($this->editingTypeId);
        if ($type === null || $type->kind !== ShiftTypeKind::Work || $type->start_time === null || $type->end_time === null) {
            return null;
        }

        $oldStart = ShiftType::formatTime($type->start_time);
        $oldEnd = ShiftType::formatTime($type->end_time);
        $unchanged = $this->clock($this->typeStart) === $oldStart
            && $this->clock($this->typeEnd) === $oldEnd
            && (int) $this->typeBreak === (int) $type->break_minutes
            && $this->formGlide() === $type->glideSnapshot();
        if ($unchanged) {
            return null;
        }

        $count = app(CountPlannedShiftsForShiftTypeAction::class)->handle(
            (int) Tenancy::id(),
            (int) $type->id,
            $this->actorLocationIds(),
        );
        if ($count['days'] === 0 || $count['first'] === null || $count['last'] === null) {
            return null;
        }

        $first = Carbon::parse($count['first'])->format('d/m');
        $last = Carbon::parse($count['last'])->format('d/m');

        return __('time.schedule.types.planned_hours_notice', [
            'code' => $type->code,
            'days' => trans_choice('time.schedule.types.planned_days', $count['days'], ['count' => $count['days']]),
            'range' => $first === $last ? $first : $first.'–'.$last,
            'workers' => trans_choice('time.schedule.types.planned_workers', $count['workers'], ['count' => $count['workers']]),
            'hours' => $oldStart.'–'.$oldEnd,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function validatedType(): ?array
    {
        $rules = SaveShiftTypeRequest::rulesFor();
        $fieldRules = [
            'typeCode' => $rules['code'],
            'typeLabel' => $rules['label'],
            'typeKind' => $rules['kind'],
            'typeColor' => $rules['color'],
        ];
        if ($this->typeKind === ShiftTypeKind::Work->value) {
            $fieldRules['typeStart'] = [...$rules['start_time'], 'regex:'.self::TIME_PATTERN];
            $fieldRules['typeEnd'] = [...$rules['end_time'], 'regex:'.self::TIME_PATTERN];
            $fieldRules['typeBreak'] = $rules['break_minutes'];
            if ($this->typeGlide) {
                $fieldRules['typePlannedHours'] = SaveShiftTypeRequest::plannedHoursRules();
                $fieldRules['typeGlideInStart'] = [...$rules['glide_in_start'], 'regex:'.self::TIME_PATTERN];
                $fieldRules['typeGlideInEnd'] = [...$rules['glide_in_end'], 'regex:'.self::TIME_PATTERN];
                $fieldRules['typeGlideBreakStart'] = [...$rules['glide_break_start'], 'regex:'.self::TIME_PATTERN];
                $fieldRules['typeGlideBreakEnd'] = [...$rules['glide_break_end'], 'regex:'.self::TIME_PATTERN];
                $fieldRules['typeGlideOutStart'] = [...$rules['glide_out_start'], 'regex:'.self::TIME_PATTERN];
                $fieldRules['typeGlideOutEnd'] = [...$rules['glide_out_end'], 'regex:'.self::TIME_PATTERN];
            }
        }

        try {
            $timeMessages = [];
            foreach (self::TIME_FIELDS as $field) {
                $timeMessages[$field.'.regex'] = __('time.schedule.errors.invalid_time');
            }

            return $this->validate($fieldRules, $timeMessages, [
                'typeCode' => __('time.schedule.types.code'),
                'typeLabel' => __('time.schedule.types.label'),
                'typeKind' => __('time.schedule.types.kind'),
                'typeStart' => __('time.schedule.types.start'),
                'typeEnd' => __('time.schedule.types.end'),
                'typeBreak' => __('time.schedule.types.break'),
                'typeGlideInStart' => __('time.schedule.types.glide_in'),
                'typeGlideInEnd' => __('time.schedule.types.glide_until'),
                'typeGlideBreakStart' => __('time.schedule.types.glide_break'),
                'typeGlideBreakEnd' => __('time.schedule.types.glide_until'),
                'typeGlideOutStart' => __('time.schedule.types.glide_out'),
                'typeGlideOutEnd' => __('time.schedule.types.glide_until'),
                'typePlannedHours' => __('time.schedule.types.planned_hours'),
                'typeColor' => __('time.schedule.types.color'),
            ]);
        } catch (ValidationException $e) {
            $this->showOrgConfirm = false;

            throw $e;
        }
    }

    public function toggleActive(int $typeId, SetShiftTypeActiveAction $setActive): void
    {
        $type = ShiftType::query()->findOrFail($typeId);
        $this->authorize('update', $type);
        $setActive->handle($type, ! $type->is_active, auth()->id());
    }

    public function render(ListShiftTypesAction $listTypes, ListPayrollCodesAction $listPayrollCodes)
    {
        $locations = $this->locationOptions();
        $filter = $this->locationFilter !== null && $this->locationFilter !== '' ? (int) $this->locationFilter : null;
        $scope = $filter !== null ? [$filter] : $this->actorLocationIds();
        $plannedHoursNotice = $this->showModal || $this->showOrgConfirm ? $this->plannedHoursNotice() : null;

        return view('livewire.time.shift-types-index', [
            'shiftTypes' => $listTypes->handle((int) Tenancy::id(), false, $scope),
            'locations' => $locations,
            'locationNames' => $this->allLocationNames(),
            'showLocations' => $this->tenantHasSeveralLocations(),
            'canChooseAllLocations' => $this->actorLocationIds() === null,
            'colors' => ShiftTypeColor::cases(),
            'kinds' => ShiftTypeKind::cases(),
            'alarmCount' => $this->timeNavAlarmCount(),
            'plannedHoursNotice' => $plannedHoursNotice,
            'applyCount' => $plannedHoursNotice !== null ? $this->applyCountText() : null,
            'applyMinDate' => RosterHistoryLock::today(),
            'payrollCodes' => $this->showModal && ShiftTypeKind::tryFrom($this->typeKind) !== null
                ? $listPayrollCodes->handle(
                    (int) Tenancy::id(),
                    ShiftTypeKind::from($this->typeKind),
                    true,
                    $this->typeDefaultPayrollCodeId !== '' ? [(int) $this->typeDefaultPayrollCodeId] : [],
                )
                : [],
            'payrollCodeLabels' => collect($listPayrollCodes->handle((int) Tenancy::id()))
                ->mapWithKeys(fn ($code) => [(int) $code->id => $code->displayLabel()])
                ->all(),
        ]);
    }

    private function resetForm(): void
    {
        $this->editingTypeId = null;
        $this->typeCode = '';
        $this->typeLabel = '';
        $this->typeStart = '07:00';
        $this->typeEnd = '15:00';
        $this->typeBreak = 0;
        $this->clearGlideFields();
        $this->typeGlide = false;
        $this->typeStartBeforeGlide = null;
        $this->typeEndBeforeGlide = null;
        $this->typeColor = ShiftTypeColor::default()->value;
        $this->typeKind = ShiftTypeKind::Work->value;
        $this->typeReplacementPool = false;
        $this->typeAllLocations = true;
        $this->typeLocationIds = [];
        $this->typeDefaultPayrollCodeId = '';
        $this->shareWithCode = null;
        $this->applyToPlanned = false;
        $this->applyFrom = '';
        $this->resetErrorBag();
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function typeData(array $validated): SaveShiftTypeData
    {
        $kind = ShiftTypeKind::from($validated['typeKind']);
        $glide = $kind->isWork() && $this->typeGlide;
        $isActive = true;
        if ($this->editingTypeId) {
            $isActive = (bool) ShiftType::query()->whereKey($this->editingTypeId)->value('is_active');
        }

        return new SaveShiftTypeData(
            code: $validated['typeCode'],
            label: $validated['typeLabel'],
            startTime: $kind->isWork() ? $validated['typeStart'] : null,
            endTime: $kind->isWork() ? $validated['typeEnd'] : null,
            breakMinutes: $kind->isWork() ? (int) $validated['typeBreak'] : 0,
            color: ShiftTypeColor::from($validated['typeColor']),
            isActive: $isActive,
            kind: $kind,
            isReplacementPool: $kind->allowsReplacementPool() ? $this->typeReplacementPool : false,
            glideInStart: $glide ? $validated['typeGlideInStart'] : null,
            glideInEnd: $glide ? $validated['typeGlideInEnd'] : null,
            glideBreakStart: $glide ? $validated['typeGlideBreakStart'] : null,
            glideBreakEnd: $glide ? $validated['typeGlideBreakEnd'] : null,
            glideOutStart: $glide ? $validated['typeGlideOutStart'] : null,
            glideOutEnd: $glide ? $validated['typeGlideOutEnd'] : null,
            allLocations: $this->tenantHasSeveralLocations() ? $this->typeAllLocations : true,
            locationIds: $this->tenantHasSeveralLocations() && ! $this->typeAllLocations
                ? array_values(array_map('intval', $this->typeLocationIds))
                : [],
            defaultPayrollCodeId: $this->typeDefaultPayrollCodeId !== '' ? (int) $this->typeDefaultPayrollCodeId : null,
            plannedMinutes: $glide ? $this->formPlannedMinutes() : null,
        );
    }

    /**
     * Nieuw type: standaard alleen de locaties van de medewerker. Wie alle
     * locaties ziet, kiest zelf (of Alle locaties). Met één locatie geldt
     * het type gewoon overal.
     */
    private function applyDefaultLocations(): void
    {
        if (! $this->tenantHasSeveralLocations()) {
            $this->typeAllLocations = true;
            $this->typeLocationIds = [];

            return;
        }

        $own = $this->actorLocationIds();
        $this->typeAllLocations = false;
        $this->typeLocationIds = $own ?? [];
    }

    /**
     * @return list<int>|null
     */
    private function actorLocationIds(): ?array
    {
        return auth()->user()?->accessibleLocationIds();
    }

    private function tenantHasSeveralLocations(): bool
    {
        // Checkmate: niet op de whitelist, dus geen locatiekeuze.
        $tenant = Tenant::query()->find(Tenancy::id());
        if ($tenant === null || $tenant->checkmateMode()) {
            return false;
        }

        return Location::query()->where('tenant_id', $tenant->id)->count() > 1;
    }

    /**
     * @return Collection<int, Location>
     */
    private function locationOptions()
    {
        $own = $this->actorLocationIds();

        return Location::query()
            ->where('tenant_id', Tenancy::id())
            ->when($own !== null, fn ($q) => $q->whereIn('id', $own ?: [0]))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * @return array<int, string>
     */
    private function allLocationNames(): array
    {
        return Location::query()
            ->where('tenant_id', Tenancy::id())
            ->pluck('name', 'id')
            ->mapWithKeys(fn ($name, $id) => [(int) $id => (string) $name])
            ->all();
    }

    /**
     * Veld van een ongeldige of omgekeerde tijd: eerst een vak dat geen uu:mm
     * is, anders het eindvak van het eerste venster dat niet na de start eindigt.
     */
    private function timeErrorField(): string
    {
        $pairs = [['typeStart', 'typeEnd']];
        if ($this->typeGlide) {
            $pairs[] = ['typeGlideInStart', 'typeGlideInEnd'];
            $pairs[] = ['typeGlideBreakStart', 'typeGlideBreakEnd'];
            $pairs[] = ['typeGlideOutStart', 'typeGlideOutEnd'];
        }
        foreach ($pairs as [$from, $until]) {
            foreach ([$from, $until] as $field) {
                if (preg_match(self::TIME_PATTERN, (string) $this->{$field}) !== 1) {
                    return $field;
                }
            }
        }
        foreach ($pairs as [$from, $until]) {
            if (ShiftType::timeToMinutes($this->clockTime((string) $this->{$until})) <= ShiftType::timeToMinutes($this->clockTime((string) $this->{$from}))) {
                return $until;
            }
        }

        return 'typeStart';
    }

    private function clockTime(string $value): string
    {
        $digits = str_replace(':', '', trim($value));

        return substr($digits, 0, -2).':'.substr($digits, -2);
    }

    private function firstEmptyGlideField(): string
    {
        foreach (self::TIME_FIELDS as $field) {
            if (str_starts_with($field, 'typeGlide') && trim((string) $this->{$field}) === '') {
                return $field;
            }
        }

        return 'typeGlideInStart';
    }

    private function addTypeError(RosterValidationException|InvalidArgumentException $e): void
    {
        $key = $e->getMessage();
        $field = match ($key) {
            'time.schedule.errors.type_locations_required',
            'time.schedule.errors.type_location_outside_scope' => 'typeLocationIds',
            'time.payroll_codes.errors.default_kind_mismatch' => 'typeDefaultPayrollCodeId',
            'time.schedule.errors.glide_start_outside' => 'typeStart',
            'time.schedule.errors.glide_end_outside' => 'typeEnd',
            'time.schedule.errors.glide_break_short' => 'typeBreak',
            'time.schedule.errors.glide_planned_required',
            'time.schedule.errors.glide_planned_too_long' => 'typePlannedHours',
            'time.schedule.errors.invalid_time',
            'time.schedule.errors.night_not_allowed' => $this->timeErrorField(),
            'time.schedule.errors.glide_incomplete' => $this->firstEmptyGlideField(),
            'time.schedule.errors.glide_in_before_out' => 'typeGlideInEnd',
            'time.schedule.errors.glide_break_between' => ShiftType::timeToMinutes($this->clockTime((string) $this->typeGlideBreakStart)) < ShiftType::timeToMinutes($this->clockTime((string) $this->typeGlideInEnd))
                ? 'typeGlideBreakStart'
                : 'typeGlideBreakEnd',
            default => str_starts_with($key, 'time.schedule.errors.glide_') ? 'typeGlideInStart' : 'typeCode',
        };
        $message = match ($key) {
            'time.schedule.errors.glide_start_outside' => __($key, [
                'from' => $this->typeGlideInStart,
                'until' => $this->typeGlideInEnd,
            ]),
            'time.schedule.errors.glide_end_outside' => __($key, [
                'from' => $this->typeGlideOutStart,
                'until' => $this->typeGlideOutEnd,
            ]),
            'time.schedule.errors.glide_planned_too_long' => __($key, [
                'max' => WorkDurationFormatter::input($this->glideWindowMinutes()),
            ]),
            default => __($key),
        };
        $this->addError($field, $message);
    }

    private function glideFieldsBlank(): bool
    {
        foreach ([
            $this->typeGlideInStart,
            $this->typeGlideInEnd,
            $this->typeGlideBreakStart,
            $this->typeGlideBreakEnd,
            $this->typeGlideOutStart,
            $this->typeGlideOutEnd,
        ] as $value) {
            if (trim($value) !== '') {
                return false;
            }
        }

        return true;
    }

    private function followGlideHours(): void
    {
        if (! $this->typeGlide) {
            return;
        }

        $start = $this->clock($this->typeGlideInStart);
        $end = $this->clock($this->typeGlideOutEnd);
        if ($start !== null) {
            $this->typeStart = $start;
        }
        if ($end !== null) {
            $this->typeEnd = $end;
        }
    }

    private function clock(string $value): ?string
    {
        if (! preg_match('/^(\d{1,2}):(\d{2})$/', trim($value), $matches)) {
            return null;
        }

        $hour = (int) $matches[1];
        $minute = (int) $matches[2];
        if ($hour > 23 || $minute > 59) {
            return null;
        }

        return sprintf('%02d:%02d', $hour, $minute);
    }

    /**
     * Glijvensters zoals het venster ze zou bewaren (vergelijkbaar met
     * ShiftType::glideSnapshot()).
     *
     * @return array<string, ?string>
     */
    private function formGlide(): array
    {
        if (! $this->typeGlide) {
            return ShiftType::emptyGlide();
        }

        return [
            'glide_in_start' => $this->clock($this->typeGlideInStart),
            'glide_in_end' => $this->clock($this->typeGlideInEnd),
            'glide_break_start' => $this->clock($this->typeGlideBreakStart),
            'glide_break_end' => $this->clock($this->typeGlideBreakEnd),
            'glide_out_start' => $this->clock($this->typeGlideOutStart),
            'glide_out_end' => $this->clock($this->typeGlideOutEnd),
            'planned_minutes' => $this->formPlannedMinutes(),
        ];
    }

    /** Te presteren uren uit het veld; null als ze leeg of onleesbaar zijn. */
    private function formPlannedMinutes(): ?int
    {
        $minutes = WorkDurationFormatter::parseSigned($this->typePlannedHours);

        return $minutes !== null && $minutes > 0 ? $minutes : null;
    }

    /** Venster min pauze: de langste te presteren duur (voor de foutmelding). */
    private function glideWindowMinutes(): int
    {
        $start = $this->clock($this->typeGlideInStart);
        $end = $this->clock($this->typeGlideOutEnd);
        if ($start === null || $end === null) {
            return 0;
        }

        return max(0, ShiftType::timeToMinutes($end) - ShiftType::timeToMinutes($start) - (int) $this->typeBreak);
    }

    private function clearGlideFields(): void
    {
        $this->typeGlideInStart = '';
        $this->typeGlideInEnd = '';
        $this->typeGlideBreakStart = '';
        $this->typeGlideBreakEnd = '';
        $this->typeGlideOutStart = '';
        $this->typeGlideOutEnd = '';
        $this->typePlannedHours = '';
    }
}
