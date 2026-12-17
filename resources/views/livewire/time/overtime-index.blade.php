<div class="wp-stack" data-manual-capture="time-overtime">
    <x-wp-page-head-title
        icon="time"
        :title="__('time.nav.overtime')"
        help-page="time.overtime"
        :subtitle="__('time.overtime.subtitle', ['year' => $year])"
    />

    @include('partials.wp-time-nav', ['alarmCount' => $alarmCount, 'showBalanceBatch' => true])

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
                        <th title="{{ __('time.overtime.today_help') }}">{{ __('time.overtime.today') }}</th>
                        <th title="{{ __('time.overtime.total_help') }}">{{ __('time.overtime.total') }}</th>
                        <th class="wp-overtime-table__gap" aria-hidden="true"></th>
                        <th title="{{ __('time.overtime.carry_help', ['year' => $year]) }}">{{ __('time.overtime.carry') }}</th>
                        @foreach ($monthLabels as $label)
                            <th>{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td @class(['wp-overtime-table__total', 'wp-overtime-table__negative' => $row['today'] !== null && $row['today'] < 0])>
                                @if ($row['today'] === null)
                                    {{-- Ijkpunt na vandaag: nog geen saldo van vandaag, niets om te openen. --}}
                                    —
                                @else
                                    <button type="button" class="wp-overtime-table__month" wire:click="openToday({{ $row['id'] }})" title="{{ __('time.overtime.until_today.open') }}">
                                        {{ \App\Support\Time\WorkDurationFormatter::signed($row['today']) }}
                                    </button>
                                @endif
                            </td>
                            <td @class(['wp-overtime-table__total', 'wp-overtime-table__negative' => $row['total'] < 0])>
                                {{ \App\Support\Time\WorkDurationFormatter::signed($row['total']) }}
                            </td>
                            <td class="wp-overtime-table__gap" aria-hidden="true"></td>
                            <td @class(['wp-overtime-table__negative' => $row['carry'] < 0])>
                                @if ($canManage && $row['checkpoint'])
                                    <button type="button" class="wp-overtime-table__month" wire:click="openBegin({{ $row['id'] }})" title="{{ __('time.overtime.begin.open') }}">
                                        {{ \App\Support\Time\WorkDurationFormatter::signed($row['carry']) }}
                                    </button>
                                @else
                                    {{ \App\Support\Time\WorkDurationFormatter::signed($row['carry']) }}
                                @endif
                                @if ($row['checkpoint'])
                                    {{-- Vanaf welke dag geteld wordt (laatste ijkpunt). --}}
                                    <span class="wp-overtime-table__since" title="{{ __('time.balance.reasons.'.$row['checkpoint']->reason->value) }}">
                                        {{ __('time.overtime.since', ['date' => $row['checkpoint']->effective_date->format($row['checkpoint']->effective_date->year === $year ? 'd-m' : 'd-m-Y')]) }}
                                    </span>
                                @endif
                            </td>
                            @foreach ($monthLabels as $month => $label)
                                <td @class(['wp-overtime-table__negative' => $row['months'][$month] < 0])>
                                    @if (isset($row['with_data'][$month]))
                                        <button type="button" class="wp-overtime-table__month" wire:click="openDays({{ $row['id'] }}, {{ $month }})" title="{{ __('time.overtime.days.open') }}">
                                            {{ \App\Support\Time\WorkDurationFormatter::signed($row['months'][$month]) }}
                                        </button>
                                    @else
                                        {{-- Geen gegevens in die maand: niets om te openen. --}}
                                        {{ \App\Support\Time\WorkDurationFormatter::signed($row['months'][$month]) }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif


    @if ($dayWorker && $dayOverview)
        <x-wp-modal closeMethod="closeDays">
            <div class="wp-card wp-card-pad wp-stack wp-modal-card wp-modal-card--wide">
                <div class="wp-modal-head">
                    <h2 class="wp-h2">{{ __('time.overtime.days.title', ['name' => $dayWorker->displayName(), 'month' => $dayMonthLabel]) }}</h2>
                    <x-wp-modal-close wire:click="closeDays" />
                </div>
                <p class="wp-muted">{{ __('time.overtime.days.help') }}</p>

                <div class="wp-overtime-table-wrap">
                    <table class="wp-overtime-table">
                        <thead>
                            <tr>
                                <th>{{ __('time.overtime.days.date') }}</th>
                                <th>{{ __('time.overtime.days.worked') }}</th>
                                <th>{{ __('time.overtime.days.planned') }}</th>
                                <th>{{ __('time.overtime.days.recup') }}</th>
                                <th>{{ __('time.overtime.days.net') }}</th>
                                <th>{{ __('time.overtime.days.balance') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>
                                    @if ($dayOverview['checkpoint'])
                                        {{ __('time.overtime.days.checkpoint', ['date' => $dayOverview['checkpoint']->effective_date->format('d-m'), 'reason' => __('time.balance.reasons.'.$dayOverview['checkpoint']->reason->value)]) }}
                                    @else
                                        {{ __('time.overtime.days.start') }}
                                    @endif
                                </td>
                                <td></td>
                                <td></td>
                                <td></td>
                                <td></td>
                                <td @class(['wp-overtime-table__total', 'wp-overtime-table__negative' => $dayOverview['start'] < 0])>
                                    {{ \App\Support\Time\WorkDurationFormatter::signed($dayOverview['start']) }}
                                </td>
                            </tr>
                            @forelse ($dayOverview['days'] as $day)
                                @include('partials.wp-overtime-breakdown-row', [
                                    'key' => 'overtime-day-'.$day['date'],
                                    'label' => \Carbon\Carbon::parse($day['date'])->locale(app()->getLocale())->translatedFormat('D d-m'),
                                    'note' => $day['future'] ? __('time.overtime.days.future') : null,
                                    'line' => $day,
                                ])
                            @empty
                                <tr>
                                    <td colspan="6">{{ __('time.overtime.days.empty') }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </x-wp-modal>
    @endif


    @if ($todayWorker && $todayOverview)
        <x-wp-modal closeMethod="closeToday">
            <div class="wp-card wp-card-pad wp-stack wp-modal-card wp-modal-card--wide">
                <div class="wp-modal-head">
                    <h2 class="wp-h2">{{ __('time.overtime.until_today.title', ['name' => $todayWorker->displayName()]) }}</h2>
                    <x-wp-modal-close wire:click="closeToday" />
                </div>
                <p class="wp-muted">{{ __('time.overtime.until_today.help') }}</p>
                <p class="wp-muted">{{ __('time.overtime.until_today.help_period') }}</p>
                <p class="wp-muted">{{ __('time.overtime.until_today.help_future') }}</p>

                <div class="wp-overtime-table-wrap">
                    <table class="wp-overtime-table">
                        <thead>
                            <tr>
                                <th>{{ __('time.overtime.until_today.period') }}</th>
                                <th>{{ __('time.overtime.days.worked') }}</th>
                                <th>{{ __('time.overtime.days.planned') }}</th>
                                <th>{{ __('time.overtime.days.recup') }}</th>
                                <th>{{ __('time.overtime.days.net') }}</th>
                                <th>{{ __('time.overtime.days.balance') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>
                                    @if ($todayOverview['checkpoint'])
                                        {{ __('time.overtime.days.checkpoint', ['date' => $todayOverview['checkpoint']->effective_date->format('d-m'), 'reason' => __('time.balance.reasons.'.$todayOverview['checkpoint']->reason->value)]) }}
                                    @else
                                        {{ __('time.overtime.until_today.start', ['year' => $year]) }}
                                    @endif
                                </td>
                                <td></td>
                                <td></td>
                                <td></td>
                                <td></td>
                                <td @class(['wp-overtime-table__total', 'wp-overtime-table__negative' => $todayOverview['start'] < 0])>
                                    {{ \App\Support\Time\WorkDurationFormatter::signed($todayOverview['start']) }}
                                </td>
                            </tr>
                            @foreach ($todayOverview['months'] as $monthLine)
                                @include('partials.wp-overtime-breakdown-row', [
                                    'key' => 'overtime-today-month-'.$monthLine['month'],
                                    'label' => \Carbon\Carbon::parse(sprintf('%04d-%02d-01', $year, $monthLine['month']))->locale(app()->getLocale())->translatedFormat('F'),
                                    'note' => null,
                                    'line' => $monthLine,
                                ])
                            @endforeach
                            @foreach ($todayOverview['days'] as $day)
                                @include('partials.wp-overtime-breakdown-row', [
                                    'key' => 'overtime-today-day-'.$day['date'],
                                    'label' => \Carbon\Carbon::parse($day['date'])->locale(app()->getLocale())->translatedFormat('D d-m'),
                                    'note' => null,
                                    'line' => $day,
                                ])
                            @endforeach
                            <tr>
                                <td class="wp-overtime-table__total">{{ __('time.overtime.today') }}</td>
                                <td></td>
                                <td></td>
                                <td></td>
                                <td></td>
                                <td @class(['wp-overtime-table__total', 'wp-overtime-table__negative' => $todayOverview['today'] < 0])>
                                    {{ \App\Support\Time\WorkDurationFormatter::signed($todayOverview['today']) }}
                                </td>
                            </tr>
                            {{-- Ter info: het verschil met de kolom Totaal. --}}
                            <tr class="wp-muted">
                                <td>{{ __('time.overtime.until_today.future') }}</td>
                                <td></td>
                                <td></td>
                                <td>{{ $todayOverview['future'] !== 0 ? \App\Support\Time\WorkDurationFormatter::signed($todayOverview['future']) : '' }}</td>
                                <td></td>
                                <td></td>
                            </tr>
                            <tr class="wp-muted">
                                <td>{{ __('time.overtime.until_today.total') }}</td>
                                <td></td>
                                <td></td>
                                <td></td>
                                <td></td>
                                <td @class(['wp-overtime-table__negative' => $todayOverview['total'] < 0])>
                                    {{ \App\Support\Time\WorkDurationFormatter::signed($todayOverview['total']) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </x-wp-modal>
    @endif

    @if ($beginRow && $beginRow['checkpoint'])
        <x-wp-modal closeMethod="closeBegin">
            <form wire:submit.prevent="saveBegin" class="wp-card wp-card-pad wp-stack wp-modal-card wp-modal-card--wide">
                <div class="wp-modal-head">
                    <h2 class="wp-h2">{{ __('time.overtime.begin.title', ['name' => $beginRow['name']]) }}</h2>
                    <x-wp-modal-close wire:click="closeBegin" />
                </div>
                <p class="wp-muted">{{ __('time.overtime.begin.help', ['date' => $beginRow['checkpoint']->effective_date->format('d-m-Y'), 'reason' => __('time.balance.reasons.'.$beginRow['checkpoint']->reason->value)]) }}</p>
                <div class="wp-field">
                    <label class="wp-label" for="begin-amount">{{ __('time.overtime.begin.amount') }}</label>
                    <input id="begin-amount" type="text" class="wp-input" wire:model="beginAmount" placeholder="0:00">
                    @error('beginAmount') <p class="wp-error">{{ $message }}</p> @enderror
                </div>
                <div class="wp-field">
                    <label class="wp-label" for="begin-description">{{ __('time.balance.description') }}</label>
                    <input id="begin-description" type="text" class="wp-input" maxlength="{{ $descriptionMax }}" wire:model="beginDescription">
                    @error('beginDescription') <p class="wp-error">{{ $message }}</p> @enderror
                </div>
                <div class="wp-cluster wp-cluster--wrap">
                    <button type="submit" class="btn btn--primary">{{ __('common.button.save') }}</button>
                    <button type="button" class="btn btn--ghost" wire:click="closeBegin">{{ __('common.button.cancel') }}</button>
                </div>
            </form>
        </x-wp-modal>
    @endif

    {{-- Popup ijkpunten per locatie; de knop staat in de Time-balk. Buiten de filterbalk: de filterstijlen mogen de velden van de popup niet raken. --}}
    <livewire:time.overtime-batch />
</div>
