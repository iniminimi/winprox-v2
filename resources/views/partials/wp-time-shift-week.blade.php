@if ($grid === null)
    <div class="wp-card wp-card-pad"><p class="wp-muted">{{ __('time.shifts.week.pick_worker') }}</p></div>
@else
    @php
        $weekLabel = $grid['isCurrentWeek']
            ? __('time.schedule.week_current', ['number' => $grid['weekNumber']])
            : __('time.schedule.week_numbered', ['number' => $grid['weekNumber']]);
    @endphp
    <div class="wp-card wp-time-week" wire:key="shift-week-{{ $grid['weekStart'] }}">
        <div class="wp-time-week__bar">
            <nav class="wp-pagination" aria-label="{{ __('time.schedule.week') }}">
                <div class="wp-pagination__pages">
                    <button type="button" class="wp-pagination__control" wire:click="previousWeek" aria-label="{{ __('time.schedule.prev_week') }}"><x-wp-icon name="chevron-left" class="wp-icon wp-icon--sm" /></button>
                    <button type="button" class="wp-pagination__page wp-pagination__page--action is-active" wire:click="thisWeek" aria-label="{{ __('time.schedule.this_week') }}">{{ $weekLabel }}</button>
                    <button type="button" class="wp-pagination__control" wire:click="nextWeek" aria-label="{{ __('time.schedule.next_week') }}"><x-wp-icon name="chevron-right" class="wp-icon wp-icon--sm" /></button>
                </div>
            </nav>
            @unless ($grid['isCurrentWeek'])
                <button type="button" class="btn btn--sm btn--surface" wire:click="thisWeek">{{ __('time.schedule.today') }}</button>
            @endunless
            <p class="wp-time-week__total wp-tabular">{{ __('time.shifts.week.week_total', ['duration' => \App\Support\Time\WorkDurationFormatter::format($grid['workedMinutes'])]) }}</p>
        </div>

        <div class="wp-time-week__scroll" x-data x-init="$el.scrollTop = ($el.querySelector('[data-hour=\'{{ $grid['firstHour'] }}\']')?.offsetTop ?? 0) - ($el.querySelector('.wp-time-week__head')?.offsetHeight ?? 0)">
            <div class="wp-time-week__grid" style="--wp-tw-days: {{ count($grid['days']) }};">
                <div class="wp-time-week__corner"></div>
                @foreach ($grid['days'] as $day)
                    @php
                        $date = \Carbon\Carbon::parse($day['date']);
                    @endphp
                    <div @class(['wp-time-week__head', 'is-today' => $day['isToday']])>
                        <span class="wp-time-week__weekday">{{ $date->translatedFormat('D') }} {{ $date->format('d-m') }}</span>
                        <span class="wp-time-week__meta">
                            @if ($day['workedMinutes'] > 0)
                                <span class="wp-time-week__day-total wp-tabular">{{ \App\Support\Time\WorkDurationFormatter::format($day['workedMinutes']) }}</span>
                            @elseif ($day['allDayPlanned'] === [])
                                <span class="wp-time-week__day-total">–</span>
                            @endif
                            @foreach ($day['allDayPlanned'] as $label)
                                <span class="wp-time-week__all-day">{{ $label }}</span>
                            @endforeach
                        </span>
                    </div>
                @endforeach

                <div class="wp-time-week__hours" aria-hidden="true">
                    @for ($hour = 0; $hour < 24; $hour++)
                        <span class="wp-time-week__hour" data-hour="{{ $hour }}">{{ str_pad((string) $hour, 2, '0', STR_PAD_LEFT) }}</span>
                    @endfor
                </div>
                @foreach ($grid['days'] as $day)
                    <div @class(['wp-time-week__day', 'is-today' => $day['isToday']])>
                        @foreach ($day['planned'] as $planned)
                            <div class="wp-time-week__planned" style="--wp-tw-top: {{ $planned['topPct'] }}%; --wp-tw-height: {{ $planned['heightPct'] }}%;" title="{{ __('time.shifts.planned_label') }}: {{ $planned['label'] }}">
                                <span class="wp-time-week__planned-label">{{ $planned['label'] }}</span>
                            </div>
                        @endforeach
                        @foreach ($day['blocks'] as $block)
                            @php
                                $endLabel = $block['end'] ?? __('time.shifts.week.now');
                                $range = $block['start'].' – '.$endLabel;
                                $workedLabel = \App\Support\Time\WorkDurationFormatter::format($block['workedMinutes']);
                                $breakLabel = \App\Support\Time\WorkDurationFormatter::format((int) ($block['breakMinutes'] ?? 0));
                                $canCorrect = ! $block['open'] && (auth()->user()?->can('correct', $block['shift']) ?? false);
                                $clickable = $block['open'] || $canCorrect;
                                $titleParts = [
                                    __('time.shifts.punch_in', ['time' => $block['start']]),
                                    $block['place'] ?? '',
                                    __('time.shifts.punch_out', ['time' => $endLabel]),
                                    $block['outPlace'] ?? ($block['place'] ?? ''),
                                    __('time.shifts.worked', ['duration' => $workedLabel]),
                                    __('time.shifts.break_minutes', ['duration' => $breakLabel]),
                                    $block['statusLabel'] ?? '',
                                ];
                            @endphp
                            <button
                                type="button"
                                @class(['wp-time-week__block', 'is-open' => $block['open']])
                                style="--wp-tw-top: {{ $block['topPct'] }}%; --wp-tw-height: {{ $block['heightPct'] }}%;"
                                @if ($block['open']) wire:click="openForceClose({{ $block['shiftId'] }})" @elseif ($canCorrect) wire:click="openCorrection({{ $block['shiftId'] }})" @endif
                                @disabled(! $clickable)
                                title="{{ collect($titleParts)->filter()->implode(' · ') }}"
                            >
                                @foreach ($block['breaks'] as $break)
                                    <span class="wp-time-week__break" style="--wp-tw-top: {{ $break['topPct'] }}%; --wp-tw-height: {{ $break['heightPct'] }}%;" aria-hidden="true"></span>
                                @endforeach
                                <span class="wp-time-week__block-time wp-tabular">{{ __('time.shifts.punch_in', ['time' => $block['start']]) }}</span>
                                @if ($block['place'])
                                    <span class="wp-time-week__block-place">{{ $block['place'] }}</span>
                                @endif
                                <span class="wp-time-week__block-time wp-tabular">{{ __('time.shifts.punch_out', ['time' => $endLabel]) }}</span>
                                @if (($block['outPlace'] ?? null) && ($block['outPlace'] !== ($block['place'] ?? null)))
                                    <span class="wp-time-week__block-place">{{ $block['outPlace'] }}</span>
                                @endif
                                <span class="wp-time-week__block-meta wp-tabular">{{ __('time.shifts.worked', ['duration' => $workedLabel]) }}</span>
                                <span class="wp-time-week__block-meta wp-tabular">{{ __('time.shifts.break_minutes', ['duration' => $breakLabel]) }}</span>
                                @if (! empty($block['manual']))
                                    <span class="wp-time-week__block-status">{{ __('time.manual_clock_in.badge') }}</span>
                                @endif
                                @if (! empty($block['displayPin']))
                                    <span class="wp-time-week__block-status" title="{{ __('time.clock_displays.pin_badge_hint') }}">{{ __('time.clock_displays.pin_badge') }}</span>
                                @endif
                                @if (! empty($block['statusLabel']))
                                    <span class="wp-time-week__block-status">{{ $block['statusLabel'] }}</span>
                                @endif
                            </button>
                        @endforeach
                        @if ($day['nowPct'] !== null)
                            <span class="wp-time-week__now" style="--wp-tw-top: {{ $day['nowPct'] }}%;" aria-hidden="true"></span>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@endif
