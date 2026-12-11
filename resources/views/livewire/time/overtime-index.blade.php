<div class="wp-stack" data-manual-capture="time-overtime">
    <x-wp-page-head-title
        icon="time"
        :title="__('time.nav.overtime')"
        help-page="time.overtime"
        :subtitle="__('time.overtime.subtitle', ['year' => $year])"
    />

    @include('partials.wp-time-nav', ['alarmCount' => $alarmCount])

    <div class="wp-card wp-filter-panel wp-overtime-toolbar">
        <div class="wp-filter-form wp-overtime-toolbar__form">
            <div class="wp-filter-cell">
                <label class="wp-filter-inline-label" for="overtime-team">{{ __('time.filters.team') }}</label>
                <select id="overtime-team" class="wp-select" wire:model="teamFilter">
                    <option value="">{{ __('time.filters.all_teams') }}</option>
                    @foreach ($teams as $team)
                        <option value="{{ $team->id }}">{{ $team->localizedName() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="wp-filter-cell">
                <label class="wp-filter-inline-label" for="overtime-clock-point">{{ __('time.filters.clock_point') }}</label>
                <select id="overtime-clock-point" class="wp-select" wire:model="clockPointFilter">
                    <option value="">{{ __('time.filters.all_clock_points') }}</option>
                    @foreach ($clockPoints as $clockPoint)
                        <option value="{{ $clockPoint->id }}">{{ $clockPoint->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="wp-filter-form__actions">
                <button type="button" class="btn btn--primary btn--sm" wire:click="applyFilters">{{ __('time.filters.apply') }}</button>
            </div>
        </div>
    </div>

    {{-- Buiten de filterbalk: de filterstijlen mogen de velden van de popup niet raken. --}}
    <livewire:time.overtime-batch />

    @if ($rows === [])
        <div class="wp-card wp-card-pad">
            <p class="wp-muted">{{ __('time.overtime.empty') }}</p>
        </div>
    @else
        <div class="wp-card wp-overtime-table-wrap">
            <table class="wp-overtime-table">
                <thead>
                    <tr>
                        <th>{{ __('time.overtime.worker') }}</th>
                        <th>{{ __('time.overtime.total') }}</th>
                        <th class="wp-overtime-table__gap" aria-hidden="true"></th>
                        <th title="{{ __('time.overtime.carry_help', ['year' => $year]) }}">{{ __('time.overtime.carry') }}</th>
                        @foreach ($monthLabels as $label)
                            <th>{{ $label }}</th>
                        @endforeach
                        @if ($canManage)
                            <th>{{ __('time.balance.column') }}</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td @class(['wp-overtime-table__total', 'wp-overtime-table__negative' => $row['total'] < 0])>
                                {{ \App\Support\Time\WorkDurationFormatter::signed($row['total']) }}
                            </td>
                            <td class="wp-overtime-table__gap" aria-hidden="true"></td>
                            <td @class(['wp-overtime-table__negative' => $row['carry'] < 0])>
                                {{ \App\Support\Time\WorkDurationFormatter::signed($row['carry']) }}
                            </td>
                            @foreach ($monthLabels as $month => $label)
                                <td @class(['wp-overtime-table__negative' => $row['months'][$month] < 0])>
                                    {{ \App\Support\Time\WorkDurationFormatter::signed($row['months'][$month]) }}
                                </td>
                            @endforeach
                            @if ($canManage)
                                <td>
                                    <button type="button" class="btn btn--ghost btn--sm" wire:click="openBalance({{ $row['id'] }})">
                                        @if ($row['checkpoint'])
                                            {{ __('time.balance.since', ['date' => $row['checkpoint']->effective_date->format('d-m-Y')]) }}
                                        @else
                                            {{ __('time.balance.set') }}
                                        @endif
                                    </button>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($balanceWorker)
        <x-wp-modal closeMethod="closeBalance">
            <form wire:submit.prevent="saveBalance" class="wp-card wp-card-pad wp-stack wp-modal-card">
                <div class="wp-modal-head">
                    <h2 class="wp-h2">{{ __('time.balance.title', ['name' => $balanceWorker->displayName()]) }}</h2>
                    <x-wp-modal-close wire:click="closeBalance" />
                </div>
                <p class="wp-muted">{{ __('time.balance.help') }}</p>

                <div class="wp-field">
                    <label class="wp-label" for="balance-reason">{{ __('time.balance.reason') }}</label>
                    <select id="balance-reason" class="wp-select" wire:model="balanceReason">
                        @foreach ($reasons as $reason)
                            <option value="{{ $reason->value }}">{{ __('time.balance.reasons.'.$reason->value) }}</option>
                        @endforeach
                    </select>
                    @error('balanceReason') <p class="wp-error">{{ $message }}</p> @enderror
                </div>
                <div class="wp-field">
                    <label class="wp-label" for="balance-date">{{ __('time.balance.date') }}</label>
                    <p class="wp-muted">{{ __('time.balance.date_help') }}</p>
                    <input id="balance-date" type="date" class="wp-input" wire:model="balanceDate">
                    @error('balanceDate') <p class="wp-error">{{ $message }}</p> @enderror
                </div>
                <div class="wp-field">
                    <label class="wp-label" for="balance-amount">{{ __('time.balance.amount') }}</label>
                    <p class="wp-muted">{{ __('time.balance.amount_help') }}</p>
                    <input id="balance-amount" type="text" inputmode="text" class="wp-input" wire:model="balanceAmount" placeholder="0:00">
                    @error('balanceAmount') <p class="wp-error">{{ $message }}</p> @enderror
                </div>
                <div class="wp-field">
                    <label class="wp-label" for="balance-description">{{ __('time.balance.description') }}</label>
                    <input id="balance-description" type="text" class="wp-input" maxlength="{{ $descriptionMax }}" wire:model="balanceDescription">
                    @error('balanceDescription') <p class="wp-error">{{ $message }}</p> @enderror
                </div>
                <div class="wp-cluster wp-cluster--wrap">
                    <button type="submit" class="btn btn--primary">{{ __('common.button.save') }}</button>
                    <button type="button" class="btn btn--ghost" wire:click="closeBalance">{{ __('common.button.cancel') }}</button>
                </div>

                <div class="wp-stack-tight">
                    <h3 class="wp-section-title">{{ __('time.balance.history') }}</h3>
                    @if ($checkpoints->isEmpty())
                        <p class="wp-muted">{{ __('time.balance.history_empty') }}</p>
                    @else
                        <ul class="wp-list">
                            @foreach ($checkpoints as $checkpoint)
                                <li wire:key="balance-checkpoint-{{ $checkpoint->id }}">
                                    <strong>{{ $checkpoint->effective_date->format('d-m-Y') }}</strong>
                                    · {{ __('time.balance.reasons.'.$checkpoint->reason->value) }}
                                    · {{ \App\Support\Time\WorkDurationFormatter::signed($checkpoint->balance_minutes) }}
                                    @if ($checkpoint->calculated_minutes !== null)
                                        <span class="wp-muted">({{ __('time.balance.was', ['amount' => \App\Support\Time\WorkDurationFormatter::signed($checkpoint->calculated_minutes)]) }})</span>
                                    @endif
                                    @if ($checkpoint->description)
                                        · {{ $checkpoint->description }}
                                    @endif
                                    @if ($checkpoint->createdBy)
                                        <span class="wp-muted">· {{ $checkpoint->createdBy->name }}</span>
                                    @endif
                                    <button type="button" class="btn btn--ghost btn--sm" wire:click="deleteBalance({{ $checkpoint->id }})" wire:confirm="{{ __('time.balance.delete_confirm') }}">{{ __('common.button.delete') }}</button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </form>
        </x-wp-modal>
    @endif
</div>
