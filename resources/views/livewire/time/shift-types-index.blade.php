<div class="wp-stack" data-manual-capture="time-shift-types">
    <div class="wp-page-head">
        <div class="wp-grow wp-stack-tight">
            <x-wp-page-head-title
                icon="time"
                :title="__('time.shift_types.title')"
                help-page="time.shift_types"
                :subtitle="__('time.shift_types.subtitle')"
            />
        </div>
        @if ($tab !== 'codes')
            @can('create', \App\Models\ShiftType::class)
                <button type="button" class="btn btn--primary" wire:click="openCreate">{{ __('time.schedule.types.add') }}</button>
            @endcan
        @endif
    </div>

    @include('partials.wp-time-nav', ['alarmCount' => $alarmCount])

    @can('viewAny', \App\Models\PayrollCode::class)
        <div class="wp-cluster wp-cluster--tight" role="tablist" aria-label="{{ __('time.payroll_codes.tabs_label') }}">
            <button type="button" role="tab" aria-selected="{{ $tab !== 'codes' ? 'true' : 'false' }}" wire:click="setTab('types')" @class(['btn btn--sm', $tab !== 'codes' ? 'btn--primary' : 'btn--surface'])>{{ __('time.payroll_codes.tab_types') }}</button>
            <button type="button" role="tab" aria-selected="{{ $tab === 'codes' ? 'true' : 'false' }}" wire:click="setTab('codes')" @class(['btn btn--sm', $tab === 'codes' ? 'btn--primary' : 'btn--surface'])>{{ __('time.payroll_codes.tab_codes') }}</button>
        </div>
    @endcan

    @if ($tab === 'codes')
        @can('viewAny', \App\Models\PayrollCode::class)
            <livewire:time.payroll-codes-panel />
        @endcan
    @else

    @can('create', \App\Models\ShiftType::class)
        <div class="wp-card wp-card-pad wp-stack-tight">
            <x-wp-tooltip :text="__('time.shift_types.include_unplanned_hint')" wrap class="wp-tooltip--block wp-tooltip--wide">
                <label class="wp-check wp-check--boxed">
                    <input type="checkbox" wire:model.live="includeUnplanned">
                    <span>{{ __('time.shift_types.include_unplanned') }}</span>
                </label>
            </x-wp-tooltip>
        </div>
    @endcan

    @if ($showLocations)
        <div class="wp-card wp-card-pad wp-cluster">
            <label class="wp-label" for="shift-type-location-filter">{{ __('time.shift_types.location_filter') }}</label>
            <select id="shift-type-location-filter" class="wp-select" wire:model.live="locationFilter">
                <option value="">{{ __('time.shift_types.location_filter_all') }}</option>
                @foreach ($locations as $location)
                    <option value="{{ $location->id }}">{{ $location->name }}</option>
                @endforeach
            </select>
        </div>
    @endif

    @if (session('time_flash'))
        <div class="wp-flash wp-flash--success">{{ session('time_flash') }}</div>
    @endif
    @if (session('time_warning'))
        <div class="wp-flash wp-flash--warning" role="status" data-wp-type-planned-notice>{{ session('time_warning') }}</div>
    @endif

    <div class="wp-card wp-card-pad wp-stack">
        <div class="wp-list wp-list--entity-rows">
            @forelse ($shiftTypes as $type)
                <div class="wp-issue-row" wire:key="shift-type-{{ $type->id }}">
                    <div class="wp-grow wp-cluster wp-cluster--tight">
                        @include('partials.wp-shift-type-summary', ['type' => $type])
                    </div>
                    @if ($showLocations && $type->kind->isWork())
                        <p class="wp-muted">
                            @if ($type->all_locations)
                                {{ __('time.shift_types.locations_all') }}
                            @elseif ($type->locationIds() === [])
                                {{ __('time.shift_types.locations_none') }}
                            @else
                                {{ collect($type->locationIds())->map(fn ($id) => $locationNames[$id] ?? '')->filter()->sort()->implode(', ') }}
                            @endif
                        </p>
                    @endif
                    @if ($type->default_payroll_code_id !== null && isset($payrollCodeLabels[(int) $type->default_payroll_code_id]))
                        <p class="wp-muted">{{ __('time.payroll_codes.default_short', ['code' => $payrollCodeLabels[(int) $type->default_payroll_code_id]]) }}</p>
                    @endif
                    <div class="wp-cluster wp-cluster--wrap">
                        <span class="wp-pill {{ $type->is_active ? 'wp-pill--done' : 'wp-pill--closed' }}">
                            {{ $type->is_active ? __('time.shift_types.status.active') : __('time.shift_types.status.inactive') }}
                        </span>
                        @can('update', $type)
                            <button type="button" class="btn btn--ghost btn--sm" wire:click="openEdit({{ $type->id }})">{{ __('common.button.edit') }}</button>
                            <button type="button" class="btn btn--ghost btn--sm" wire:click="toggleActive({{ $type->id }})">
                                {{ $type->is_active ? __('time.schedule.types.deactivate') : __('time.schedule.types.activate') }}
                            </button>
                        @endcan
                    </div>
                </div>
            @empty
                <p class="wp-muted">{{ __('time.shift_types.empty') }}</p>
            @endforelse
        </div>
    </div>
    @endif

    @if ($showModal && ! $showOrgConfirm)
        <x-wp-modal closeMethod="closeModal">
            <form wire:submit="save" class="wp-card wp-card-pad wp-stack wp-modal-card wp-modal-card--wide">
                <div class="wp-modal-head">
                    <h2 class="wp-h2">{{ $editingTypeId ? __('time.schedule.types.edit') : __('time.schedule.types.add') }}</h2>
                    <x-wp-modal-close wire:click="closeModal" />
                </div>
                <div class="wp-field">
                    <label class="wp-label" for="type-code">{{ __('time.schedule.types.code') }}</label>
                    <input id="type-code" class="wp-input" wire:model="typeCode" maxlength="8" @error('typeCode') aria-invalid="true" @enderror>
                    @error('typeCode') <p class="wp-error">{{ $message }}</p> @enderror
                </div>
                <div class="wp-field">
                    <label class="wp-label" for="type-label">{{ __('time.schedule.types.label') }}</label>
                    <input id="type-label" class="wp-input" wire:model="typeLabel" maxlength="80" @error('typeLabel') aria-invalid="true" @enderror>
                    @error('typeLabel') <p class="wp-error">{{ $message }}</p> @enderror
                </div>
                <div class="wp-field">
                    <label class="wp-label" for="type-kind">{{ __('time.schedule.types.kind') }}</label>
                    <select id="type-kind" class="wp-select" wire:model.live="typeKind" @error('typeKind') aria-invalid="true" @enderror>
                        @foreach ($kinds as $kind)
                            <option value="{{ $kind->value }}">{{ __('time.schedule.types.kinds.'.$kind->value) }}</option>
                        @endforeach
                    </select>
                    @error('typeKind') <p class="wp-error">{{ $message }}</p> @enderror
                </div>
                @can('viewAny', \App\Models\PayrollCode::class)
                    <div class="wp-field">
                        <label class="wp-label" for="type-default-payroll-code">{{ __('time.payroll_codes.default_label') }}</label>
                        <select id="type-default-payroll-code" class="wp-select" wire:model="typeDefaultPayrollCodeId" @error('typeDefaultPayrollCodeId') aria-invalid="true" @enderror>
                            <option value="">{{ __('time.payroll_codes.none') }}</option>
                            @foreach ($payrollCodes as $payrollCode)
                                <option value="{{ $payrollCode->id }}">{{ $payrollCode->displayLabel() }}</option>
                            @endforeach
                        </select>
                        <p class="wp-hint">{{ __('time.payroll_codes.default_hint') }}</p>
                        @error('typeDefaultPayrollCodeId') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                @endcan
                @if ($typeKind === \App\Enums\ShiftTypeKind::Work->value)
                @if ($showLocations)
                <div class="wp-field">
                    <span class="wp-label">{{ __('time.schedule.types.locations') }}</span>
                    @if ($canChooseAllLocations)
                        <label class="wp-check">
                            <input type="checkbox" wire:model.live="typeAllLocations">
                            {{ __('time.schedule.types.all_locations') }}
                        </label>
                    @endif
                    @if (! $typeAllLocations)
                        @foreach ($locations as $location)
                            <label class="wp-check" wire:key="type-location-{{ $location->id }}">
                                <input type="checkbox" value="{{ $location->id }}" wire:model="typeLocationIds">
                                {{ $location->name }}
                            </label>
                        @endforeach
                    @elseif (! $canChooseAllLocations)
                        <p class="wp-hint">{{ __('time.schedule.types.all_locations') }}</p>
                    @endif
                    <p class="wp-hint">{{ __('time.schedule.types.locations_hint') }}</p>
                    @error('typeLocationIds') <p class="wp-error">{{ $message }}</p> @enderror
                </div>
                @endif
                <div class="wp-half-hour-range">
                    <div class="wp-field">
                        <label class="wp-label" for="type-start">{{ __('time.schedule.types.start') }}</label>
                        <input id="type-start" class="wp-input wp-input--time" wire:model.blur="typeStart" placeholder="07:00" @error('typeStart') aria-invalid="true" @enderror>
                        @error('typeStart') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="wp-field">
                        <label class="wp-label" for="type-end">{{ __('time.schedule.types.end') }}</label>
                        <input id="type-end" class="wp-input wp-input--time" wire:model.blur="typeEnd" placeholder="15:00" @error('typeEnd') aria-invalid="true" @enderror>
                        @error('typeEnd') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="wp-field">
                    <label class="wp-label" for="type-break">{{ __('time.schedule.types.break') }}</label>
                    <input id="type-break" type="number" min="0" max="720" class="wp-input wp-input--time" wire:model.blur="typeBreak" @error('typeBreak') aria-invalid="true" @enderror>
                    @error('typeBreak') <p class="wp-error">{{ $message }}</p> @enderror
                </div>
                @if ($plannedHoursNotice)
                    <div class="wp-flash wp-flash--warning" role="status" data-wp-type-planned-notice>{{ $plannedHoursNotice }}</div>
                    <div class="wp-stack-tight" data-wp-type-apply-planned>
                        <label class="wp-check wp-check--boxed">
                            <input type="checkbox" wire:model.live="applyToPlanned">
                            <span>{{ __('time.schedule.types.apply_toggle') }}</span>
                        </label>
                        @if ($applyToPlanned)
                            <div class="wp-field">
                                <label class="wp-label" for="type-apply-from">{{ __('time.schedule.types.apply_from') }}</label>
                                <input id="type-apply-from" type="date" class="wp-input" min="{{ $applyMinDate }}" wire:model.live="applyFrom" @error('applyFrom') aria-invalid="true" @enderror>
                                @error('applyFrom') <p class="wp-error">{{ $message }}</p> @enderror
                            </div>
                            @if ($applyCount)
                                <p class="wp-hint" role="status" data-wp-type-apply-count>{{ $applyCount }}</p>
                            @endif
                            <p class="wp-hint">{{ __('time.schedule.types.apply_hint') }}</p>
                        @endif
                    </div>
                @endif
                <label class="wp-check wp-check--boxed">
                    <input type="checkbox" wire:model.live="typeGlide">
                    <span>{{ __('time.schedule.types.glide_toggle') }}</span>
                </label>
                @if ($typeGlide)
                <p class="wp-hint">{{ __('time.schedule.types.glide_hint') }}</p>
                <div class="wp-glide-rows" data-wp-type-glide-rows>
                    <div class="wp-glide-row" data-wp-type-planned-hours>
                        <label class="wp-label wp-glide-row__label" for="type-planned-hours">{{ __('time.schedule.types.planned_hours') }}</label>
                        <input id="type-planned-hours" class="wp-input wp-input--time" wire:model.blur="typePlannedHours" placeholder="7:36" required aria-describedby="type-planned-hours-hint" @error('typePlannedHours') aria-invalid="true" @enderror>
                        <p id="type-planned-hours-hint" class="wp-hint wp-glide-row__hint">{{ __('time.schedule.types.planned_hours_hint') }}</p>
                    </div>
                    @error('typePlannedHours') <p class="wp-error">{{ $message }}</p> @enderror
                    <div class="wp-glide-row">
                        <label class="wp-label wp-glide-row__label" for="type-glide-in-start">{{ __('time.schedule.types.glide_in') }}</label>
                        <input id="type-glide-in-start" class="wp-input wp-input--time" wire:model.blur="typeGlideInStart" placeholder="07:30" @error('typeGlideInStart') aria-invalid="true" @enderror>
                        <label class="wp-glide-row__sep" for="type-glide-in-end">{{ __('time.schedule.types.glide_until') }}</label>
                        <input id="type-glide-in-end" class="wp-input wp-input--time" wire:model="typeGlideInEnd" placeholder="09:00" @error('typeGlideInEnd') aria-invalid="true" @enderror>
                    </div>
                    @error('typeGlideInStart') <p class="wp-error">{{ $message }}</p> @enderror
                    @error('typeGlideInEnd') <p class="wp-error">{{ $message }}</p> @enderror
                    <div class="wp-glide-row">
                        <label class="wp-label wp-glide-row__label" for="type-glide-break-start">{{ __('time.schedule.types.glide_break') }}</label>
                        <input id="type-glide-break-start" class="wp-input wp-input--time" wire:model="typeGlideBreakStart" placeholder="11:30" @error('typeGlideBreakStart') aria-invalid="true" @enderror>
                        <label class="wp-glide-row__sep" for="type-glide-break-end">{{ __('time.schedule.types.glide_until') }}</label>
                        <input id="type-glide-break-end" class="wp-input wp-input--time" wire:model="typeGlideBreakEnd" placeholder="14:00" @error('typeGlideBreakEnd') aria-invalid="true" @enderror>
                    </div>
                    @error('typeGlideBreakStart') <p class="wp-error">{{ $message }}</p> @enderror
                    @error('typeGlideBreakEnd') <p class="wp-error">{{ $message }}</p> @enderror
                    <div class="wp-glide-row">
                        <label class="wp-label wp-glide-row__label" for="type-glide-out-start">{{ __('time.schedule.types.glide_out') }}</label>
                        <input id="type-glide-out-start" class="wp-input wp-input--time" wire:model="typeGlideOutStart" placeholder="16:00" @error('typeGlideOutStart') aria-invalid="true" @enderror>
                        <label class="wp-glide-row__sep" for="type-glide-out-end">{{ __('time.schedule.types.glide_until') }}</label>
                        <input id="type-glide-out-end" class="wp-input wp-input--time" wire:model.blur="typeGlideOutEnd" placeholder="18:00" @error('typeGlideOutEnd') aria-invalid="true" @enderror>
                    </div>
                    @error('typeGlideOutStart') <p class="wp-error">{{ $message }}</p> @enderror
                    @error('typeGlideOutEnd') <p class="wp-error">{{ $message }}</p> @enderror
                </div>
                @endif
                @endif
                @if (\App\Enums\ShiftTypeKind::tryFrom($typeKind)?->allowsReplacementPool())
                    <label class="wp-check wp-check--boxed">
                        <input type="checkbox" wire:model="typeReplacementPool">
                        <span>{{ __('time.schedule.types.replacement_pool') }}</span>
                    </label>
                    <p class="wp-hint">{{ __('time.schedule.types.replacement_pool_hint') }}</p>
                @endif
                <div class="wp-field">
                    <span class="wp-label" id="type-color-label">{{ __('time.schedule.types.color') }}</span>
                    <div class="wp-color-swatches" role="radiogroup" aria-labelledby="type-color-label">
                        @foreach ($colors as $color)
                            <label class="wp-color-swatch {{ $typeColor === $color->value ? 'is-selected' : '' }}">
                                <input
                                    type="radio"
                                    name="typeColor"
                                    value="{{ $color->value }}"
                                    wire:model.live="typeColor"
                                    class="wp-color-swatch__input"
                                >
                                <span class="wp-roster-color-preview {{ $color->value !== 'none' ? 'wp-roster-cell--'.$color->value : '' }}" aria-hidden="true"></span>
                                <span class="wp-color-swatch__label">{{ __('time.schedule.types.colors.'.$color->value) }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                @php
                    // Velden die hun eigen foutmelding tonen; enkel wat overblijft komt onderaan.
                    $fieldErrorKeys = ['typeCode', 'typeLabel', 'typeKind'];
                    if (auth()->user()?->can('viewAny', \App\Models\PayrollCode::class)) {
                        $fieldErrorKeys[] = 'typeDefaultPayrollCodeId';
                    }
                    if ($typeKind === \App\Enums\ShiftTypeKind::Work->value) {
                        array_push($fieldErrorKeys, 'typeStart', 'typeEnd', 'typeBreak');
                        if ($showLocations) {
                            $fieldErrorKeys[] = 'typeLocationIds';
                        }
                        if ($plannedHoursNotice && $applyToPlanned) {
                            $fieldErrorKeys[] = 'applyFrom';
                        }
                        if ($typeGlide) {
                            array_push($fieldErrorKeys, 'typePlannedHours', 'typeGlideInStart', 'typeGlideInEnd', 'typeGlideBreakStart', 'typeGlideBreakEnd', 'typeGlideOutStart', 'typeGlideOutEnd');
                        }
                    }
                    $otherError = collect($errors->getMessages())->except($fieldErrorKeys)->flatten()->first();
                @endphp
                @if ($otherError)
                    <div class="wp-flash wp-flash--warning" role="alert">{{ $otherError }}</div>
                @endif
                @if ($errors->any())
                    <span hidden wire:key="type-errors-{{ md5(json_encode($errors->getMessages())) }}" x-init="($el.closest('form').querySelector('[aria-invalid=true]') ?? $el.closest('form').querySelector('[role=alert]'))?.scrollIntoView({ block: 'center' })"></span>
                @endif
                <div class="wp-cluster">
                    <button type="button" class="btn btn--surface" wire:click="closeModal">{{ __('common.button.cancel') }}</button>
                    <button type="submit" class="btn btn--primary">{{ __('common.button.save') }}</button>
                </div>
            </form>
        </x-wp-modal>
    @endif

    @if ($showOrgConfirm)
        <x-wp-modal closeMethod="dismissOrgConfirm">
            <div class="wp-card wp-card-pad wp-stack wp-modal-card wp-modal-card--wide" role="alertdialog" aria-labelledby="shift-type-org-confirm-title">
                <div class="wp-modal-head">
                    <h2 id="shift-type-org-confirm-title" class="wp-section-title">
                        {{ $showLocations && $typeKind === \App\Enums\ShiftTypeKind::Work->value && ! $typeAllLocations ? __('time.schedule.types.locations_confirm_title') : __('time.schedule.types.org_confirm_title') }}
                    </h2>
                    <x-wp-modal-close wire:click="dismissOrgConfirm" />
                </div>
                <div class="wp-modal-body">
                    @if ($shareWithCode !== null)
                        <div class="wp-flash wp-flash--warning">{{ __('time.schedule.types.share_confirm_body', ['code' => $shareWithCode]) }}</div>
                    @elseif ($showLocations && $typeKind === \App\Enums\ShiftTypeKind::Work->value && ! $typeAllLocations)
                        <div class="wp-flash wp-flash--warning">{{ __('time.schedule.types.locations_confirm_body', ['locations' => collect($typeLocationIds)->map(fn ($id) => $locationNames[(int) $id] ?? '')->filter()->sort()->implode(', ')]) }}</div>
                    @else
                        <div class="wp-flash wp-flash--warning">{{ __('time.schedule.types.org_confirm_body') }}</div>
                    @endif
                    @if ($plannedHoursNotice)
                        @if ($applyToPlanned && $applyCount)
                            <div class="wp-flash wp-flash--warning" data-wp-type-apply-count>{{ $applyCount }}</div>
                        @else
                            <div class="wp-flash wp-flash--warning" data-wp-type-planned-notice>{{ $plannedHoursNotice }}</div>
                        @endif
                    @endif
                </div>
                <div class="wp-modal-foot wp-row wp-row--gap-sm">
                    <button type="button" class="btn btn--ghost" wire:click="dismissOrgConfirm">{{ __('common.button.cancel') }}</button>
                    <button type="button" class="btn btn--primary" wire:click="confirmSave">{{ __('time.schedule.types.org_confirm_submit') }}</button>
                </div>
            </div>
        </x-wp-modal>
    @endif
</div>
