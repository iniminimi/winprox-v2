{{-- Opbouw van het urensaldo op de gsm: zelfde regels als de popup Vandaag bij Overuren, als lijst. --}}
@php
    $formatter = \App\Support\Time\WorkDurationFormatter::class;
    $overtime = $overview->overtime;
    $label = fn (string $date, string $format) => \Carbon\Carbon::parse($date)->locale(app()->getLocale())->translatedFormat($format);
    $lines = [
        ...array_map(fn (array $line) => $line + ['label' => $label(sprintf('%04d-%02d-01', $overview->year, $line['month']), 'F')], $overtime['months']),
        ...array_map(fn (array $line) => $line + ['label' => $label($line['date'], 'D d-m')], $overtime['days']),
    ];
@endphp
<div class="wp-card wp-card-pad wp-portal-breakdown">
    <div class="wp-portal-breakdown__row">
        <div>
            @if ($overtime['checkpoint'])
                <strong>{{ __('time.portal.overview.checkpoint', ['date' => $overtime['checkpoint']->effective_date->format('d-m')]) }}</strong>
                <p class="wp-muted">{{ __('time.portal.overview.reasons.'.$overtime['checkpoint']->reason->value) }}</p>
            @else
                <strong>{{ __('time.portal.overview.start', ['year' => $overview->year]) }}</strong>
            @endif
        </div>
        <strong @class(['wp-overtime-table__negative' => $overtime['start'] < 0])>{{ $formatter::signed($overtime['start']) }}</strong>
    </div>
    @foreach ($lines as $line)
        <div class="wp-portal-breakdown__row" wire:key="breakdown-{{ $line['date'] ?? 'month-'.$line['month'] }}">
            <div>
                <strong>{{ $line['label'] }}</strong>
                <p class="wp-muted">
                    {{ __('time.portal.overview.worked', ['hours' => $formatter::format($line['worked'])]) }}
                    · {{ __('time.portal.overview.planned', ['hours' => $formatter::format(-$line['planned'])]) }}
                    @if ($line['recup'] !== 0)
                        · {{ __('time.portal.overview.recup_taken', ['hours' => $formatter::format(-$line['recup'])]) }}
                    @endif
                </p>
            </div>
            <div>
                <span @class(['wp-overtime-table__negative' => $line['net'] < 0])>{{ $line['net'] > 0 ? '+' : '' }}{{ $formatter::signed($line['net']) }}</span>
                <p class="wp-muted">{{ __('time.portal.overview.balance', ['hours' => $formatter::signed($line['balance'])]) }}</p>
            </div>
        </div>
    @endforeach
    <div class="wp-portal-breakdown__row">
        <strong>{{ __('time.portal.overview.today') }}</strong>
        <strong @class(['wp-overtime-table__negative' => $overtime['today'] < 0])>{{ $formatter::signed($overtime['today']) }}</strong>
    </div>
    <div class="wp-portal-breakdown__row">
        <span>{{ __('time.portal.overview.future') }}</span>
        <span>{{ $formatter::signed($overtime['future']) }}</span>
    </div>
    <div class="wp-portal-breakdown__row">
        <strong>{{ __('time.portal.overview.total') }}</strong>
        <strong @class(['wp-overtime-table__negative' => $overtime['total'] < 0])>{{ $formatter::signed($overtime['total']) }}</strong>
    </div>
</div>
