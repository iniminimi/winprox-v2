@props([
    'values' => [],
])

@php
    // Uurgemiddelden over 24 uur; uren zonder meting worden overbrugd.
    $values = array_values(array_filter($values, fn (?float $value): bool => $value !== null));
    $scale = \App\Support\Sense\SenseChart::scale($values, [], false, 2);
    $curves = \App\Support\Sense\SenseChart::curves($values, 0, 4, 200, 36, $scale['min'], $scale['max']);
@endphp

<svg class="wp-sense-spark" viewBox="0 0 200 40" preserveAspectRatio="none" aria-hidden="true">
    @foreach (array_filter($curves, fn (array $curve): bool => $curve['dot'] === null) as $curve)
        <path class="wp-sense-spark__area" d="{{ $curve['area'] }}" />
        <path class="wp-sense-spark__line" d="{{ $curve['line'] }}" fill="none" vector-effect="non-scaling-stroke" />
    @endforeach
</svg>
