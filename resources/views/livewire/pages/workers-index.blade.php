<div class="wp-stack" data-manual-capture="workers-index">
    <div class="wp-page-head">
        <div class="wp-grow wp-stack-tight">
            <x-wp-page-head-title
                icon="persons"
                :title="__('team.workers_index.title')"
                help-page="team.workers_index"
                :subtitle="__('team.workers_index.subtitle')"
            />
        </div>
    </div>

    <div class="wp-card wp-card-pad wp-stack">
        <div class="wp-filter-cell">
            <span class="wp-filter-inline-label">{{ __('team.workers_index.filters.label') }}</span>
            <input
                type="search"
                class="wp-input wp-input--compact"
                wire:model.live.debounce.300ms="search"
                placeholder="{{ __('team.workers_index.filters.search') }}"
                aria-label="{{ __('team.workers_index.filters.search') }}"
            >
            <select class="wp-select wp-select--compact" wire:model.live="teamFilter" aria-label="{{ __('team.workers_index.filters.team') }}">
                <option value="">{{ __('team.workers_index.filters.all_teams') }}</option>
                @foreach ($teams as $team)
                    <option value="{{ $team->id }}">{{ $team->name }}</option>
                @endforeach
            </select>
            <select class="wp-select wp-select--compact" wire:model.live="locationFilter" aria-label="{{ __('team.workers_index.filters.location') }}">
                <option value="">{{ __('team.workers_index.filters.all_locations') }}</option>
                @foreach ($locations as $location)
                    <option value="{{ $location->id }}">{{ $location->name ?: $location->address }}</option>
                @endforeach
            </select>
            <button
                type="button"
                wire:click="$toggle('followUpOnly')"
                @class(['btn', 'btn--ghost', 'btn--sm'])
                aria-pressed="{{ $followUpOnly ? 'true' : 'false' }}"
            >
                {{ __('team.workers_index.filters.follow_up') }}
            </button>
            <select class="wp-select wp-select--compact" wire:model.live="activeFilter" aria-label="{{ __('team.workers_index.filters.status') }}">
                <option value="all">{{ __('team.workers_index.filters.all_statuses') }}</option>
                <option value="active">{{ __('team.workers.active') }}</option>
                <option value="inactive">{{ __('team.workers.inactive') }}</option>
            </select>
            <span class="wp-pill wp-pill--closed">{{ __('team.workers_index.filters.count', ['count' => $workers->total()]) }}</span>
        </div>

        <div class="wp-list wp-list--entity-rows">
            @forelse ($workers as $worker)
                <div class="wp-issue-row" wire:key="worker-{{ $worker->id }}">
                    <div class="wp-data-row-identity wp-grow">
                        <x-wp-worker-avatar :worker="$worker" size="sm" :tone="$worker->is_active ? 'present' : 'absent'" />
                        <div class="wp-grow wp-stack-tight">
                            <a
                                href="{{ route('team.index', ['section' => 'teams', 'worker' => $worker->id]) }}"
                                class="wp-issue-row-link wp-stack-tight"
                            >
                                <p class="wp-issue-card-title">{{ $worker->displayName() }}</p>
                                <p class="wp-issue-card-meta">
                                    {{ __('team.workers_index.row.meta', [
                                        'team' => $worker->team?->name ?? '—',
                                        'locations' => $worker->clocksAllLocations()
                                            ? __('team.workers_index.row.all_locations')
                                            : ($worker->locations->pluck('name')->filter()->join(', ') ?: '—'),
                                    ]) }}
                                </p>
                            </a>
                        </div>
                    </div>

                    <div class="wp-cluster wp-cluster--tight">
                        @if ($canEditContent && $worker->internal_team_id && $worker->active_team_documents_count > 0)
                            <x-wp-tooltip class="wp-tooltip--below" :text="__('team.library.manage_documents')">
                                <a
                                    href="{{ route('team.show', ['internalTeam' => $worker->internal_team_id, 'worker' => $worker->id, 'library' => 'documents']) }}#team-documents-{{ $worker->internal_team_id }}"
                                    class="wp-pill wp-pill--new"
                                    aria-label="{{ __('team.library.manage_documents') }}"
                                >
                                    {{ trans_choice('team.library.worker_documents_count', $worker->active_team_documents_count, ['count' => $worker->active_team_documents_count]) }}
                                </a>
                            </x-wp-tooltip>
                        @endif
                        @if ($canEditContent && $worker->internal_team_id && $worker->active_team_announcements_count > 0)
                            <x-wp-tooltip class="wp-tooltip--below" :text="__('team.library.manage_announcements')">
                                <a
                                    href="{{ route('team.show', ['internalTeam' => $worker->internal_team_id, 'worker' => $worker->id, 'library' => 'announcements']) }}#team-announcements-{{ $worker->internal_team_id }}"
                                    class="wp-pill wp-pill--new"
                                    aria-label="{{ __('team.library.manage_announcements') }}"
                                >
                                    {{ trans_choice('team.library.worker_announcements_count', $worker->active_team_announcements_count, ['count' => $worker->active_team_announcements_count]) }}
                                </a>
                            </x-wp-tooltip>
                        @endif
                        @if ($worker->needs_admin_follow_up)
                            <span class="wp-pill wp-pill--new">{{ __('team.workers_index.follow_up') }}</span>
                        @endif
                        @if ($worker->user_id)
                            <span class="wp-pill wp-pill--progress">{{ __('team.workers_index.linked_user') }}</span>
                        @endif
                        <span class="wp-pill wp-pill--{{ $worker->is_active ? 'done' : 'closed' }}">
                            {{ $worker->is_active ? __('team.workers.active') : __('team.workers.inactive') }}
                        </span>
                    </div>
                </div>
            @empty
                <p class="wp-muted">{{ __('team.workers_index.empty') }}</p>
            @endforelse
        </div>

        @if ($workers->hasPages())
            <div class="wp-pagination">
                {{ $workers->links() }}
            </div>
        @endif
    </div>
</div>
