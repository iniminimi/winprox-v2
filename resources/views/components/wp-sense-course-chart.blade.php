@props([
    'course',
    'labels' => [],
])

@php
    $values = array_map(fn (array $point): ?float => $point['value'], $course->points);
    $count = count($values);
    $width = 640;
    $height = 240;
    $left = 56;
    $top = 28;
    $plotWidth = $width - $left - 16;
    $plotHeight = $height - $top - 20;
    [$min, $max] = \App\Support\Sense\SenseChart::range($values, [$course->low, $course->high, $course->peakValue]);
    $path = \App\Support\Sense\SenseChart::path($values, $left, $top, $plotWidth, $plotHeight, $min, $max);
    $limits = array_values(array_filter([$course->low, $course->high], fn (?float $limit): bool => $limit !== null));

    $peakX = null;
    $peakY = null;
    if ($course->peakValue !== null && $course->peakAt !== null && $count > 0) {
        $first = $course->points[0]['at'];
        $index = (int) floor($first->diffInMinutes($course->peakAt) / max(1, $course->bucketMinutes));
        $peakX = \App\Support\Sense\SenseChart::x(min(max($index, 0), $count - 1), $count, $left, $plotWidth);
        $peakY = \App\Support\Sense\SenseChart::y($course->peakValue, $min, $max, $top, $plotHeight);
    }
    $peakLabel = $course->peakValue !== null && $course->peakAt !== null
        ? __('sense.overview.course.peak', [
            'value' => \App\Support\Sense\SenseNumber::withUnit($course->metric, $course->peakValue),
            'when' => \App\Support\Sense\SenseBands::whenLabel($course->peakAt),
        ])
        : null;
@endphp

<div class="wp-sense-course">
    @if ($path === '')
        <p class="wp-muted">{{ __('sense.readings.empty') }}</p>
    @else
        <svg
            class="wp-sense-course__svg"
            viewBox="0 0 {{ $width }} {{ $height }}"
            role="img"
            aria-label="{{ __('sense.overview.course.aria', ['metric' => __($course->metric->labelKey())]) }}"
        >
            <line class="wp-sense-course__axis" x1="{{ $left }}" y1="{{ $top + $plotHeight }}" x2="{{ $left + $plotWidth }}" y2="{{ $top + $plotHeight }}" />
            <text class="wp-sense-course__tick" x="{{ $left - 8 }}" y="{{ $top + 4 }}" text-anchor="end">{{ \App\Support\Sense\SenseNumber::format($max, $course->metric->isCeiling() ? 0 : 1) }}</text>
            <text class="wp-sense-course__tick" x="{{ $left - 8 }}" y="{{ $top + $plotHeight }}" text-anchor="end">{{ \App\Support\Sense\SenseNumber::format($min, $course->metric->isCeiling() ? 0 : 1) }}</text>
            @foreach ($limits as $limit)
                @php($limitY = \App\Support\Sense\SenseChart::y($limit, $min, $max, $top, $plotHeight))
                <line class="wp-sense-course__limit" x1="{{ $left }}" y1="{{ $limitY }}" x2="{{ $left + $plotWidth }}" y2="{{ $limitY }}" />
                <text class="wp-sense-course__limit-label" x="{{ $left + $plotWidth }}" y="{{ $limitY - 5 }}" text-anchor="end">{{ __('sense.overview.course.limit', ['value' => \App\Support\Sense\SenseNumber::withUnit($course->metric, $limit)]) }}</text>
            @endforeach
            <path class="wp-sense-course__line" d="{{ $path }}" fill="none" />
            @if ($peakX !== null && $peakY !== null)
                <circle class="wp-sense-course__peak" cx="{{ $peakX }}" cy="{{ $peakY }}" r="5">
                    <title>{{ $peakLabel }}</title>
                </circle>
                <text
                    class="wp-sense-course__peak-label"
                    x="{{ $peakX }}"
                    y="{{ max($peakY - 10, 12) }}"
                    text-anchor="{{ $peakX > $left + ($plotWidth * 0.75) ? 'end' : ($peakX < $left + ($plotWidth * 0.25) ? 'start' : 'middle') }}"
                >{{ $peakLabel }}</text>
            @endif
        </svg>
        <div class="wp-sense-course__labels">
            @foreach ($labels as $label)
                <span>{{ $label }}</span>
            @endforeach
        </div>
    @endif
</div>
