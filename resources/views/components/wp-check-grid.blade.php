@props([
    // [id => label]; volgorde blijft behouden.
    'options' => [],
    // Livewire-eigenschap (array van ids), bv. typeLocationIds.
    'model',
    'live' => false,
    // Optioneel [id => korte toelichting], klein en gedempt achter het label.
    'hints' => [],
    // Alle vinkjes alleen-lezen (bv. geen recht om te wijzigen).
    'disabled' => false,
    // Optioneel: ids die de server al aangevinkt rendert (naast wire:model).
    'selected' => null,
    // Vanaf zoveel opties krijgt de lijst een vaste hoogte met scrollbalk.
    'scrollFrom' => 9,
    'keyPrefix' => null,
])

@php
    $options = collect($options);
    $hints = collect($hints);
    $wireModel = $live ? 'wire:model.live' : 'wire:model';
    $keyPrefix ??= \Illuminate\Support\Str::kebab($model);
    $selectedIds = $selected !== null ? array_map('strval', (array) $selected) : null;
@endphp

{{-- Meervoudige keuze met vinkjes (locaties, teams, categorieën, meetvelden):
     twee kolommen, op smal scherm één; lange lijsten scrollen. --}}
<div {{ $attributes->class(['wp-form-grid-2', 'wp-check-grid', 'wp-check-grid--scroll' => $options->count() >= $scrollFrom]) }}>
    @foreach ($options as $value => $label)
        <label class="wp-check" wire:key="{{ $keyPrefix }}-{{ $value }}">
            <input
                type="checkbox"
                value="{{ $value }}"
                {{ $wireModel }}="{{ $model }}"
                @disabled($disabled)
                @if ($selectedIds !== null && in_array((string) $value, $selectedIds, true)) checked @endif
            >
            <span>
                {{ $label }}
                @if ($hints->has($value))
                    <span class="wp-muted wp-text-sm">({{ $hints->get($value) }})</span>
                @endif
            </span>
        </label>
    @endforeach
</div>
