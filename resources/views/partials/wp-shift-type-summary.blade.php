<span class="wp-roster-color-preview {{ $type->color->hasFill() ? 'wp-roster-cell--'.$type->color->value : '' }}" aria-hidden="true"></span>
<div class="wp-stack-tight wp-grow">
    <p class="wp-issue-card-title"><strong>{{ $type->code }}</strong> {{ $type->label }}</p>
    <p class="wp-issue-card-meta wp-issue-card-meta--wrap">
        {{ __('time.schedule.types.kinds.'.$type->kind->value) }}
        @if ($type->kind->isWork())
            · {{ $type->start_time }}–{{ $type->end_time }} · {{ __('time.schedule.types.break') }} {{ $type->break_minutes }}
            @if ($type->hasGlide())
                · {{ $type->glideLabel() }}
            @endif
        @endif
        @if ($type->is_replacement_pool)
            · {{ __('time.shift_types.pool') }}
        @endif
    </p>
    @if ($type->kind->isWork() && $type->hasGlide())
        <p class="wp-issue-card-meta wp-issue-card-meta--wrap">
            @if ($type->planned_minutes !== null)
                <span class="wp-pill wp-pill--xs wp-pill--closed" data-wp-type-planned-hours>{{ __('time.schedule.types.planned_hours') }} {{ \App\Support\Time\WorkDurationFormatter::compact((int) $type->planned_minutes) }}</span>
            @else
                <span class="wp-pill wp-pill--xs wp-pill--danger" data-wp-type-planned-missing>{{ __('time.schedule.types.planned_hours_missing') }}</span>
            @endif
        </p>
    @endif
</div>
