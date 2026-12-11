<div class="wp-stack" wire:poll.visible.30s data-manual-capture="time-alarms">
    @php
        $activeAttentionType = \App\Enums\TimePresenceAttentionType::tryFrom((string) $attentionType);
    @endphp
    <x-wp-page-head-title
        icon="time"
        :title="__('time.alarms.title')"
        help-page="time.alarms"
        :subtitle="__('time.alarms.subtitle')"
    />

    @include('partials.wp-time-nav', ['alarmCount' => $alarmCount])

    @if (session('time_flash'))
        <div class="wp-flash wp-flash--success">{{ session('time_flash') }}</div>
    @endif

    <div class="wp-card wp-filter-panel wp-time-alarms-toolbar">
        <div class="wp-filter-form wp-time-alarms-toolbar__form">
            <div class="wp-filter-form__row">
                <div class="wp-filter-cell">
                    <label class="wp-filter-inline-label" for="alarms-team">{{ __('time.filters.team') }}</label>
                    <select id="alarms-team" class="wp-select" wire:model.live="teamFilter">
                        <option value="">{{ __('time.filters.all_teams') }}</option>
                        @foreach ($teams as $team)
                            <option value="{{ $team->id }}">{{ $team->localizedName() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="wp-filter-cell">
                    <label class="wp-filter-inline-label" for="alarms-location">{{ __('time.presence.location') }}</label>
                    <select id="alarms-location" class="wp-select" wire:model.live="locationFilter">
                        <option value="">{{ __('time.presence.all_locations') }}</option>
                        @foreach ($locations as $location)
                            <option value="{{ $location->id }}">{{ $location->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="wp-time-presence-toolbar__meta">
                <div class="wp-time-presence-toolbar__actions">
                    @include('partials.wp-time-alarms-type-filters', [
                        'activeAttentionType' => $activeAttentionType,
                        'typeCounts' => $typeCounts,
                        'totalCount' => $totalCount,
                        'attentionValue' => $attentionType,
                    ])
                </div>
            </div>
        </div>
    </div>

    @if ($missingCodes['items'] !== [])
        <section class="wp-card wp-card-pad wp-stack" wire:key="alarms-group-missing-payroll-code">
            <div class="wp-time-presence-attention__head">
                <h2 class="wp-section-title">{{ __('time.alarms.type_missing_payroll_code') }}</h2>
                <span class="wp-pill wp-payroll-code-missing">{{ $missingCodes['count'] }}</span>
            </div>
            <p class="wp-muted wp-text-sm">{{ __('time.alarms.missing_payroll_code_hint') }}</p>
            <div class="wp-time-presence-attention__list">
                @foreach ($missingCodes['items'] as $row)
                    <div class="wp-time-presence-attention__item" wire:key="alarm-missing-code-{{ $row['id'] }}">
                        <a class="wp-cluster wp-cluster--tight" href="{{ route('time.schedule.index', ['day' => $row['date'], 'worker' => $row['worker_id']]) }}">
                            <strong>{{ $row['worker_name'] }}</strong>
                            <span>{{ \Carbon\Carbon::parse($row['date'])->locale(app()->getLocale())->translatedFormat('D d/m/Y') }}</span>
                            @if ($row['type_code'] !== null)
                                <span class="wp-pill">{{ $row['type_code'] }}</span>
                                <span class="wp-muted">{{ $row['type_label'] }}</span>
                            @endif
                        </a>
                    </div>
                @endforeach
            </div>
            @if ($missingCodes['count'] > count($missingCodes['items']))
                <p class="wp-muted wp-text-sm">{{ __('time.alarms.shown', ['shown' => count($missingCodes['items']), 'total' => $missingCodes['count']]) }}</p>
            @endif
        </section>
    @endif

    @if ($items->isEmpty())
        @if ($missingCodes['items'] === [])
            <div class="wp-card wp-card-pad"><p class="wp-muted">{{ __('time.alarms.empty') }}</p></div>
        @endif
    @else
        @if ($filteredCount > $items->count())
            <p class="wp-muted wp-text-sm">{{ __('time.alarms.shown', ['shown' => $items->count(), 'total' => $filteredCount]) }}</p>
        @endif
        @php
            $grouped = $items->groupBy(fn ($item) => $item->type->value);
        @endphp
        <div class="wp-stack wp-time-alarms-groups">
            @foreach ($grouped as $type => $groupItems)
                @php
                    $typeEnum = \App\Enums\TimePresenceAttentionType::from($type);
                    $groupHours = $groupItems
                        ->map(fn ($item) => $item->thresholdHours ?? $typeEnum->thresholdValue())
                        ->unique()
                        ->values();
                    $hours = $groupHours->count() === 1
                        ? (int) $groupHours->first()
                        : $typeEnum->thresholdValue();
                    $typeTotal = $activeAttentionType !== null
                        ? $filteredCount
                        : (int) ($typeCounts[$type] ?? $groupItems->count());
                @endphp
                <section class="wp-card wp-card-pad wp-stack" wire:key="alarms-group-{{ $type }}">
                    <div class="wp-time-presence-attention__head">
                        <h2 class="wp-section-title">{{ __('time.presence.attention.'.$type, ['hours' => $hours]) }}</h2>
                        <span class="wp-pill wp-pill--progress">{{ $typeTotal }}</span>
                    </div>
                    <div class="wp-time-presence-attention__list">
                        @foreach ($groupItems as $item)
                            <div class="wp-time-presence-attention__item" wire:key="alarm-{{ $type }}-{{ $item->listKey() }}">
                                @if ($item->rosterView !== null)
                                    @include('partials.wp-time-roster-view-row', [
                                        'view' => $item->rosterView,
                                        'showTeam' => true,
                                    ])
                                @elseif ($item->shift !== null)
                                    @include('partials.wp-time-presence-row', [
                                        'shift' => $item->shift,
                                        'showForceClose' => true,
                                        'showTeam' => true,
                                        'variant' => $item->shift->isOnBreak() ? 'break' : 'active',
                                        'attentionMessage' => $item->type === \App\Enums\TimePresenceAttentionType::AbsenceClockIn ? $item->message() : null,
                                    ])
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>

        @if ($hasMore)
            <button type="button" class="btn btn--ghost btn--sm" wire:click="loadMore">
                {{ __('time.presence.load_more', ['count' => min($pageSize, $filteredCount - $items->count())]) }}
            </button>
        @endif
    @endif

    @include('partials.wp-time-force-close-modal')
</div>
