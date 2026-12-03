{{-- Pollt apart: zo zie je live dat de camera op wifi komt. --}}
<div wire:poll.5s.visible class="wp-cluster wp-cluster--wrap">
    @if ($state)
        <span class="wp-pill wp-pill--xs wp-pill--{{ $state['status']->pill() }}">
            {{ __('ops.devices.camera_status_'.$state['status']->value, [
                'time' => $state['flashed_at']?->timezone(config('app.timezone'))->format('d/m/Y H:i') ?? '',
            ]) }}
        </span>
        @php
            $parts = array_filter([$state['camera_id'], $state['place'], $state['tenant']]);
            if ($state['last_seen']) {
                $parts[] = __($state['status'] === \App\Enums\CameraLinkStatus::Offline ? 'ops.devices.camera_offline_since' : 'ops.devices.camera_last_seen', [
                    'time' => $state['last_seen']->timezone(config('app.timezone'))->format('d/m/Y H:i:s'),
                    'ago' => $state['last_seen']->diffForHumans(),
                ]);
            }
        @endphp
        @if ($parts !== [])
            <span class="wp-muted wp-text-sm">{{ implode(' · ', $parts) }}</span>
        @endif
    @endif
</div>
