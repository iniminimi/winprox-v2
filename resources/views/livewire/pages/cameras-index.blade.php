<div class="wp-stack">
    <div class="wp-page-head">
        <div class="wp-grow wp-stack-tight">
            <x-wp-page-head-title
                icon="camera"
                :title="__('camera.index.title')"
                help-page="cameras.index"
                :subtitle="__('camera.index.subtitle')"
            />
        </div>
    </div>

    <div class="wp-card wp-card-pad wp-stack">
        <div class="wp-filter-cell">
            <span class="wp-filter-inline-label">{{ __('camera.index.filter_label') }}</span>
            <select id="cameras-location-filter" class="wp-select wp-select--compact" wire:model.live="locationFilter" aria-label="{{ __('camera.index.location') }}">
                <option value="">{{ __('camera.index.all_locations') }}</option>
                @foreach ($locations as $location)
                    <option value="{{ $location->id }}">{{ $location->name ?: $location->address }}</option>
                @endforeach
            </select>
            <span class="wp-pill wp-pill--closed">{{ __('camera.index.count', ['count' => $cameras->total()]) }}</span>
        </div>

        <div class="wp-list wp-list--entity-rows">
            @forelse ($cameras as $camera)
                @php($row = $this->row($camera))
                <div class="wp-issue-row" wire:key="camera-{{ $camera->id }}">
                    <div class="wp-grow wp-stack-tight">
                        @if ($row['href'] !== null)
                            <a href="{{ $row['href'] }}" class="wp-issue-row-link wp-stack-tight">
                                <p class="wp-issue-card-title">{{ $row['name'] }}</p>
                                <p class="wp-issue-card-meta">{{ $row['meta'] }}</p>
                            </a>
                        @endif
                    </div>
                    <div class="wp-cluster wp-cluster--tight">
                        <span class="wp-pill wp-pill--{{ $row['linked'] ? 'done' : 'closed' }}">
                            {{ $row['linked'] ? __('camera.index.linked') : __('camera.index.unlinked') }}
                        </span>
                    </div>
                </div>
            @empty
                <p class="wp-muted">{{ __('camera.index.empty') }}</p>
            @endforelse
        </div>

        @if ($cameras->hasPages())
            <div class="wp-pagination">
                {{ $cameras->links() }}
            </div>
        @endif
    </div>
</div>
