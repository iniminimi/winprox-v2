<div class="wp-card wp-card-pad wp-stack-tight wp-card--prio-pulse" role="status">
    @foreach ($pending as $release)
        <p class="wp-text-body"><strong>{{ __('ops.ota.reminder_pending', ['release' => $release->variant->label().' '.__('ops.ota.version_word').' '.$release->version]) }}</strong></p>
    @endforeach
    @foreach ($stopped as $rollout)
        <p class="wp-text-body"><strong>{{ __('ops.ota.reminder_stopped', ['release' => $rollout->release?->variant->label().' '.__('ops.ota.version_word').' '.$rollout->release?->version]) }}</strong></p>
    @endforeach
    <div>
        <a href="{{ route('platform.devices') }}" class="btn btn--primary btn--sm">{{ __('ops.ota.reminder_button') }}</a>
    </div>
</div>
