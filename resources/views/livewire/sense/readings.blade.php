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
                <div class="wp-card wp-card-pad wp-sense-metric-card" wire:key="sense-card-{{ $summary->metric->value }}">
                    <div class="wp-sense-metric-card__head">
                        <span class="wp-sense-metric-card__title">{{ __($summary->metric->labelKey()) }}</span>
                        @if ($summary->status)
                            <span class="wp-pill {{ $summary->status->pillVariant() }}">{{ __($summary->status->labelKey()) }}</span>
                        @endif
                    </div>
                    <div class="wp-sense-metric-card__body">
                        <div class="wp-stack-tight wp-grow">
                            <p class="wp-sense-metric-card__value wp-tabular">{{ $summary->latest !== null ? \App\Support\Sense\SenseNumber::withUnit($summary->metric, $summary->latest) : '—' }}</p>
                            @if ($summary->min !== null && $summary->max !== null)
                                <p class="wp-muted wp-tabular">{{ __('sense.overview.cards.range', [
                                    'min' => \App\Support\Sense\SenseNumber::withUnit($summary->metric, $summary->min),
                                    'max' => \App\Support\Sense\SenseNumber::withUnit($summary->metric, $summary->max),
                                ]) }}</p>
                            @endif
                        </div>
                        <div class="wp-sense-metric-card__ring">
                            <x-wp-health-donut size="sm" :percent-complete="(int) round($summary->withinPercent ?? 0)" :incomplete-fraction="1" />
                            <span class="wp-muted">{{ __('sense.overview.cards.within') }}</span>
                        </div>
                    </div>
                    <x-wp-sense-sparkline :values="$summary->series" />
                </div>
            @endforeach
        </div>

        <div class="wp-sense-overview-row">
            <div class="wp-card wp-card-pad wp-stack-tight">
                <div class="wp-cluster wp-sense-overview-head">
                    <h2 class="wp-subhead wp-grow">{{ __('sense.overview.course.title') }}</h2>
                    <label class="wp-label" for="sense-metric">{{ __('sense.overview.course.metric') }}</label>
                    <select id="sense-metric" class="wp-select wp-input--auto wp-select--inline" wire:model.live="metric">
                        @foreach ($metrics as $option)
                            <option value="{{ $option->value }}">{{ __($option->labelKey()) }}</option>
                        @endforeach
                    </select>
                </div>
                <x-wp-sense-course-chart :course="$overview->course" :labels="$courseLabels" />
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

        <div class="wp-sense-overview-row">
            <div class="wp-card wp-card-pad wp-stack-tight">
                <h2 class="wp-subhead">{{ __('sense.overview.heatmap.title') }}</h2>
                <p class="wp-hint">{{ __('sense.overview.heatmap.hint', ['metric' => __($overview->heatmap->metric->labelKey())]) }}</p>
                <x-wp-sense-heatmap :heatmap="$overview->heatmap" :weekdays="$weekdays" />
                <div class="wp-cluster wp-sense-legend">
                    @foreach (\App\Enums\SenseLimitStatus::cases() as $legend)
                        <span class="wp-sense-legend__item">
                            <span class="wp-sense-heatmap__swatch wp-sense-heatmap__cell--{{ $legend->value }}" aria-hidden="true"></span>
                            {{ __($legend->labelKey()) }}
                        </span>
                    @endforeach
                </div>
            </div>

            <div class="wp-card wp-card-pad wp-stack-tight">
                <h2 class="wp-subhead">{{ __('sense.overview.deviations.title') }}</h2>
                @if ($overview->deviations === [])
                    <p class="wp-muted">{{ __('sense.overview.deviations.empty') }}</p>
                @else
                    <ul class="wp-sense-deviations">
                        @foreach ($overview->deviations as $deviation)
                            @php
                                $minutes = $deviation->durationMinutes;
                                $duration = match (true) {
                                    $minutes < 5 => __('sense.overview.deviations.short'),
                                    $minutes < 60 => __('sense.overview.deviations.minutes', ['count' => $minutes]),
                                    default => __('sense.overview.deviations.hours', ['hours' => intdiv($minutes, 60), 'minutes' => $minutes % 60]),
                                };
                            @endphp
                            <li class="wp-sense-deviations__item" wire:key="sense-deviation-{{ $deviation->metric->value }}-{{ $deviation->startedAt->timestamp }}">
                                <span class="wp-pill wp-pill--danger">{{ __($deviation->metric->labelKey()) }}</span>
                                <span class="wp-stack-tight">
                                    <span class="wp-text-body">{{ __('sense.overview.deviations.'.$deviation->direction->value, [
                                        'value' => \App\Support\Sense\SenseNumber::withUnit($deviation->metric, $deviation->extreme),
                                        'limit' => \App\Support\Sense\SenseNumber::withUnit($deviation->metric, $deviation->limit),
                                    ]) }}</span>
                                    <span class="wp-muted">{{ \App\Support\Sense\SenseBands::whenLabel($deviation->startedAt) }} · {{ $duration }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    @endif

    <div class="wp-card wp-card-pad wp-stack-tight">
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
