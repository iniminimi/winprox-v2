{{-- Eén uitrol in Updates op afstand (bovenaan of onder Oude flashes); \$row komt uit ListOtaOverviewAction. --}}
@php($rollout = $row['rollout'])
<div class="wp-list-row" wire:key="ota-rollout-{{ $rollout->id }}">
    <div class="wp-grow wp-stack-tight">
        <p class="wp-text-body"><strong>{{ $rollout->release?->variant->label() }} {{ $rollout->release?->version }}</strong>
            @if ($row['done'])
                <span class="wp-pill wp-pill--done">{{ __('ops.ota.rollout_done') }}</span>
            @else
                <span @class(['wp-pill', 'wp-pill--progress' => $rollout->isActive(), 'wp-pill--closed' => ! $rollout->isActive()])>{{ __('ops.ota.rollout_status.'.$rollout->status->value) }}</span>
            @endif
        </p>
        @if ($rollout->mode)
            <p class="wp-muted wp-text-sm">{{ __('ops.ota.rollout_start.'.$rollout->mode->value, ['date' => $rollout->starts_at?->timezone($tz)->format('d/m/Y H:i')]) }}</p>
            @if ($rollout->mode === \App\Enums\FirmwareRolloutMode::Device)
                <p class="wp-text-sm">{{ __('ops.ota.rollout_device', ['serial' => $rollout->devices->first()?->serial_number ?? '—']) }}</p>
            @elseif ($row['done'])
                @if ($row['offline'] > 0)
                    <p class="wp-text-sm">{{ trans_choice('ops.ota.rollout_done_offline', $row['offline'], ['count' => $row['offline']]) }}</p>
                @endif
            @elseif ($rollout->isActive())
                @if ($rollout->phase === 1)
                    <p class="wp-text-sm">{{ __('ops.ota.phase_test', ['ok' => $row['testsOk'], 'total' => $row['tests']]) }}</p>
                @elseif ($rollout->next_batch_at)
                    <p class="wp-text-sm">{{ __('ops.ota.phase_customers', ['batches' => $rollout->batches_released, 'size' => $rollout->batch_size, 'next' => $rollout->next_batch_at->timezone($tz)->format('d/m/Y H:i')]) }}</p>
                @else
                    <p class="wp-text-sm">{{ __('ops.ota.phase_all_offered', ['batches' => $rollout->batches_released]) }}</p>
                @endif
            @endif
        @endif
        <p class="wp-muted wp-text-sm">{{ __('ops.ota.rollout_counts', ['updated' => $row['updated'], 'waiting' => $row['waiting'], 'problems' => $row['problems'], 'offline' => $row['offline']]) }}</p>
        @if ($rollout->stopped_reason)
            <p class="wp-muted wp-text-sm">{{ __($rollout->stopped_by ? 'ops.ota.stopped_reason' : 'ops.ota.auto_stopped_reason', ['reason' => $rollout->stopped_reason]) }}</p>
        @endif
    </div>
    @if ($rollout->isActive() && ! $row['done'])
        <button type="button" class="btn btn--surface btn--sm" wire:click="stopRollout({{ $rollout->id }})">{{ __('ops.ota.rollout_stop') }}</button>
    @endif
</div>
