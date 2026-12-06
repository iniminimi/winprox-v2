<div class="wp-stack wp-issues-page" data-manual-capture="{{ $inspectionRoundOnly ? 'inspection-rounds-list' : 'issues-list' }}">
    @if ($onboarding->showTeamsBanner())
        <x-wp-onboarding-banner stage="teams" />
    @elseif ($onboarding->showCategoriesBanner())
        <x-wp-onboarding-banner stage="categories" />
    @elseif ($onboarding->showLocationsBanner())
        <x-wp-onboarding-banner stage="locations" />
    @elseif ($onboarding->showUnitsBanner())
        <x-wp-onboarding-banner stage="units" />
    @elseif ($onboarding->showClockPointBanner())
        <x-wp-onboarding-banner stage="clock_point" />
    @else
        <div class="wp-page-head">
            <div class="wp-grow wp-stack-tight">
                <x-wp-page-head-title
                    :icon="$inspectionRoundOnly ? null : 'issues-list'"
                    :assistant-video="$inspectionRoundOnly ? asset('video/assistant_task.mp4') : null"
                    :assistant-video-loop="$inspectionRoundOnly"
                    :title="$inspectionRoundOnly ? __('issues.list.inspection_rounds') : __('issues.list.title')"
                    help-page="{{ $inspectionRoundOnly ? 'issues.inspection_rounds' : 'issues.list' }}"
                    :subtitle="$inspectionRoundOnly ? __('issues.list.subtitle_inspection_rounds') : __('issues.list.subtitle')"
                />
            </div>
            <div class="wp-cluster wp-page-actions">
                @if ($inspectionRoundOnly)
                    @can('createInspectionRound', \App\Models\Issue::class)
                        <button type="button" class="btn btn--primary btn--sm @if($total === 0) wp-badge-critical @endif" wire:click="openRoundCreateModal">
                            {{ __('issues.list.plan_round') }}
                        </button>
                    @endcan
                @else
                    <button type="button" class="btn btn--primary btn--sm @if($total === 0) wp-badge-critical @endif" wire:click="openCreateModal">
                        {{ __('issues.list.add') }}
                    </button>
                    @can('createInspectionRound', \App\Models\Issue::class)
                        <button type="button" class="btn btn--ghost btn--sm" wire:click="openRoundCreateModal">
                            {{ __('issues.list.plan_round') }}
                        </button>
                    @endcan
                @endif
                <a href="{{ route('briefing.print') }}" target="_blank" rel="noopener noreferrer" class="btn btn--ghost btn--sm">{{ __('issues.briefing') }}</a>
            </div>
        </div>

        @if (session('success'))
            <div class="wp-flash wp-flash--success">{{ session('success') }}</div>
        @endif

        @if($total > 0 || $hasFilters)
            <div class="wp-card wp-filter-panel">
                <div class="wp-filter-form">
                    <p class="wp-filter-form__title">{{ __('common.list.filters_title') }}</p>
                    <div class="wp-filter-cell">
                        <label class="wp-filter-inline-label" for="statusFilter">{{ __('issues.filter.status_label') }}</label>
                        <select id="statusFilter" class="wp-select" wire:model.defer="statusFilter">
                            <option value="">{{ __('issues.filter.status_all') }}</option>
                            @foreach ($statuses as $status)
                                <option value="{{ $status->value }}">{{ __($status->labelKey()) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="wp-filter-cell">
                        <label class="wp-filter-inline-label" for="teamFilter">{{ __('issues.filter.team_label') }}</label>
                        <select id="teamFilter" class="wp-select" wire:model.defer="teamFilter">
                            <option value="">{{ __('issues.filter.team_all') }}</option>
                            @foreach ($teams as $team)
                                <option value="{{ $team->id }}">{{ $team->localizedName() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="wp-filter-cell">
                        <label class="wp-filter-inline-label" for="perStatusLimit">{{ __('common.list.per_status_limit') }}</label>
                        <select id="perStatusLimit" class="wp-select" wire:model.live="perStatusLimit">
                            @foreach ($perStatusLimits as $limit)
                                <option value="{{ $limit }}">{{ $limit }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="wp-filter-cell wp-filter-cell--search">
                        <label class="wp-filter-inline-label" for="search">{{ __('issues.filter.search') }}</label>
                        <input type="search" id="search" class="wp-input" wire:model.defer="search"
                               placeholder="{{ __('issues.filter.search_placeholder') }}">
                    </div>
                    @unless ($inspectionRoundOnly)
                        <div class="wp-filter-cell wp-filter-cell--recurring">
                            <label class="wp-check">
                                <input type="checkbox" wire:model.defer="recurring">
                                {{ __('issues.filter.recurring_only') }}
                            </label>
                            @can('viewInspectionRounds', \App\Models\Issue::class)
                                <label class="wp-check">
                                    <input type="checkbox" wire:model.live="inspectionRoundOnly">
                                    {{ __('issues.filter.inspection_rounds_only') }}
                                </label>
                            @endcan
                        </div>
                    @else
                        <div class="wp-filter-cell">
                            <label class="wp-check">
                                <input type="checkbox" wire:model.defer="favoriteRoundsOnly">
                                {{ __('issues.filter.favorite_rounds_only') }}
                            </label>
                        </div>
                    @endunless
                    <div class="wp-filter-form__actions">
                        <button type="button" class="btn btn--primary btn--sm" wire:click="applyFilters">{{ __('issues.filter.apply') }}</button>
                        <x-wp-list-export :csv-url="$exportUrl" :print-url="$printUrl" />
                        @if ($hasFilters)
                            <button type="button" class="btn btn--ghost btn--sm" wire:click="resetFilters">{{ __('issues.filter.reset') }}</button>
                        @endif
                    </div>
                </div>
                @unless ($inspectionRoundOnly)
                    <p class="wp-hint wp-filter-panel-hint">{{ __('issues.filter.hint') }}</p>
                @endunless
            </div>
        @endif

        @forelse ($groups as $group)
            <section class="wp-status-block" wire:key="group-{{ $group['kind'] }}-{{ $group['status']->value ?? 'pending' }}">
                <div class="wp-group-head wp-group-head--{{ $group['headModifier'] }}">
                    <h2 class="wp-group-title">{{ $group['title'] }}</h2>
                    <span class="wp-group-count">{{ $group['shown'] }}/{{ $group['total'] }}</span>
                </div>

                <div class="wp-status-block__list">
                    @foreach ($group['issues'] as $issue)
                        @include('partials.wp-issue-list-row', [
                            'issue' => $issue,
                            'highlight' => $highlightIssue && (int) $highlightIssue === (int) $issue->id,
                            'roundQuickActions' => $inspectionRoundOnly,
                        ])
                    @endforeach
                </div>
            </section>
        @empty
            <div class="wp-card wp-card-pad">
                <p class="wp-muted">
                    @if ($inspectionRoundOnly)
                        {{ __('issues.list.empty_inspection_rounds') }}
                    @elseif ($hasFilters)
                        {{ __('issues.list.empty_filtered') }}
                    @else
                        {{ __('issues.list.empty') }}
                    @endif
                </p>
            </div>
        @endforelse
    @endif

    @if ($showCreateModal)
        @include('livewire.issues.partials.create-modal')
    @endif

    @if ($showRoundCreateModal)
        @include('livewire.issues.partials.create-round-modal')
    @endif
</div>
