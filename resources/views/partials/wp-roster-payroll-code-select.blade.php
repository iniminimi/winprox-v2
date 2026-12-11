{{--
    Keuzelijst looncode voor een afwezigheidsblok (dag-editor en correctie).
    Toont enkel codes van de soort van het gekozen type; een inactieve code
    die al gekozen is blijft zichtbaar.
    Params: $model (wire:model), $typeId, $selected, $types, $codes, $required, $disabled
--}}
@php
    $codeType = collect($types)->firstWhere('id', (int) $typeId);
    $codeKind = $codeType['kind'] ?? null;
    $codeOptions = collect($codes)
        ->filter(fn (array $code) => $code['kind'] === $codeKind
            && ($code['active'] || (int) $code['id'] === (int) $selected))
        ->values();
    $codeDefaultId = (int) ($codeType['default_payroll_code_id'] ?? 0);
    $codeMissing = $required && ($selected === null || $selected === '');
@endphp
@if ($codeKind !== null)
    <select
        class="wp-select @if ($codeMissing) wp-select--warning @endif"
        wire:model="{{ $model }}"
        aria-label="{{ __('time.payroll_codes.picker_label') }}"
        title="{{ $codeMissing ? __('time.payroll_codes.missing.cell_title') : __('time.payroll_codes.picker_label') }}"
        @disabled($disabled ?? false)
    >
        <option value="">{{ __('time.payroll_codes.none') }}</option>
        @foreach ($codeOptions as $code)
            <option value="{{ $code['id'] }}">
                {{ $code['code'] }} — {{ $code['label'] }}@if ((int) $code['id'] === $codeDefaultId) ({{ __('time.payroll_codes.default_label') }})@endif
            </option>
        @endforeach
    </select>
@endif
