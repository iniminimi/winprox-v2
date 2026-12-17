<span class="wp-roster-color-preview {{ $type->color->hasFill() ? 'wp-roster-cell--'.$type->color->value : '' }}" aria-hidden="true"></span>
<div class="wp-stack-tight">
    <p class="wp-issue-card-title"><strong>{{ $type->code }}</strong> {{ $type->label }}</p>
    <p class="wp-issue-card-meta">
        {{ __('time.schedule.types.kinds.'.$type->kind->value) }}
        @if ($type->kind->isWork())
            · {{ $type->start_time }}–{{ $type->end_time }} · {{ __('time.schedule.types.break') }} {{ $type->break_minutes }}
            @if ($type->hasGlide())
                · {{ $type->glideLabel() }}
                @if ($type->planned_minutes !== null)
                    · {{ __('time.schedule.types.planned_hours') }} {{ \App\Support\Time\WorkDurationFormatter::compact((int) $type->planned_minutes) }}
                @else
                    · <span class="wp-error" data-wp-type-planned-missing>{{ __('time.schedule.types.planned_hours_missing') }}</span>
                @endif
            @endif
        @endif
        @if ($type->is_replacement_pool)
            · {{ __('time.shift_types.pool') }}
        @endif
    </p>
</div>
