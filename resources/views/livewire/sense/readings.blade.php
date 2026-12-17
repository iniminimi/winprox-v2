<div class="wp-stack">
    <div class="wp-page-head">
        <div class="wp-grow wp-stack-tight">
            <x-wp-page-head-title
                :title="__('sense.readings.title', ['place' => $place])"
                :subtitle="__('sense.readings.subtitle')"
                help-page="sense.readings"
            />
            @if ($backUrl)
                <p>
                    <a href="{{ $backUrl }}" class="btn btn--ghost btn--sm">← {{ __('sense.readings.back') }}</a>
                </p>
            @endif
        </div>
    </div>

    <div class="wp-card wp-card-pad wp-stack">
        <div class="wp-cluster wp-sense-readings-filters">
            <label class="wp-label" for="sense-location">{{ __('sense.readings.location') }}</label>
            <select id="sense-location" class="wp-select wp-input--auto wp-select--inline" wire:model.live="locationId">
                @foreach ($locations as $location)
                    <option value="{{ $location['id'] }}">{{ $location['name'] }}</option>
                @endforeach
            </select>
            <label class="wp-label" for="sense-screen">{{ __('sense.readings.screen') }}</label>
            <select id="sense-screen" class="wp-select wp-input--auto wp-select--inline" wire:model.live="screenId">
                @foreach ($screensHere as $screen)
                    <option value="{{ $screen->sensePointId }}">{{ $screen->name }}</option>
                @endforeach
            </select>
            <label class="wp-label" for="sense-from">{{ __('sense.readings.from') }}</label>
            <input type="date" id="sense-from" class="wp-input wp-input--auto" wire:model.live="from">
            <label class="wp-label" for="sense-until">{{ __('sense.readings.until') }}</label>
            <input type="date" id="sense-until" class="wp-input wp-input--auto" wire:model.live="until">
            <button type="button" wire:click="toggleAlarms" @class(['btn', 'btn--sm', 'btn--primary' => $alarmsOnly, 'btn--ghost' => ! $alarmsOnly])>
                {{ __('sense.readings.alarms') }}
            </button>
            @if ($exportUrl && $printUrl)
                <x-wp-list-export :csv-url="$exportUrl" :print-url="$printUrl" :file-label="__('sense.readings.excel')" />
            @endif
        </div>
        @if ($periodError)
            <p class="wp-error">{{ $periodError }}</p>
        @endif
        <p class="wp-hint">{{ __('sense.readings.hint') }}</p>
    </div>

    @if ($overview && $overview->readings > 0)
        <div class="wp-sense-overview-cards">
            @foreach ($overview->metrics as $summary)
                @php
                    $metricKey = $summary->metric;
                    $short = fn (float $value): string => match ($metricKey) {
                        \App\Enums\SenseMetric::Temperature => \App\Support\Sense\SenseNumber::format($value, 1).'°',
                        \App\Enums\SenseMetric::Humidity => \App\Support\Sense\SenseNumber::format($value, 0).'%',
                        default => \App\Support\Sense\SenseNumber::withUnit($metricKey, $value),
                    };
                @endphp
                <div class="wp-card wp-sense-metric-card" wire:key="sense-card-{{ $summary->metric->value }}">
                    <div class="wp-sense-metric-card__main">
                        <div class="wp-sense-metric-card__head">
                            <span class="wp-sense-metric-card__title">{{ __($summary->metric->labelKey()) }}</span>
                            @if ($summary->status)
                                <span class="wp-pill {{ $summary->status->pillVariant($summary->metric) }}">{{ __($summary->status->labelKey($summary->metric)) }}</span>
                            @endif
                        </div>
                        <div class="wp-sense-metric-card__body">
                            <div class="wp-sense-metric-card__numbers">
                                <p class="wp-sense-metric-card__value wp-tabular">{{ $summary->latest !== null ? \App\Support\Sense\SenseNumber::withUnit($summary->metric, $summary->latest) : '—' }}</p>
                                @if ($summary->min !== null && $summary->max !== null)
                                    <p class="wp-sense-metric-card__range wp-tabular">
                                        @if ($summary->metric->isCeiling())
                                            {{ __('sense.overview.cards.max', ['max' => $short($summary->max)]) }}
                                        @else
                                            {{ __('sense.overview.cards.range', ['min' => $short($summary->min), 'max' => $short($summary->max)]) }}
                                        @endif
                                    </p>
                                @endif
                            </div>
                            <div class="wp-sense-metric-card__ring">
                                <x-wp-health-donut :percent-complete="(int) round($summary->withinPercent ?? 0)" :incomplete-fraction="1" />
                                <span class="wp-sense-metric-card__ring-label">{{ __('sense.overview.cards.within') }}</span>
                            </div>
                        </div>
                    </div>
                    <x-wp-sense-sparkline :values="$summary->series" />
                </div>
            @endforeach
        </div>

        <div class="wp-sense-overview-row">
            <div class="wp-card wp-card-pad wp-stack-tight">
                <div class="wp-sense-overview-head">
                    <div class="wp-stack-tight wp-grow">
                        <h2 class="wp-subhead">{{ __('sense.overview.course.title', ['metric' => __($overview->course->metric->labelKey())]) }}</h2>
                        <p class="wp-muted">{{ __('sense.overview.course.day', ['day' => $courseDay]) }}</p>
                    </div>
                    <div class="wp-sense-legend">
                        <span class="wp-sense-legend__item"><span class="wp-sense-legend__line" aria-hidden="true"></span>{{ __('sense.overview.course.legend_readings') }}</span>
                        <span class="wp-sense-legend__item">
                            <span class="wp-sense-legend__line wp-sense-legend__line--limit wp-sense-border--{{ \App\Enums\SenseLimitStatus::Outside->tone($overview->course->metric) }}" aria-hidden="true"></span>
                            @if ($overview->course->low !== null)
                                {{ __('sense.overview.course.legend_band', [
                                    'low' => \App\Support\Sense\SenseNumber::withUnit($overview->course->metric, $overview->course->low),
                                    'high' => \App\Support\Sense\SenseNumber::withUnit($overview->course->metric, $overview->course->high),
                                ]) }}
                            @else
                                {{ __('sense.overview.course.legend_limit', ['value' => \App\Support\Sense\SenseNumber::withUnit($overview->course->metric, $overview->course->high)]) }}
                            @endif
                        </span>
                    </div>
                    <label class="sr-only" for="sense-metric">{{ __('sense.overview.course.metric') }}</label>
                    <select id="sense-metric" class="wp-select wp-input--auto wp-select--inline" wire:model.live="metric">
                        @foreach ($metrics as $option)
                            <option value="{{ $option->value }}">{{ __($option->labelKey()) }}</option>
                        @endforeach
                    </select>
                </div>
                <x-wp-sense-course-chart :course="$overview->course" />
            </div>

            <div class="wp-card wp-card-pad wp-stack-tight">
                <h2 class="wp-subhead">{{ __('sense.overview.within.title') }}</h2>
                <p class="wp-hint">{{ __('sense.overview.within.hint') }}</p>
                <div class="wp-sense-within">
                    @foreach ($overview->metrics as $summary)
                        <div class="wp-sense-within__row" wire:key="sense-within-{{ $summary->metric->value }}">
                            <span class="wp-sense-within__label">{{ __($summary->metric->labelKey()) }}</span>
                            <span class="wp-sense-within__value wp-tabular">{{ $summary->withinPercent !== null ? \App\Support\Sense\SenseNumber::format($summary->withinPercent, 0).' %' : '—' }}</span>
                            <x-wp-sense-bar :percent="$summary->withinPercent" />
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="wp-sense-overview-row wp-sense-overview-row--even">
            <div class="wp-card wp-card-pad wp-stack-tight">
                <div class="wp-sense-overview-head">
                    <div class="wp-stack-tight wp-grow">
                        <h2 class="wp-subhead">{{ __('sense.overview.heatmap.title', ['metric' => __($overview->heatmap->metric->labelKey())]) }}</h2>
                        <p class="wp-muted">{{ __('sense.overview.heatmap.hint') }}</p>
                    </div>
                    <div class="wp-sense-legend">
                        @foreach (\App\Enums\SenseLimitStatus::scaleFor($overview->heatmap->metric) as $legend)
                            <span class="wp-sense-legend__item">
                                <span class="wp-sense-heatmap__swatch wp-sense-level--{{ $legend->tone($overview->heatmap->metric) }}" aria-hidden="true"></span>
                                {{ __($legend->labelKey($overview->heatmap->metric)) }}
                            </span>
                        @endforeach
                    </div>
                </div>
                <x-wp-sense-heatmap :heatmap="$overview->heatmap" :weekdays="$weekdays" />
            </div>

            <div class="wp-card wp-card-pad wp-stack-tight">
                <div class="wp-sense-overview-head">
                    <h2 class="wp-subhead wp-grow">{{ __('sense.overview.deviations.title') }}</h2>
                    @if ($overview->deviations !== [])
                        <a href="#sense-readings-list" wire:click="showAlarms" class="btn btn--ghost btn--sm">{{ __('sense.overview.deviations.all') }}</a>
                    @endif
                </div>
                @if ($overview->deviations === [])
                    <p class="wp-muted">{{ __('sense.overview.deviations.empty') }}</p>
                @else
                    <table class="wp-sense-deviations">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('sense.overview.deviations.date') }}</th>
                                <th scope="col">{{ __('sense.overview.deviations.metric') }}</th>
                                <th scope="col">{{ __('sense.overview.deviations.duration') }}</th>
                                <th scope="col" class="wp-sense-deviations__num">{{ __('sense.overview.deviations.maximum') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($overview->deviations as $deviation)
                                @php
                                    $minutes = $deviation->durationMinutes;
                                    $duration = match (true) {
                                        $minutes < 5 => __('sense.overview.deviations.under_five'),
                                        $minutes < 60 => __('sense.overview.deviations.minutes', ['count' => $minutes]),
                                        $minutes % 60 === 0 => __('sense.overview.deviations.hours_only', ['hours' => intdiv($minutes, 60)]),
                                        default => __('sense.overview.deviations.hours', ['hours' => intdiv($minutes, 60), 'minutes' => $minutes % 60]),
                                    };
                                    $extreme = \App\Support\Sense\SenseNumber::withUnit($deviation->metric, $deviation->extreme);
                                    $level = $deviation->direction === \App\Enums\SenseAttentionDirection::Below ? \App\Enums\SenseLimitStatus::Below : \App\Enums\SenseLimitStatus::Outside;
                                @endphp
                                <tr wire:key="sense-deviation-{{ $deviation->metric->value }}-{{ $deviation->startedAt->timestamp }}">
                                    <td class="wp-sense-deviations__date wp-tabular">
                                        <span class="wp-sense-deviations__dot wp-sense-dot--{{ $level->tone($deviation->metric) }}" aria-hidden="true"></span>
                                        {{ ucfirst($weekdays[$deviation->startedAt->dayOfWeekIso] ?? '') }} {{ $deviation->startedAt->format('d/m') }} – {{ $deviation->startedAt->format('H:i') }}
                                    </td>
                                    <td><span class="wp-pill {{ $level->pillVariant($deviation->metric) }}" title="{{ __($level->labelKey($deviation->metric)) }}">{{ __($deviation->metric->labelKey()) }}</span></td>
                                    <td class="wp-tabular">{{ $duration }}</td>
                                    <td class="wp-sense-deviations__num wp-tabular">
                                        {{ $deviation->direction === \App\Enums\SenseAttentionDirection::Below ? __('sense.overview.deviations.lowest', ['value' => $extreme]) : $extreme }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="wp-hint">{{ __('sense.overview.deviations.hint') }}</p>
                @endif
            </div>
        </div>
    @endif

    <div class="wp-card wp-card-pad wp-stack-tight" id="sense-readings-list">
        <h2 class="wp-subhead">{{ __('sense.overview.list_title') }}</h2>
        @if ($readings === null || $readings->isEmpty())
            <p class="wp-muted">{{ $alarmsOnly && $readings !== null ? __('sense.readings.empty_alarms') : __('sense.readings.empty') }}</p>
        @else
            @foreach ($readings as $reading)
                <p class="wp-text-body" wire:key="sense-reading-{{ $reading->id }}">{{ \App\Support\Sense\SenseReadingLine::html($reading) }}</p>
            @endforeach
            @if ($readings->hasPages())
                <nav class="wp-pagination" aria-label="{{ __('common.pagination.nav_label') }}">
                    <div class="wp-pagination__pages">
                        <button type="button" class="wp-pagination__control" wire:click="previousPage" @disabled($readings->onFirstPage()) aria-label="{{ __('common.pagination.previous') }}">‹</button>
                        <button type="button" class="wp-pagination__control" wire:click="nextPage" @disabled(! $readings->hasMorePages()) aria-label="{{ __('common.pagination.next') }}">›</button>
                    </div>
                </nav>
            @endif
        @endif
    </div>
</div>
