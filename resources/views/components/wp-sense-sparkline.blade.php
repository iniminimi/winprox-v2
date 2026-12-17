@props([
    'values' => [],
])

@php
    [$min, $max] = \App\Support\Sense\SenseChart::range($values);
    $path = \App\Support\Sense\SenseChart::path($values, 2, 2, 116, 28, $min, $max);
@endphp

<svg class="wp-sense-spark" viewBox="0 0 120 32" preserveAspectRatio="none" aria-hidden="true">
    @if ($path !== '')
        <path class="wp-sense-spark__line" d="{{ $path }}" fill="none" vector-effect="non-scaling-stroke" />
    @endif
</svg>
