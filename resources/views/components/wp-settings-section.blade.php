@props([
    'title',
    'titleId' => null,
    'lead' => null,
    'openByDefault' => false,
])

{{-- Klapt vanzelf open als de #anker in de URL binnen deze rubriek valt. --}}
<div
    {{ $attributes->merge(['class' => 'wp-card wp-card-pad wp-stack-tight wp-settings-section']) }}
    x-data="{ open: @js((bool) $openByDefault) }"
    x-init="const hashTarget = window.location.hash.length > 1 ? document.getElementById(window.location.hash.slice(1)) : null; if (hashTarget && $el.contains(hashTarget)) { open = true; $nextTick(() => hashTarget.scrollIntoView({ block: 'start' })); }"
>
    <button
        type="button"
        @class(['wp-settings-section-toggle', 'wp-settings-section-toggle--stacked' => filled($lead)])
        @click="open = !open"
        :aria-expanded="open"
    >
        <x-wp-icon name="chevron-down" class="wp-disclosure-chevron" x-bind:class="{ 'is-open': open }" />
        @if (filled($lead))
            <span class="wp-grow wp-stack-tight">
                <h2 @if ($titleId) id="{{ $titleId }}" @endif class="wp-section-title">{{ $title }}</h2>
                <span class="wp-muted wp-text-sm">{{ $lead }}</span>
            </span>
        @else
            <h2 @if ($titleId) id="{{ $titleId }}" @endif class="wp-section-title">{{ $title }}</h2>
        @endif
    </button>
    <div class="wp-disclosure-panel wp-stack-tight" x-show="open" x-cloak>
        {{ $slot }}
    </div>
</div>
