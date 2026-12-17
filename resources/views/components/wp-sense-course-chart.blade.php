@props([
    'course',
])

@php
    $chart = \App\Support\Sense\SenseChart::class;
    $number = \App\Support\Sense\SenseNumber::class;
    $values = array_map(fn (array $point): ?float => $point['value'], $course->points);
    $count = count($values);
    $width = 720;
    $height = 270;
    $left = 48;
    $top = 16;
    $plotWidth = $width - $left - 12;
    $plotHeight = $height - $top - 30;
    $bottom = $top + $plotHeight;
    $decimals = $course->metric->isCeiling() ? 0 : 1;
    $scale = $chart::scale($values, [$course->low, $course->high, $course->peakValue], $course->metric->isCeiling());
    $curves = $chart::curves($chart::smooth($values), $left, $top, $plotWidth, $plotHeight, $scale['min'], $scale['max'], false, true);
    $highY = $chart::y($course->high, $scale['min'], $scale['max'], $top, $plotHeight);
    $highTone = \App\Enums\SenseLimitStatus::Outside->tone($course->metric);
    $lowTone = \App\Enums\SenseLimitStatus::Below->tone($course->metric);
    $lowY = $course->low !== null ? $chart::y($course->low, $scale['min'], $scale['max'], $top, $plotHeight) : null;

    $peak = null;
    if ($course->peakValue !== null && $course->peakAt !== null) {
        $minute = ((int) $course->peakAt->format('G')) * 60 + (int) $course->peakAt->format('i');
        $peakX = round($left + ($minute / 1440) * $plotWidth, 1);
        $peakY = $chart::y($course->peakValue, $scale['min'], $scale['max'], $top, $plotHeight);
        $cardWidth = 104;
        $cardHeight = 40;
        $cardX = min(max($peakX - ($cardWidth / 2), $left + 4), $left + $plotWidth - $cardWidth - 4);
        $cardY = $peakY - 12 - $cardHeight;
        // Niet over de grenslijn: bij een piek onder de grens komt het kaartje eronder.
        $crossesLimit = $cardY < $highY && $cardY + $cardHeight > $highY - 6;
        if ($cardY < $top || ($crossesLimit && $peakY > $highY)) {
            $cardY = $peakY + 12;
        }
        $cardY = min(max($cardY, $top), $bottom - $cardHeight - 4);
        $peak = [
            'x' => $peakX,
            'y' => $peakY,
            'card_x' => round($cardX, 1),
            'card_y' => round($cardY, 1),
            'width' => $cardWidth,
            'height' => $cardHeight,
            'outside' => $course->peakValue > $course->high || ($course->low !== null && $course->peakValue < $course->low),
            'tone' => $course->low !== null && $course->peakValue < $course->low ? $lowTone : $highTone,
            'value' => $number::withUnit($course->metric, $course->peakValue),
            'time' => __('sense.overview.course.at', ['time' => $course->peakAt->format('H:i')]),
        ];
    }
@endphp

<div class="wp-sense-course">
    @if ($curves === [])
        <p class="wp-muted">{{ __('sense.readings.empty') }}</p>
    @else
        <svg
            class="wp-sense-course__svg"
            viewBox="0 0 {{ $width }} {{ $height }}"
            role="img"
            aria-label="{{ __('sense.overview.course.aria', ['metric' => __($course->metric->labelKey())]) }}"
        >
            <rect class="wp-sense-course__zone wp-sense-zone--{{ $highTone }}" x="{{ $left }}" y="{{ $top }}" width="{{ $plotWidth }}" height="{{ max(0, $highY - $top) }}" />
            @if ($lowY !== null)
                <rect class="wp-sense-course__zone wp-sense-zone--{{ $lowTone }}" x="{{ $left }}" y="{{ $lowY }}" width="{{ $plotWidth }}" height="{{ max(0, $bottom - $lowY) }}" />
            @endif
            @foreach ($scale['ticks'] as $tick)
                @php($tickY = $chart::y($tick, $scale['min'], $scale['max'], $top, $plotHeight))
                <line class="wp-sense-course__grid" x1="{{ $left }}" y1="{{ $tickY }}" x2="{{ $left + $plotWidth }}" y2="{{ $tickY }}" />
                <text class="wp-sense-course__tick" x="{{ $left - 8 }}" y="{{ $tickY + 4 }}" text-anchor="end">{{ $number::format($tick, $tick == floor($tick) ? 0 : $decimals) }}</text>
            @endforeach
            @foreach ([0, 4, 8, 12, 16, 20, 24] as $hour)
                <text
                    class="wp-sense-course__tick"
                    x="{{ round($left + ($hour / 24) * $plotWidth, 1) }}"
                    y="{{ $bottom + 20 }}"
                    text-anchor="{{ $hour === 0 ? 'start' : ($hour === 24 ? 'end' : 'middle') }}"
                >{{ __('sense.overview.course.hour', ['hour' => str_pad((string) $hour, 2, '0', STR_PAD_LEFT)]) }}</text>
            @endforeach
            @foreach ($curves as $curve)
                @if ($curve['dot'] !== null)
                    <circle class="wp-sense-course__dot" cx="{{ $curve['dot'][0] }}" cy="{{ $curve['dot'][1] }}" r="3" />
                @else
                    <path class="wp-sense-course__area" d="{{ $curve['area'] }}" />
                    <path class="wp-sense-course__line" d="{{ $curve['line'] }}" fill="none" />
                @endif
            @endforeach
            <line class="wp-sense-course__limit wp-sense-stroke--{{ $highTone }}" x1="{{ $left }}" y1="{{ $highY }}" x2="{{ $left + $plotWidth }}" y2="{{ $highY }}" />
            @if ($lowY !== null)
                <line class="wp-sense-course__limit wp-sense-stroke--{{ $lowTone }}" x1="{{ $left }}" y1="{{ $lowY }}" x2="{{ $left + $plotWidth }}" y2="{{ $lowY }}" />
            @endif
            @if ($peak !== null)
                <line class="wp-sense-course__peak-drop" x1="{{ $peak['x'] }}" y1="{{ $peak['y'] }}" x2="{{ $peak['x'] }}" y2="{{ $bottom }}" />
                <circle @class(['wp-sense-course__peak', 'wp-sense-fill--'.$peak['tone'] => $peak['outside']]) cx="{{ $peak['x'] }}" cy="{{ $peak['y'] }}" r="5" />
                <g class="wp-sense-course__card">
                    <rect x="{{ $peak['card_x'] }}" y="{{ $peak['card_y'] }}" width="{{ $peak['width'] }}" height="{{ $peak['height'] }}" rx="8" />
                    <text @class(['wp-sense-course__card-value', 'wp-sense-fill--'.$peak['tone'] => $peak['outside']]) x="{{ $peak['card_x'] + 10 }}" y="{{ $peak['card_y'] + 17 }}">{{ $peak['outside'] ? '⚠ ' : '' }}{{ $peak['value'] }}</text>
                    <text class="wp-sense-course__card-time" x="{{ $peak['card_x'] + 10 }}" y="{{ $peak['card_y'] + 32 }}">{{ $peak['time'] }}</text>
                </g>
            @endif
        </svg>
    @endif
</div>
