@props([
    'heatmap',
    'weekdays' => [],
])

<div class="wp-sense-heatmap">
    <table class="wp-sense-heatmap__table">
        <thead>
            <tr>
                <th scope="col"><span class="sr-only">{{ __('sense.overview.heatmap.day') }}</span></th>
                @foreach ($heatmap->hours as $hour)
                    <th scope="col" class="wp-sense-heatmap__hour">{{ str_pad((string) $hour, 2, '0', STR_PAD_LEFT) }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($heatmap->rows as $row)
                <tr wire:key="sense-heat-{{ $row['weekday'] }}">
                    <th scope="row" class="wp-sense-heatmap__day">{{ $weekdays[$row['weekday']] ?? $row['weekday'] }}</th>
                    @foreach ($row['cells'] as $cell)
                        @php($cellLabel = $cell['value'] !== null ? ($weekdays[$row['weekday']] ?? '').' '.str_pad((string) $cell['hour'], 2, '0', STR_PAD_LEFT).':00 · '.\App\Support\Sense\SenseNumber::withUnit($heatmap->metric, $cell['value']) : null)
                        <td
                            @class([
                                'wp-sense-heatmap__cell',
                                'wp-sense-level--'.$cell['status']?->tone($heatmap->metric) => $cell['status'] !== null,
                                'wp-sense-heatmap__cell--empty' => $cell['status'] === null,
                            ])
                            @if ($cellLabel) title="{{ $cellLabel }}" @endif
                        >
                            @if ($cellLabel)
                                <span class="sr-only">{{ $cellLabel }}</span>
                                <span class="wp-sense-heatmap__value wp-tabular" aria-hidden="true">{{ \App\Support\Sense\SenseNumber::format($cell['value'], $heatmap->metric->isCeiling() ? 0 : 1) }}</span>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
