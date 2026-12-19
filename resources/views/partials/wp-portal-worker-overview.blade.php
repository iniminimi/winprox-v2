{{-- Mijn overzicht: kaders met de stand van uren, verlof, recup, ziekte en andere afwezigheden. --}}
@php
    $formatter = \App\Support\Time\WorkDurationFormatter::class;
    $days = fn (int $halves) => __(abs($halves) <= 2 && $halves !== 0 ? 'time.portal.overview.day' : 'time.portal.overview.days', [
        'days' => \App\Data\Time\LeaveBalance::formatHalves($halves),
    ]);
    $today = $overview->overtime['today'];
    $total = $overview->overtime['total'];
    $future = $overview->overtime['future'];
    $remaining = $overview->leave->remainingHalves();
@endphp
<div class="wp-tiles wp-tiles--stats" data-portal-overview>
    <button type="button" class="wp-tile wp-tile--stat wp-tile--info" wire:click="openHoursBreakdown" @disabled($today === null)>
        <span class="wp-cluster">
            <x-wp-icon name="clock" class="wp-tile-icon" />
            <span class="wp-tile-title">{{ __('time.portal.overview.hours') }}</span>
        </span>
        <span @class(['wp-tile-value', 'wp-overtime-table__negative' => $today !== null && $today < 0])>{{ $today === null ? '—' : ($today > 0 ? '+' : '').$formatter::signed($today) }}</span>
        <span class="wp-tile-sub">{{ __('time.portal.overview.hours_sub') }}</span>
    </button>
    <button type="button" class="wp-tile wp-tile--stat wp-tile--accent" wire:click="openAbsence">
        <span class="wp-cluster">
            <x-wp-icon name="calendar" class="wp-tile-icon" />
            <span class="wp-tile-title">{{ __('time.portal.overview.leave') }}</span>
        </span>
        @if ($remaining === null)
            <span class="wp-tile-value">—</span>
            <span class="wp-tile-sub">{{ __('time.portal.overview.leave_unset') }}</span>
        @else
            <span @class(['wp-tile-value', 'wp-overtime-table__negative' => $remaining < 0])>{{ $days($remaining) }}</span>
            <span class="wp-tile-sub">{{ __('time.portal.overview.leave_sub', ['total' => \App\Data\Time\LeaveBalance::formatHalves($overview->leave->entitlementHalves), 'year' => $overview->year]) }}</span>
        @endif
    </button>
    <button type="button" class="wp-tile wp-tile--stat wp-tile--warning" wire:click="openHoursBreakdown" @disabled($today === null)>
        <span class="wp-cluster">
            <x-wp-icon name="arrow-path" class="wp-tile-icon" />
            <span class="wp-tile-title">{{ __('time.portal.overview.recup') }}</span>
        </span>
        <span @class(['wp-tile-value', 'wp-overtime-table__negative' => $total < 0])>{{ $formatter::signed($total) }}</span>
        <span class="wp-tile-sub">
            {{ __('time.portal.overview.recup_sub') }}
            @if ($future < 0)
                {{ __('time.portal.overview.recup_planned', ['hours' => $formatter::format(-$future)]) }}
            @endif
        </span>
    </button>
    <div class="wp-tile wp-tile--static wp-tile--stat">
        <span class="wp-cluster">
            <x-wp-icon name="heart" class="wp-tile-icon" />
            <span class="wp-tile-title">{{ __('time.portal.overview.sick') }}</span>
        </span>
        <span class="wp-tile-value">{{ $days($overview->sickHalves) }}</span>
        <span class="wp-tile-sub">{{ __('time.portal.overview.this_year') }}</span>
    </div>
    @foreach ($overview->others as $other)
        <div class="wp-tile wp-tile--static wp-tile--stat" wire:key="overview-other-{{ $loop->index }}">
            <span class="wp-cluster">
                <x-wp-icon name="calendar-off" class="wp-tile-icon" />
                <span class="wp-tile-title">{{ $other['label'] ?? __('time.schedule.types.kinds.other') }}</span>
            </span>
            <span class="wp-tile-value">{{ $days($other['halves']) }}</span>
            <span class="wp-tile-sub">{{ __('time.portal.overview.this_year') }}</span>
        </div>
    @endforeach
</div>
