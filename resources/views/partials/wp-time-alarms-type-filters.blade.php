@php
    use App\Enums\TimePresenceAttentionType;

        $types = [
        '' => __('time.alarms.type_all'),
        TimePresenceAttentionType::LongShift->value => __('time.alarms.type_long_shift'),
        TimePresenceAttentionType::StaleShift->value => __('time.alarms.type_stale_shift'),
        TimePresenceAttentionType::NoBreak->value => __('time.alarms.type_no_break'),
        TimePresenceAttentionType::RapidHop->value => __('time.alarms.type_rapid_hop'),
        TimePresenceAttentionType::RosterViewed->value => __('time.alarms.type_roster_viewed'),
        TimePresenceAttentionType::AbsenceClockIn->value => __('time.alarms.type_absence_clock_in'),
    ];
    // Looncode ontbreekt: geen aanwezigheidsalarm, wel een filter (alleen
    // zichtbaar als er iets ontbreekt of de filter actief is).
    $missingKey = \App\Livewire\Time\AlarmsIndex::MISSING_PAYROLL_CODE;
    $missingActive = ($attentionValue ?? null) === $missingKey;
    if ($missingActive || (int) ($typeCounts[$missingKey] ?? 0) > 0) {
        $types[$missingKey] = __('time.alarms.type_missing_payroll_code');
    }
@endphp

<div class="wp-cluster wp-cluster--tight wp-time-presence-status-filters" role="tablist" aria-label="{{ __('time.alarms.type_filters') }}">
    @foreach ($types as $value => $label)
        @php
            $count = $value === '' ? $totalCount : (int) ($typeCounts[$value] ?? 0);
            $isActive = match (true) {
                $value === '' => $activeAttentionType === null && ! $missingActive,
                $value === $missingKey => $missingActive,
                default => $activeAttentionType === TimePresenceAttentionType::from($value),
            };
        @endphp
        <button type="button"
                role="tab"
                wire:click="setAttentionType('{{ $value }}')"
                @class([
                    'btn btn--sm',
                    $isActive ? 'btn--primary' : 'btn--surface',
                ])>
            {{ $label }}
            @if ($count > 0)
                <span class="wp-tabular">({{ $count }})</span>
            @endif
        </button>
    @endforeach
</div>
