@props([
    // [id => label]; volgorde blijft behouden.
    'options' => [],
    // Livewire-eigenschap (array van ids), bv. typeLocationIds.
    'model',
    'live' => false,
    // Vanaf zoveel opties krijgt de lijst een vaste hoogte met scrollbalk.
    'scrollFrom' => 9,
    'keyPrefix' => null,
])

@php
    $options = collect($options);
    $wireModel = $live ? 'wire:model.live' : 'wire:model';
    $keyPrefix ??= \Illuminate\Support\Str::kebab($model);
@endphp

{{-- Meervoudige keuze (bv. locaties): vinkjes in twee kolommen, op smal scherm één. --}}
<div {{ $attributes->class(['wp-form-grid-2', 'wp-check-grid', 'wp-check-grid--scroll' => $options->count() >= $scrollFrom]) }}>
    @foreach ($options as $value => $label)
        <label class="wp-check" wire:key="{{ $keyPrefix }}-{{ $value }}">
            <input type="checkbox" value="{{ $value }}" {{ $wireModel }}="{{ $model }}">
            <span>{{ $label }}</span>
        </label>
    @endforeach
</div>
