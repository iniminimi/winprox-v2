@props([
    'shift',
    'attentionItem' => null,
    'showForceClose' => false,
    'showTeam' => false,
    'variant' => 'active',
])

@php
    use App\Support\Time\WorkDurationFormatter;

    $isOnBreak = $variant === 'break' || $shift->isOnBreak();
    $attentionLabel = null;

    $absenceClockIn = $attentionItem?->type === \App\Enums\TimePresenceAttentionType::AbsenceClockIn;

    if ($attentionItem !== null) {
        $attentionLabel = $attentionItem->message();
    }

    $avatarTone = match (true) {
        $isOnBreak => 'break',
        $attentionItem !== null => 'attention',
        default => 'present',
    };

    $metaParts = [];
    if ($showTeam && $shift->team) {
        $metaParts[] = $shift->team->localizedName();
    }
    $metaParts[] = $shift->clock_in_at->format('H:i');
    $metaParts[] = WorkDurationFormatter::format($shift->netWorkMinutes());
@endphp

<article @class([
    'wp-time-presence-card',
    'wp-time-presence-card--break' => $isOnBreak,
    'wp-time-presence-card--attention' => $attentionItem !== null,
]) wire:key="presence-card-{{ $shift->id }}">
    <x-wp-worker-hours-link :worker="$shift->worker" class="wp-time-presence-card__person">
        <div class="wp-time-presence-card__avatar-wrap">
            <x-wp-worker-avatar
                :worker="$shift->worker"
                size="md"
                :tone="$avatarTone"
                @class([
                    'wp-time-presence-card__avatar',
                    'wp-time-presence-card__avatar--break' => $isOnBreak,
                    'wp-time-presence-card__avatar--attention' => $attentionItem !== null && ! $isOnBreak,
                ])
            />
            <span @class([
                'wp-time-presence-card__status-dot',
                'wp-time-presence-card__status-dot--break' => $isOnBreak,
                'wp-time-presence-card__status-dot--attention' => $attentionItem !== null,
            ]) aria-hidden="true"></span>
        </div>

        <div class="wp-time-presence-card__content">
            <div class="wp-cluster">
                <h3 class="wp-time-presence-card__name">
                    @if ($absenceClockIn)
                        <span class="wp-time-presence-card__bang" title="{{ $attentionLabel }}" aria-hidden="true">!</span>
                    @endif
                    {{ $shift->worker?->displayName() }}
                </h3>
                @if ($shift->isManuallyClockedIn())
                    <span class="wp-pill wp-pill--progress">{{ __('time.manual_clock_in.badge') }}</span>
                @endif
                @if ($shift->usedClockDisplayPin())
                    @include('partials.wp-time-display-pin-pill')
                @endif
                @if ($isOnBreak)
                    <span class="wp-pill wp-pill--progress"><x-wp-icon name="coffee" />{{ __('time.presence.on_break') }}</span>
                @endif
            </div>
            <p class="wp-issue-card-meta">{{ implode(' · ', $metaParts) }}</p>
            @include('partials.wp-time-presence-visit-pill', ['shift' => $shift])
        </div>
    </x-wp-worker-hours-link>

    <div class="wp-time-presence-card__aside">
        @if ($showForceClose)
            <button type="button" class="btn btn--surface btn--sm wp-time-presence-card__action" wire:click="openForceClose({{ $shift->id }})">
                <x-wp-icon name="logout" class="wp-time-presence-card__action-icon" />
                <span>{{ __('time.presence.force_close') }}</span>
            </button>
        @endif

        @if ($attentionLabel !== null)
            <p class="wp-time-presence-card__aside-note">
                <x-wp-icon name="alert-triangle" class="wp-time-presence-card__aside-note-icon" />
                <span>{{ $attentionLabel }}</span>
            </p>
        @endif
    </div>
</article>
