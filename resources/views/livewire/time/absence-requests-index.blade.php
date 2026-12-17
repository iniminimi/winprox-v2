<div class="wp-stack" data-manual-capture="time-absence-requests">
    <div class="wp-page-head">
        <div class="wp-grow wp-stack-tight">
            <x-wp-page-head-title
                icon="absence"
                :title="__('time.absence.title')"
                help-page="time.absence_requests"
                :subtitle="__('time.absence.subtitle')"
            />
        </div>
    </div>

    @include('partials.wp-time-nav', ['alarmCount' => $alarmCount, 'pendingAbsenceCount' => $pendingCount])

    @if (session('time_flash'))
        <div class="wp-flash wp-flash--success">{{ session('time_flash') }}</div>
    @endif

    <div class="wp-card wp-filter-panel wp-time-shifts-toolbar">
        <div class="wp-filter-form wp-time-shifts-toolbar__form">
            <div class="wp-time-shifts-toolbar__top">
                <div class="wp-filter-cell">
                    <label class="wp-filter-inline-label" for="absence-from">{{ __('time.filters.from') }}</label>
                    <input id="absence-from" type="date" class="wp-input" wire:model="from">
                </div>
                <div class="wp-filter-cell">
                    <label class="wp-filter-inline-label" for="absence-to">{{ __('time.filters.to') }}</label>
                    <input id="absence-to" type="date" class="wp-input" wire:model="to">
                </div>
                <div class="wp-filter-form__actions">
                    <button type="button" class="btn btn--primary btn--sm" wire:click="applyFilters">{{ __('time.filters.apply') }}</button>
                </div>
            </div>
            <div class="wp-time-shifts-toolbar__choices">
                <div class="wp-filter-cell">
                    <label class="wp-filter-inline-label" for="absence-team">{{ __('time.filters.team') }}</label>
                    <select id="absence-team" class="wp-select" wire:model="teamFilter">
                        <option value="">{{ __('time.filters.all_teams') }}</option>
                        @foreach ($teams as $team)
                            <option value="{{ $team->id }}">{{ $team->localizedName() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="wp-filter-cell">
                    <label class="wp-filter-inline-label" for="absence-worker">{{ __('time.filters.worker') }}</label>
                    <select id="absence-worker" class="wp-select" wire:model="workerFilter">
                        <option value="">{{ __('time.filters.all_workers') }}</option>
                        @foreach ($workers as $worker)
                            <option value="{{ $worker->id }}">{{ $worker->displayName() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="wp-filter-cell">
                    <label class="wp-filter-inline-label" for="absence-clock-point">{{ __('time.filters.clock_point') }}</label>
                    <select id="absence-clock-point" class="wp-select" wire:model="clockPointFilter">
                        <option value="">{{ __('time.filters.all_clock_points') }}</option>
                        @foreach ($clockPoints as $clockPoint)
                            <option value="{{ $clockPoint->id }}">{{ $clockPoint->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div>

    <p class="wp-muted">{{ __('time.absence.photos_kept') }}</p>

    @if ($photosFilter === 'expiring')
        <div class="wp-cluster wp-cluster--tight">
            <p class="wp-muted">{{ __('time.absence.photos_expiring_note') }}</p>
            <button type="button" class="btn btn--surface btn--sm" wire:click="clearPhotosFilter">
                {{ __('time.absence.photos_show_all') }}
            </button>
        </div>
    @endif

    <div class="wp-cluster wp-cluster--tight" role="tablist" aria-label="{{ __('time.absence.status_filters') }}">
        @php
            $statusFilters = [
                '' => __('time.absence.status_all'),
                \App\Enums\AbsenceRequestStatus::Pending->value => __('time.absence.status.pending'),
                \App\Enums\AbsenceRequestStatus::Approved->value => __('time.absence.status.approved'),
                \App\Enums\AbsenceRequestStatus::Rejected->value => __('time.absence.status.rejected'),
                \App\Enums\AbsenceRequestStatus::Cancelled->value => __('time.absence.status.cancelled'),
            ];
        @endphp
        @foreach ($statusFilters as $value => $label)
            <button
                type="button"
                @class(['btn', 'btn--sm', ($statusFilter ?? '') === $value ? 'btn--primary' : 'btn--surface'])
                wire:click="setStatusFilter(@js($value))"
            >{{ $label }}</button>
        @endforeach
        <button
            type="button"
            @class(['btn', 'btn--sm', $photosFilter === 'with' ? 'btn--primary' : 'btn--surface'])
            wire:click="toggleWithPhoto"
        >{{ __('time.absence.photos_with') }}</button>
    </div>

    <div class="wp-card wp-card-pad wp-stack">
        <div class="wp-list wp-list--entity-rows">
            @forelse ($requests as $request)
                <div class="wp-issue-row" wire:key="absence-request-{{ $request->id }}">
                    <div class="wp-grow wp-stack-tight">
                        <p class="wp-issue-card-title">
                            <strong>{{ $request->worker?->displayName() }}</strong>
                            · @if ($request->shiftType)
                                {{ $request->shiftType->code }} ({{ $request->shiftType->label }})
                            @else
                                {{ __('time.schedule.types.kinds.'.$request->kind->value) }}
                            @endif
                        </p>
                        <p class="wp-issue-card-meta">
                            {{ $request->date_from->format('d-m-Y') }}
                            @if ($request->date_from->toDateString() !== $request->date_to->toDateString())
                                – {{ $request->date_to->format('d-m-Y') }}
                            @endif
                            @if ($request->description)
                                · {{ $request->description }}
                            @endif
                            @if ($request->decidedBy && $request->status === \App\Enums\AbsenceRequestStatus::Approved)
                                · {{ __('time.absence.decided_by_approved', ['name' => $request->decidedBy->name]) }}
                            @elseif ($request->decidedBy && $request->status === \App\Enums\AbsenceRequestStatus::Rejected)
                                · {{ __('time.absence.decided_by_rejected', ['name' => $request->decidedBy->name]) }}
                            @endif
                        </p>
                        @include('partials.wp-absence-photo-thumbs', ['photos' => $request->photos])
                    </div>
                    <div class="wp-cluster wp-cluster--wrap">
                        <span @class([
                            'wp-pill',
                            'wp-pill--progress' => $request->status === \App\Enums\AbsenceRequestStatus::Pending,
                            'wp-pill--done' => $request->status === \App\Enums\AbsenceRequestStatus::Approved,
                            'wp-pill--closed' => $request->status !== \App\Enums\AbsenceRequestStatus::Pending
                                && $request->status !== \App\Enums\AbsenceRequestStatus::Approved,
                        ])>
                            {{ __('time.absence.status.'.$request->status->value) }}
                        </span>
                        @if ($request->status->isPending())
                            @can('decide', $request)
                                <button type="button" class="btn btn--ghost btn--sm" wire:click="openDecide({{ $request->id }})">
                                    {{ __('time.absence.decide') }}
                                </button>
                            @endcan
                        @endif
                    </div>
                </div>
            @empty
                <p class="wp-muted">{{ __('time.absence.empty') }}</p>
            @endforelse
        </div>

    </div>

    @if ($deciding instanceof \App\Models\AbsenceRequest)
        <x-wp-modal closeMethod="closeDecide">
            <form wire:submit.prevent class="wp-card wp-card-pad wp-stack wp-modal-card wp-modal-card--wide">
                <div class="wp-modal-head">
                    <h2 class="wp-h2">{{ __('time.absence.decide_title') }}</h2>
                    <x-wp-modal-close wire:click="closeDecide" />
                </div>
                <p>
                    <strong>{{ $deciding->worker?->displayName() }}</strong>
                    · @if ($deciding->shiftType)
                        {{ $deciding->shiftType->code }} ({{ $deciding->shiftType->label }})
                    @else
                        {{ __('time.schedule.types.kinds.'.$deciding->kind->value) }}
                    @endif
                    · {{ $deciding->date_from->format('d-m-Y') }}
                    @if ($deciding->date_from->toDateString() !== $deciding->date_to->toDateString())
                        – {{ $deciding->date_to->format('d-m-Y') }}
                    @endif
                </p>
                @if ($deciding->description)
                    <p>{{ $deciding->description }}</p>
                @endif
                @include('partials.wp-absence-photo-thumbs', ['photos' => $deciding->photos])
                @if ((int) round(((float) $deciding->day_portion) * 2) === 1)
                    <p>{{ __('time.leave_balance.half_day') }}</p>
                @endif

                @foreach ($leaveBalances as $leaveBalance)
                    <div class="wp-stack-tight">
                        <h3 class="wp-section-title">{{ __('time.leave_balance.year', ['year' => $leaveBalance['year']]) }}</h3>
                        @if ($leaveBalance['balance']->entitlementHalves === null)
                            <p class="wp-muted">{{ __('time.leave_balance.unset', ['year' => $leaveBalance['year']]) }}</p>
                        @else
                            <ul class="wp-list">
                                <li>{{ __('time.leave_balance.entitlement') }}: {{ \App\Data\Time\LeaveBalance::formatHalves($leaveBalance['balance']->entitlementHalves) }}</li>
                                <li>{{ __('time.leave_balance.approved') }}: {{ \App\Data\Time\LeaveBalance::formatHalves($leaveBalance['balance']->approvedHalves) }}</li>
                                <li>{{ __('time.leave_balance.planned') }}: {{ \App\Data\Time\LeaveBalance::formatHalves($leaveBalance['balance']->plannedHalves) }}</li>
                                <li>{{ __('time.leave_balance.remaining') }}: {{ \App\Data\Time\LeaveBalance::formatHalves((int) $leaveBalance['balance']->remainingHalves()) }}</li>
                                <li>{{ __('time.leave_balance.request_days') }}: {{ \App\Data\Time\LeaveBalance::formatHalves($leaveBalance['request_halves']) }}</li>
                            </ul>
                            @if ($leaveBalance['balance']->remainingHalves() < 0)
                                <p class="wp-flash wp-flash--danger">{{ __('time.leave_balance.shortfall', ['days' => \App\Data\Time\LeaveBalance::formatHalves((int) $leaveBalance['balance']->remainingHalves())]) }}</p>
                            @endif
                        @endif
                    </div>
                @endforeach

                <div class="wp-stack-tight">
                    <h3 class="wp-section-title">{{ __('time.absence.conflicts_title') }}</h3>
                    @if ($conflicts->isEmpty())
                        <p class="wp-muted">{{ __('time.absence.conflicts_empty') }}</p>
                    @else
                        <ul class="wp-list">
                            @foreach ($conflicts as $shift)
                                <li>
                                    {{ $shift->work_date->format('d-m-Y') }}
                                    · {{ $shift->displayValue() }}
                                    @if ($shift->start_time && $shift->end_time)
                                        · {{ $shift->start_time }}–{{ $shift->end_time }}
                                    @endif
                                    · {{ __('time.absence.roster_status.'.$shift->status->value) }}
                                </li>
                            @endforeach
                        </ul>
                        <p class="wp-muted">{{ __('time.absence.conflicts_help') }}</p>
                    @endif
                </div>

                <div class="wp-field">
                    <label class="wp-label" for="decision-payroll-code">
                        {{ __('time.payroll_codes.picker_label') }}@if ($decisionCodeRequired) *@endif
                    </label>
                    @if ($decisionCodes === [])
                        <p class="wp-muted">
                            {{ __('time.payroll_codes.decide_no_codes', ['kind' => __('time.schedule.types.kinds.'.$deciding->kind->value)]) }}
                            <a href="{{ route('time.shift-types.index', ['tab' => 'codes']) }}">{{ __('time.payroll_codes.tab_codes') }}</a>
                        </p>
                    @else
                        <select
                            id="decision-payroll-code"
                            class="wp-select @if ($decisionCodeRequired && $decisionPayrollCodeId === '') wp-select--warning @endif"
                            wire:model.live="decisionPayrollCodeId"
                        >
                            <option value="">{{ __('time.payroll_codes.none') }}</option>
                            @foreach ($decisionCodes as $code)
                                <option value="{{ $code->id }}">
                                    {{ $code->displayLabel() }}@if ((int) $code->id === $decisionDefaultCodeId) ({{ __('time.payroll_codes.default_label') }})@endif
                                </option>
                            @endforeach
                        </select>
                        @if ($decisionCodeRequired)
                            <p class="wp-muted">{{ __('time.payroll_codes.decide_required_hint') }}</p>
                        @endif
                    @endif
                    @error('decisionPayrollCodeId') <p class="wp-error">{{ $message }}</p> @enderror
                </div>

                <div class="wp-field" x-data="{ n: 0, max: {{ $reasonMax }} }">
                    <label class="wp-label" for="decision-reason">{{ __('time.absence.decision_reason') }}</label>
                    <p class="wp-muted">{{ __('time.absence.decision_reason_help') }}</p>
                    <textarea
                        id="decision-reason"
                        class="wp-textarea"
                        rows="3"
                        maxlength="{{ $reasonMax }}"
                        wire:model="decisionReason"
                        x-on:input="n = $el.value.length"
                    ></textarea>
                    @error('decisionReason') <p class="wp-error">{{ $message }}</p> @enderror
                </div>

                <div class="wp-cluster wp-cluster--wrap">
                    <button type="button" class="btn btn--primary" wire:click="approve">{{ __('time.absence.approve') }}</button>
                    <button type="button" class="btn btn--ghost" wire:click="reject">{{ __('time.absence.reject') }}</button>
                    <button type="button" class="btn btn--ghost" wire:click="closeDecide">{{ __('common.button.cancel') }}</button>
                </div>
            </form>
        </x-wp-modal>
    @endif
</div>
