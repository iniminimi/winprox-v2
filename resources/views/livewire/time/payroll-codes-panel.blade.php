<div class="wp-stack">
    <div class="wp-flash wp-flash--warning">{{ __('time.payroll_codes.org_warning') }}</div>

    @if (session('payroll_codes_flash'))
        <div class="wp-flash wp-flash--success">{{ session('payroll_codes_flash') }}</div>
    @endif

    @can('create', \App\Models\PayrollCode::class)
        <form wire:submit="saveRequiredFrom" class="wp-card wp-card-pad wp-stack-tight">
            <label class="wp-label" for="payroll-required-from">{{ __('time.payroll_codes.required_from') }}</label>
            <div class="wp-cluster">
                <input id="payroll-required-from" type="date" class="wp-input" wire:model="requiredFrom">
                <button type="submit" class="btn btn--ghost btn--sm">{{ __('common.button.save') }}</button>
            </div>
            <p class="wp-hint">{{ __('time.payroll_codes.required_from_hint') }}</p>
            @error('requiredFrom') <p class="wp-error">{{ $message }}</p> @enderror
        </form>
    @endcan

    <div class="wp-card wp-card-pad wp-stack">
        <div class="wp-cluster wp-cluster--wrap">
            <p class="wp-grow wp-muted">{{ __('time.payroll_codes.intro') }}</p>
            @can('create', \App\Models\PayrollCode::class)
                <button type="button" class="btn btn--primary btn--sm" wire:click="openCreate">{{ __('time.payroll_codes.add') }}</button>
            @endcan
        </div>
        <div class="wp-list wp-list--entity-rows">
            @forelse ($codes as $payrollCode)
                <div class="wp-issue-row" wire:key="payroll-code-{{ $payrollCode->id }}">
                    <div class="wp-grow wp-cluster wp-cluster--tight">
                        <strong>{{ $payrollCode->code }}</strong>
                        <span>{{ $payrollCode->label }}</span>
                        <span class="wp-muted">· {{ __('time.schedule.types.kinds.'.$payrollCode->kind->value) }}</span>
                    </div>
                    <div class="wp-cluster wp-cluster--wrap">
                        <span class="wp-pill {{ $payrollCode->is_active ? 'wp-pill--done' : 'wp-pill--closed' }}">
                            {{ $payrollCode->is_active ? __('time.shift_types.status.active') : __('time.shift_types.status.inactive') }}
                        </span>
                        @can('update', $payrollCode)
                            <button type="button" class="btn btn--ghost btn--sm" wire:click="openEdit({{ $payrollCode->id }})">{{ __('common.button.edit') }}</button>
                            <button type="button" class="btn btn--ghost btn--sm" wire:click="toggleActive({{ $payrollCode->id }})">
                                {{ $payrollCode->is_active ? __('time.schedule.types.deactivate') : __('time.schedule.types.activate') }}
                            </button>
                        @endcan
                    </div>
                </div>
            @empty
                <p class="wp-muted">{{ __('time.payroll_codes.empty') }}</p>
            @endforelse
        </div>
    </div>

    @if ($showModal)
        <x-wp-modal closeMethod="closeModal">
            <form wire:submit="save" class="wp-card wp-card-pad wp-stack wp-modal-card wp-modal-card--wide">
                <div class="wp-modal-head">
                    <h2 class="wp-h2">{{ $editingId ? __('time.payroll_codes.edit') : __('time.payroll_codes.add') }}</h2>
                    <x-wp-modal-close wire:click="closeModal" />
                </div>
                <div class="wp-field">
                    <label class="wp-label" for="payroll-code">{{ __('time.payroll_codes.code') }}</label>
                    <input id="payroll-code" class="wp-input" wire:model="code" maxlength="{{ \App\Models\PayrollCode::CODE_MAX }}" @disabled($codeLocked)>
                    @if ($codeLocked)
                        <p class="wp-hint">{{ __('time.payroll_codes.code_locked') }}</p>
                    @endif
                    @error('code') <p class="wp-error">{{ $message }}</p> @enderror
                </div>
                <div class="wp-field">
                    <label class="wp-label" for="payroll-label">{{ __('time.payroll_codes.label') }}</label>
                    <input id="payroll-label" class="wp-input" wire:model="label" maxlength="{{ \App\Models\PayrollCode::LABEL_MAX }}">
                    @error('label') <p class="wp-error">{{ $message }}</p> @enderror
                </div>
                <div class="wp-field">
                    <label class="wp-label" for="payroll-kind">{{ __('time.payroll_codes.kind') }}</label>
                    <select id="payroll-kind" class="wp-select" wire:model="kind" @disabled($codeLocked)>
                        @foreach ($kinds as $kindOption)
                            <option value="{{ $kindOption->value }}">{{ __('time.schedule.types.kinds.'.$kindOption->value) }}</option>
                        @endforeach
                    </select>
                    @error('kind') <p class="wp-error">{{ $message }}</p> @enderror
                </div>
                <div class="wp-field">
                    <label class="wp-label" for="payroll-description">{{ __('time.payroll_codes.description') }}</label>
                    <textarea id="payroll-description" class="wp-textarea" rows="2" maxlength="500" wire:model="description"></textarea>
                    @error('description') <p class="wp-error">{{ $message }}</p> @enderror
                </div>
                <div class="wp-cluster">
                    <button type="button" class="btn btn--surface" wire:click="closeModal">{{ __('common.button.cancel') }}</button>
                    <button type="submit" class="btn btn--primary">{{ __('common.button.save') }}</button>
                </div>
            </form>
        </x-wp-modal>
    @endif
</div>
