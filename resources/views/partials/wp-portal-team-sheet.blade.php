{{-- Maandblad teamrooster: layout van de desktop-afdruk, altijd liggend. --}}
<div
    class="wp-team-sheet"
    role="dialog"
    aria-modal="true"
    aria-label="{{ __('time.portal.team_schedule.sheet_button') }} · {{ $teamSheet->monthLabel }}"
    x-data="{ zoom: 1, legend: false }"
    x-on:keydown.escape.window="$wire.closeTeamSheet()"
>
    <div class="wp-team-sheet__rotor">
        <div class="wp-team-sheet__bar">
            <x-wp-portal-back wire:click="closeTeamSheet" />

            @if (count($teamSheet->locations) > 1)
                <select class="wp-select wp-team-sheet__location" wire:model.live="teamSheetLocationId" aria-label="{{ __('time.portal.team_schedule.location') }}">
                    @foreach ($teamSheet->locations as $location)
                        <option value="{{ $location['id'] }}">{{ $location['name'] }}</option>
                    @endforeach
                </select>
            @endif

            <nav class="wp-pagination" aria-label="{{ __('time.portal.team_schedule.month_nav') }}">
                <div class="wp-pagination__pages">
                    <button
                        type="button"
                        class="wp-pagination__control"
                        wire:click="previousTeamSheetMonth"
                        @disabled(! $teamSheet->canGoPrevious)
                        aria-label="{{ __('time.portal.team_schedule.previous_month') }}"
                    >‹</button>
                    <button type="button" class="wp-pagination__page is-active" wire:click="thisTeamSheetMonth">{{ $teamSheet->monthLabel }}</button>
                    <button
                        type="button"
                        class="wp-pagination__control"
                        wire:click="nextTeamSheetMonth"
                        @disabled(! $teamSheet->canGoNext)
                        aria-label="{{ __('time.portal.team_schedule.next_month') }}"
                    >›</button>
                </div>
            </nav>

            <div class="wp-cluster wp-cluster--tight wp-team-sheet__tools">
                <button type="button" class="btn btn--surface btn--sm" x-on:click="zoom = Math.max(1, zoom - 1)" x-bind:disabled="zoom === 1" aria-label="{{ __('time.portal.team_schedule.zoom_out') }}">−</button>
                <button type="button" class="btn btn--surface btn--sm" x-on:click="zoom = Math.min(3, zoom + 1)" x-bind:disabled="zoom === 3" aria-label="{{ __('time.portal.team_schedule.zoom_in') }}">+</button>
                <button type="button" class="btn btn--surface btn--sm" x-on:click="legend = ! legend" x-bind:aria-pressed="legend">{{ __('time.portal.team_schedule.legend') }}</button>
                @if ($teamSheetPdfUrl ?? null)
                    <a class="btn btn--surface btn--sm" href="{{ $teamSheetPdfUrl }}" target="_blank" rel="noopener">{{ __('time.portal.team_schedule.pdf_button') }}</a>
                @endif
            </div>
        </div>

        <div class="wp-team-sheet__legend" x-show="legend" x-cloak>
            <span class="wp-roster-print__legend-item">
                <span class="wp-roster-color-preview wp-team-sheet__absent" aria-hidden="true"></span>
                <strong>{{ __('time.portal.team_schedule.absent') }}</strong>
            </span>
            @foreach ($teamSheet->legend as $type)
                <span class="wp-roster-print__legend-item">
                    <span class="wp-roster-color-preview {{ $type['color'] !== 'none' ? 'wp-roster-cell--'.$type['color'] : '' }}" aria-hidden="true"></span>
                    <strong>{{ $type['code'] }}</strong>
                    @if ($type['hours'] !== '')
                        <span class="wp-muted">{{ $type['hours'] }}</span>
                    @endif
                </span>
            @endforeach
        </div>

        <div class="wp-team-sheet__scroll">
            @if ($teamSheet->rows === [])
                <p class="wp-muted wp-card-pad">{{ __('time.portal.team_schedule.sheet_empty') }}</p>
            @else
                <table class="wp-roster-print__table wp-team-sheet__table" x-bind:class="'wp-team-sheet__table--zoom-' + zoom">
                    <colgroup>
                        <col class="wp-roster-print__name-col">
                        @foreach ($teamSheet->dates as $date)
                            <col>
                        @endforeach
                    </colgroup>
                    <thead>
                        <tr>
                            <th>{{ $teamSheet->monthLabel }}</th>
                            @foreach ($teamSheet->dates as $index => $date)
                                <th @class(['wp-team-sheet__today' => $date === $teamSheet->today])>
                                    {{ $teamSheet->dayNumbers[$index] ?? '' }}
                                    <br>{{ $teamSheet->dayLabels[$index] ?? '' }}
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($teamSheet->rows as $row)
                            @if ($row['type'] === 'section')
                                <tr class="wp-roster-print__section" wire:key="team-sheet-section-{{ $loop->index }}">
                                    <td colspan="{{ count($teamSheet->dates) + 1 }}">{{ $row['label'] }}</td>
                                </tr>
                            @else
                                <tr wire:key="team-sheet-worker-{{ $row['worker_id'] }}">
                                    <th scope="row" @class(['wp-team-sheet__viewer' => $row['is_viewer']])>{{ $row['name'] }}</th>
                                    @foreach ($teamSheet->dates as $date)
                                        @php
                                            $cell = $teamSheet->cells[$row['worker_id'].':'.$date] ?? null;
                                        @endphp
                                        <td
                                            @class([
                                                'wp-roster-print__cell',
                                                'wp-roster-print__cell--multi' => $cell !== null && $cell['multi'],
                                                'wp-team-sheet__absent' => $cell !== null && $cell['absent'],
                                                'wp-roster-cell--'.($cell['color'] ?? 'none') => $cell !== null && ($cell['color'] ?? 'none') !== 'none',
                                            ])
                                            @if ($cell !== null && $cell['absent']) title="{{ __('time.portal.team_schedule.absent') }}" @endif
                                        >{{ $cell['display'] ?? '' }}</td>
                                    @endforeach
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
</div>
