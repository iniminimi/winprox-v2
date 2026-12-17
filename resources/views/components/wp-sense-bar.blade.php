@props([
    'percent' => null,
])

<svg class="wp-sense-bar" viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true">
    <rect class="wp-sense-bar__track" x="0" y="0" width="100" height="8" rx="4" />
    @if ($percent !== null && $percent > 0)
        <rect class="wp-sense-bar__fill" x="0" y="0" width="{{ max(0, min(100, (float) $percent)) }}" height="8" rx="4" />
    @endif
</svg>
