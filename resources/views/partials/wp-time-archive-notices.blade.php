@if ($timeArchiveYear)
    <div class="wp-card wp-card-pad wp-stack-tight">
        <p class="wp-text-body"><strong>{{ __('dashboard.time_archives.year_title') }}</strong></p>
        <p class="wp-muted">{{ __('dashboard.time_archives.year_body', ['year' => $timeArchiveYear]) }}</p>
        @if ($canOpenSubscription)
            <div class="wp-cluster wp-cluster--tight">
                <a href="{{ route('subscription.index') }}" class="btn btn--ghost btn--sm">
                    {{ __('dashboard.time_archives.year_cta') }}
                </a>
            </div>
        @endif
    </div>
@endif

@if ($timeArchivePhotoLastDay ?? null)
    <div class="wp-card wp-card-pad wp-stack-tight">
        <p class="wp-text-body"><strong>{{ __('dashboard.time_archives.photos_title') }}</strong></p>
        <p class="wp-muted">{{ __('dashboard.time_archives.photos_body', ['date' => $timeArchivePhotoLastDay]) }}</p>
        @if ($canOpenSubscription)
            <div class="wp-cluster wp-cluster--tight">
                <a href="{{ route('subscription.index') }}" class="btn btn--ghost btn--sm">
                    {{ __('dashboard.time_archives.photos_cta') }}
                </a>
            </div>
        @endif
    </div>
@endif

@if ($measurementArchiveNotice ?? null)
    <div @class(['wp-card wp-card-pad wp-stack-tight', 'wp-card--prio-pulse' => $measurementArchiveNotice['expiring']])>
        @if ($measurementArchiveNotice['expiring'])
            <p class="wp-text-body"><strong>{{ __('dashboard.measurement_archives.expiring_title') }}</strong></p>
            <p class="wp-muted">{{ __('dashboard.measurement_archives.expiring_body', ['from' => $measurementArchiveNotice['from'], 'to' => $measurementArchiveNotice['to'], 'date' => $measurementArchiveNotice['last_day']]) }}</p>
        @else
            <p class="wp-text-body"><strong>{{ __('dashboard.measurement_archives.ready_title') }}</strong></p>
            <p class="wp-muted">{{ __('dashboard.measurement_archives.ready_body', ['from' => $measurementArchiveNotice['from'], 'to' => $measurementArchiveNotice['to'], 'date' => $measurementArchiveNotice['last_day']]) }}</p>
        @endif
        <div class="wp-cluster wp-cluster--tight">
            <a href="{{ route('subscription.index') }}" class="btn btn--ghost btn--sm">
                {{ __('dashboard.measurement_archives.cta') }}
            </a>
        </div>
    </div>
@endif
