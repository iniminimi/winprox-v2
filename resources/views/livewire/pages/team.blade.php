<div
    class="wp-stack"
    data-manual-capture="{{ $this->isBackofficeSection() ? 'team-backoffice' : 'team' }}"
>
    <div class="wp-page-head">
        <div class="wp-grow wp-stack-tight">
            <x-wp-page-head-title
                :icon="$this->isBackofficeSection() ? 'backoffice' : 'persons'"
                :title="$viewingTeam
                    ? $viewingTeam->localizedName()
                    : ($this->isBackofficeSection() ? __('team.backoffice.title') : __('team.teams_page.title'))"
                :help-page="$viewingTeam ? 'team.teams' : ($this->isBackofficeSection() ? 'team.backoffice' : 'team.teams')"
                :subtitle="$viewingTeam
                    ? __('team.show.subtitle')
                    : ($this->isBackofficeSection()
                        ? __('team.backoffice.subtitle')
                        : ($teams->isEmpty() ? __('team.teams_page.subtitle') : __('team.teams_page.subtitle_active')))"
            >
                @if ($viewingTeam)
                    <x-slot:toolbar>
                        <x-wp-detail-nav
                            route-name="team.show"
                            :current-id="$viewingTeam->id"
                            :nav-label="__('team.show.nav_label')"
                            :first-id="$teamNav['firstId']"
                            :prev-id="$teamNav['prevId']"
                            :next-id="$teamNav['nextId']"
                            :last-id="$teamNav['lastId']"
                        />
                    </x-slot:toolbar>
                @endif
            </x-wp-page-head-title>
        </div>
        @unless ($this->isBackofficeSection() || $isCheckmate || ! ($workMenuIssuesTasksEnabled ?? true))
            <div class="wp-cluster">
                <a href="{{ route('briefing.print') }}" target="_blank" rel="noopener noreferrer" class="btn btn--ghost btn--sm">{{ __('team.briefing') }}</a>
            </div>
        @endunless
    </div>

    @if ($workersImportNotice)
        <div @class([
            'wp-flash',
            'wp-flash--success' => $workersImportNoticeType !== 'error',
            'wp-flash--danger' => $workersImportNoticeType === 'error',
        ])>{{ $workersImportNotice }}</div>
    @endif

    @if ($viewingTeam)
        @php $visibleWorkers = $this->visibleTeamWorkers($viewingTeam); @endphp
        <x-wp-disclosure-card
            :title="__('team.show.details_title')"
            :subtitle="$viewingTeam->is_active ? __('team.teams.active') : __('team.teams.inactive')"
        >
            <div class="wp-cluster">
                <span class="wp-pill wp-pill--{{ $viewingTeam->is_active ? 'done' : 'closed' }}">
                    {{ $viewingTeam->is_active ? __('team.teams.active') : __('team.teams.inactive') }}
                </span>
                <span class="wp-muted">{{ __('team.teams.worker_count', ['count' => $visibleWorkers->where('is_active', true)->count()]) }}</span>
                @if ($canEditContent)
                    <button type="button" class="btn btn--surface btn--sm" wire:click="openEditTeam({{ $viewingTeam->id }})">{{ __('team.teams.edit') }}</button>
                @endif
            </div>
        </x-wp-disclosure-card>

        @if ($canEditContent)
            <livewire:teams.documents
                :team="$viewingTeam"
                :focus-worker-id="$openLibrary === 'documents' ? $highlightWorkerId : null"
                :key="'team-docs-'.$viewingTeam->id"
            />
            <livewire:teams.announcements
                :team="$viewingTeam"
                :focus-worker-id="$openLibrary === 'announcements' ? $highlightWorkerId : null"
                :key="'team-announcements-'.$viewingTeam->id"
            />
        @endif

        <div class="wp-card wp-card-pad wp-stack-tight">
            <div class="wp-row">
                <h2 class="wp-section-title">{{ __('team.show.workers_title') }}</h2>
                @if ($canEditContent)
                    <button type="button" class="btn btn--primary btn--sm" wire:click="openAddWorker({{ $viewingTeam->id }})">
                        {{ __('team.workers.add') }}
                    </button>
                @endif
            </div>
            @if ($filterLocations->isNotEmpty())
                <div class="wp-filter-cell">
                    <span class="wp-filter-inline-label">{{ __('team.workers_index.filters.label') }}</span>
                    <select class="wp-select wp-select--compact" wire:model.live="locationFilter" aria-label="{{ __('team.workers_index.filters.location') }}">
                        <option value="">{{ __('team.workers_index.filters.all_locations') }}</option>
                        @foreach ($filterLocations as $location)
                            <option value="{{ $location->id }}">{{ $location->name ?: $location->address }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="wp-list">
                @forelse ($visibleWorkers as $worker)
                    <div @class(['wp-data-row', 'wp-issue-row--highlight' => $highlightWorkerId === $worker->id]) wire:key="team-show-worker-{{ $worker->id }}">
                        <div class="wp-data-row-identity">
                            <x-wp-worker-avatar :worker="$worker" size="sm" :tone="$worker->is_active ? 'present' : 'absent'" />
                            <div class="wp-data-row-main">
                                <span class="wp-data-row-title">{{ $worker->displayName() }}</span>
                                @if ($worker->company_name)
                                    <span class="wp-muted">{{ $worker->company_name }}</span>
                                @endif
                            </div>
                        </div>
                        <div class="wp-cluster wp-cluster--tight">
                            @if ($worker->is_external)
                                <span class="wp-pill wp-pill--progress">{{ __('team.workers.external_badge') }}</span>
                            @endif
                            @unless ($requiresWorkerPin || $worker->field_icon_slug)
                                <span class="wp-pill wp-pill--progress">{{ __('team.workers.no_icon') }}</span>
                            @endunless
                            @if ($worker->is_teamleader)
                                <span class="wp-pill wp-pill--done">{{ __('team.workers.teamleader') }}</span>
                            @endif
                            @if ($worker->clock_device_id)
                                <span class="wp-pill wp-pill--done">{{ __('team.workers.device_bound') }}</span>
                            @endif
                            @if ($worker->field_icon_locked_at)
                                <span class="wp-pill wp-pill--closed">{{ __('team.workers.locked') }}</span>
                            @endif
                            @unless ($worker->is_active)
                                <span class="wp-pill wp-pill--closed">{{ __('team.workers.inactive') }}</span>
                            @endunless
                            @if ($canEditContent && $worker->active_team_documents_count > 0)
                                <x-wp-tooltip class="wp-tooltip--below" :text="__('team.library.manage_documents')">
                                    <button type="button" class="wp-pill wp-pill--new"
                                            wire:click="openWorkerDocuments({{ $worker->id }})"
                                            x-on:click="document.getElementById('team-documents-{{ $viewingTeam->id }}')?.scrollIntoView({ behavior: 'smooth', block: 'start' })"
                                            aria-label="{{ __('team.library.manage_documents') }}">
                                        {{ trans_choice('team.library.worker_documents_count', $worker->active_team_documents_count, ['count' => $worker->active_team_documents_count]) }}
                                    </button>
                                </x-wp-tooltip>
                            @endif
                            @if ($canEditContent && $worker->active_team_announcements_count > 0)
                                <x-wp-tooltip class="wp-tooltip--below" :text="__('team.library.manage_announcements')">
                                    <button type="button" class="wp-pill wp-pill--new"
                                            wire:click="openWorkerAnnouncements({{ $worker->id }})"
                                            x-on:click="document.getElementById('team-announcements-{{ $viewingTeam->id }}')?.scrollIntoView({ behavior: 'smooth', block: 'start' })"
                                            aria-label="{{ __('team.library.manage_announcements') }}">
                                        {{ trans_choice('team.library.worker_announcements_count', $worker->active_team_announcements_count, ['count' => $worker->active_team_announcements_count]) }}
                                    </button>
                                </x-wp-tooltip>
                            @endif
                            @if ($canEditContent)
                                <button type="button" class="btn btn--surface btn--sm" wire:click="openEditWorker({{ $worker->id }})">{{ __('common.button.edit') }}</button>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="wp-muted">{{ $locationFilter && $viewingTeam->workers->isNotEmpty() ? __('team.workers_index.empty') : __('team.workers.empty') }}</p>
                @endforelse
            </div>
        </div>
    @elseif ($this->isBackofficeSection())
    <div id="backoffice">
            <div class="wp-card wp-card-pad wp-stack-tight">
            <div class="wp-row">
                <h2 class="wp-section-title">{{ __('team.colleagues.title') }}</h2>
                @if ($canManageUsers)
                    <button type="button" class="btn btn--primary btn--sm" wire:click="openCreateColleague">
                        {{ __('team.colleagues.add') }}
                    </button>
                @endif
            </div>
            @error('colleagueCreate')
                <div class="wp-flash wp-flash--warning">{{ $message }}</div>
            @enderror
            <p class="wp-hint">{{ __('team.colleagues.invite_hint') }}</p>

            <div class="wp-list">
                @forelse ($colleagues as $colleague)
                    <div class="wp-data-row" wire:key="user-{{ $colleague->id }}">
                        <div class="wp-data-row-main">
                            <span class="wp-data-row-title">{{ $colleague->name }}</span>
                            <span class="wp-muted">{{ $colleague->email }}</span>
                        </div>
                        <div class="wp-cluster wp-cluster--tight">
                            <span class="wp-pill wp-pill--new">{{ $colleague->role === \App\Models\User::ROLE_ADMIN ? __('team.colleagues.role_admin') : __('team.colleagues.role_employee') }}</span>
                            <span class="wp-pill wp-pill--{{ $colleague->is_active ? 'done' : 'closed' }}">
                                {{ $colleague->is_active ? __('team.colleagues.active') : __('team.colleagues.inactive') }}
                            </span>
                            @can('update', $colleague)
                                <button type="button" class="btn btn--ghost btn--sm" wire:click="openEditColleague({{ $colleague->id }})">{{ __('team.colleagues.edit') }}</button>
                            @endcan
                            @can('update', $colleague)
                                @if ($colleague->id !== auth()->id())
                                    @if ($colleague->is_active)
                                        <button type="button" class="btn btn--warning btn--sm" wire:click="setColleagueActive({{ $colleague->id }}, false)">{{ __('team.colleagues.deactivate') }}</button>
                                    @else
                                        <button type="button" class="btn btn--ghost btn--sm" wire:click="setColleagueActive({{ $colleague->id }}, true)">{{ __('team.colleagues.activate') }}</button>
                                    @endif
                                @endif
                            @endcan
                            @if ($colleague->id === auth()->id())
                                <span class="wp-chip">{{ __('team.colleagues.you') }}</span>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="wp-muted">{{ __('team.colleagues.empty') }}</p>
                @endforelse
            </div>
        </div>
    </div>
    @else
    {{-- Teams ---------------------------------------------------------------}}
    <div id="teams" class="wp-card wp-card-pad wp-stack-tight">
        <div class="wp-row">
            <h2 class="wp-section-title">{{ __('team.teams.title') }}</h2>
            @if ($canManageTeams)
                <div class="wp-cluster">
                    @unless ($hasTimeModule)
                        <button type="button" class="btn btn--ghost btn--sm" wire:click="openClockPointQr">
                            {{ __('team.clock_point_qr.button') }}
                        </button>
                    @endunless
                    @if ($canImportWorkers ?? false)
                        <button type="button" class="btn btn--ghost btn--sm" wire:click="openWorkerImportModal">
                            {{ __('team.workers.import') }}
                        </button>
                    @endif
                    <button type="button" class="btn btn--primary btn--sm" wire:click="openCreateTeam">
                        {{ __('team.teams.add') }}
                    </button>
                </div>
            @endif
        </div>
        <p class="wp-hint">{{ __('team.teams.hint') }}</p>

        @if ($filterLocations->isNotEmpty())
            <div class="wp-filter-cell">
                <span class="wp-filter-inline-label">{{ __('team.workers_index.filters.label') }}</span>
                <select class="wp-select wp-select--compact" wire:model.live="locationFilter" aria-label="{{ __('team.workers_index.filters.location') }}">
                    <option value="">{{ __('team.workers_index.filters.all_locations') }}</option>
                    @foreach ($filterLocations as $location)
                        <option value="{{ $location->id }}">{{ $location->name ?: $location->address }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        <div class="wp-list wp-list--entity-rows">
            @forelse ($teams as $team)
                @php
                    $visibleWorkers = $this->visibleTeamWorkers($team);
                @endphp
                <div class="wp-issue-row" wire:key="team-{{ $team->id }}">
                    <a href="{{ route('team.show', $locationFilter ? ['internalTeam' => $team, 'location' => $locationFilter] : $team) }}" class="wp-issue-row-link wp-stack-tight">
                        <p class="wp-issue-card-title">{{ $team->localizedName() }}</p>
                        <p class="wp-issue-card-meta">{{ __('team.teams.worker_count', ['count' => $visibleWorkers->where('is_active', true)->count()]) }}</p>
                    </a>
                    <div class="wp-cluster wp-cluster--tight">
                        <span class="wp-pill wp-pill--{{ $team->is_active ? 'done' : 'closed' }}">{{ $team->is_active ? __('team.teams.active') : __('team.teams.inactive') }}</span>
                        @if ($canEditContent)
                            <button type="button" class="btn btn--surface btn--sm" wire:click="openEditTeam({{ $team->id }})">{{ __('team.teams.edit') }}</button>
                        @endif
                        @if ($canManageTeams)
                            @if ($team->workers->isEmpty())
                                <button type="button" class="btn btn--ghost btn--sm" wire:click="deleteTeam({{ $team->id }})"
                                        wire:confirm="{{ __('team.teams.confirm_delete') }}">{{ __('common.button.delete') }}</button>
                            @endif
                            @if ($team->is_active)
                                <button type="button" class="btn btn--warning btn--sm" wire:click="setTeamActive({{ $team->id }}, false)">{{ __('team.teams.deactivate') }}</button>
                            @else
                                <button type="button" class="btn btn--ghost btn--sm" wire:click="setTeamActive({{ $team->id }}, true)">{{ __('team.teams.activate') }}</button>
                            @endif
                        @endif
                    </div>
                </div>
            @empty
                <p class="wp-muted">{{ $locationFilter ? __('team.teams.filter_empty') : __('team.teams.empty') }}</p>
            @endforelse
        </div>
    </div>
    @endif

    {{-- Modal: collega-gebruiker --------------------------------------------}}
    @if ($canManageUsers && $showColleagueModal)
        <x-wp-modal closeMethod="cancelColleague">
            <form wire:submit="saveColleague" class="wp-card wp-modal-card wp-modal-card--form">
                <div class="wp-modal-head wp-modal-head--bordered">
                    <div class="wp-stack-tight">
                        <h2 class="wp-section-title">{{ $editingColleagueId ? __('team.colleagues.modal.edit_title') : __('team.colleagues.modal.create_title') }}</h2>
                        <p class="wp-muted wp-text-sm">{{ $editingColleagueId ? __('team.colleagues.modal.edit_subtitle') : __('team.colleagues.modal.create_subtitle') }}</p>
                    </div>
                    <x-wp-modal-close wire:click="cancelColleague" />
                </div>

                <div class="wp-modal-body wp-stack">
                    <div class="wp-field">
                        <input type="text" id="colleagueName" class="wp-input" wire:model="colleagueName"
                               placeholder="{{ __('team.colleagues.modal.placeholder_name') }}" autocomplete="name">
                        @error('colleagueName') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="wp-field">
                        <input type="email" id="colleagueEmail" class="wp-input" wire:model="colleagueEmail"
                               placeholder="{{ __('team.colleagues.modal.placeholder_email') }}" autocomplete="email">
                        @error('colleagueEmail') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="wp-cluster">
                        <div>
                            <select id="colleagueLocale" class="wp-select wp-select--compact" wire:model="colleagueLocale" aria-label="{{ __('team.colleagues.modal.locale') }}">
                                @foreach (config('locales.supported', []) as $localeCode)
                                    <option value="{{ $localeCode }}">{{ config('locales.labels.'.$localeCode, strtoupper($localeCode)) }}</option>
                                @endforeach
                            </select>
                            @error('colleagueLocale') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <select id="colleagueRole" class="wp-select wp-select--compact" wire:model="colleagueRole" aria-label="{{ __('team.colleagues.modal.role') }}">
                                <option value="{{ \App\Models\User::ROLE_EMPLOYEE }}">{{ __('team.colleagues.role_employee') }}</option>
                                <option value="{{ \App\Models\User::ROLE_ADMIN }}">{{ __('team.colleagues.role_admin') }}</option>
                            </select>
                            @error('colleagueRole') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    @if ($colleagueRole === \App\Models\User::ROLE_EMPLOYEE)
                        <div class="wp-field">
                            <h3 class="wp-label">{{ __('team.colleagues.modal.locations_title') }}</h3>
                            <p class="wp-hint">{{ __('team.colleagues.modal.locations_hint') }}</p>
                            <label class="wp-check">
                                <input type="checkbox" wire:model.live="colleagueAllLocations">
                                <span>{{ __('team.colleagues.modal.locations_all_label') }}</span>
                            </label>
                            @unless ($colleagueAllLocations)
                            @if ($allLocations->isNotEmpty())
                                <div class="wp-form-grid-2">
                                    @foreach ($allLocations as $location)
                                        <label class="wp-check">
                                            <input type="checkbox" wire:model="colleagueLocationIds" value="{{ $location->id }}">
                                            <span>{{ $location->name ?: $location->address }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            @else
                                <p class="wp-muted">{{ __('team.colleagues.modal.locations_empty') }}</p>
                            @endif
                            @endunless
                            @error('colleagueLocationIds') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                    @endif
                    @if ($hasTimeModule)
                        <div class="wp-field">
                            <label class="wp-label" for="colleaguePunchClockTeamId">{{ __('team.colleagues.modal.punch_clock_team') }}</label>
                            <select id="colleaguePunchClockTeamId" class="wp-select" wire:model="colleaguePunchClockTeamId">
                                <option value="">{{ __('team.colleagues.modal.punch_clock_team_none') }}</option>
                                @foreach ($punchClockTeams as $team)
                                    <option value="{{ $team->id }}">{{ $team->name }}</option>
                                @endforeach
                            </select>
                            <p class="wp-hint">{{ __('team.colleagues.modal.punch_clock_team_hint') }}</p>
                        </div>
                    @endif
                    @unless ($editingColleagueId)
                        <div class="wp-cluster">
                            <p class="wp-hint">{{ __('team.colleagues.modal.password_suggestion_hint') }}</p>
                            <button type="button" class="btn btn--ghost btn--sm" wire:click="suggestColleaguePassword">
                                {{ __('team.colleagues.modal.suggest_password') }}
                            </button>
                        </div>
                    @endunless
                    <div class="wp-field">
                        <x-wp-password-input wireModel="colleaguePassword" id="colleaguePassword"
                                             placeholder="{{ __('team.colleagues.modal.placeholder_password') }}"
                                             :visibleByDefault="! $editingColleagueId" />
                        @error('colleaguePassword') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="wp-field">
                        <x-wp-password-input wireModel="colleaguePasswordConfirmation" id="colleaguePasswordConfirmation"
                                             placeholder="{{ __('team.colleagues.modal.placeholder_password_confirm') }}"
                                             :visibleByDefault="! $editingColleagueId" />
                        @error('colleaguePasswordConfirmation') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>

                    @if (! $editingColleagueId)
                        <label class="wp-check wp-check--boxed">
                            <input type="checkbox" wire:model="colleagueSendAccountEmail">
                            <span>{{ __('team.colleagues.modal.send_account_email') }}</span>
                        </label>
                    @else
                        <p class="wp-hint">{{ __('team.colleagues.modal.edit_password_hint') }}</p>
                        @if ($colleaguePasskeys !== [])
                            <div class="wp-stack-tight">
                                <span class="wp-label">{{ __('team.colleagues.modal.passkeys_title') }}</span>
                                @foreach ($colleaguePasskeys as $passkey)
                                    <div class="wp-row wp-row--wrap" wire:key="colleague-passkey-{{ $passkey['id'] }}">
                                        <span class="wp-grow wp-hint">
                                            {{ $passkey['label'] }}
                                            ·
                                            {{ $passkey['last_used'] ? __('team.colleagues.modal.passkey_last_used', ['date' => $passkey['last_used']]) : __('team.colleagues.modal.passkey_never_used') }}
                                        </span>
                                        <button
                                            type="button"
                                            class="btn btn--ghost btn--sm"
                                            wire:click="revokeColleaguePasskey({{ $passkey['id'] }})"
                                            wire:confirm="{{ __('team.colleagues.modal.passkey_revoke_confirm') }}"
                                        >{{ __('team.colleagues.modal.passkey_revoke') }}</button>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    @endif

                    @if ($workMenuIssuesTasksEnabled ?? true)
                        <label class="wp-check wp-check--boxed">
                            <input type="checkbox" wire:model="colleagueNotifyOnNewIssueEmail">
                            <span>
                                {{ __('team.colleagues.modal.notify_on_new_issue_email') }}
                                <br><span class="wp-hint">{{ __('team.colleagues.modal.notify_on_new_issue_email_hint') }}</span>
                            </span>
                        </label>
                    @endif
                </div>

                <div class="wp-modal-foot">
                    <button type="button" class="btn btn--ghost" wire:click="cancelColleague">{{ __('common.button.cancel') }}</button>
                    <button type="submit" class="btn btn--primary">{{ __('team.colleagues.modal.save') }}</button>
                </div>
            </form>
        </x-wp-modal>
    @endif

    {{-- Modal: worker bewerken/aanmaken --------------------------------------------}}
    @if ($showWorkerModal)
        <x-wp-modal closeMethod="cancelWorkerModal">
            <form wire:submit="saveWorker" class="wp-card wp-modal-card wp-modal-card--form">
                <div class="wp-modal-head wp-modal-head--bordered">
                    <div class="wp-stack-tight">
                        <h2 class="wp-section-title">{{ $editingWorkerId ? __('team.workers.modal.edit_title') : __('team.workers.modal.create_title') }}</h2>
                        <p class="wp-muted wp-text-sm">{{ $editingWorkerId ? __('team.workers.modal.edit_subtitle') : __('team.workers.modal.create_subtitle') }}</p>
                    </div>
                    <x-wp-modal-close wire:click="cancelWorkerModal" />
                </div>

                <div class="wp-modal-body wp-stack">
                    <div class="wp-field">
                        <label class="wp-label" for="addingWorkerTeamId">{{ __('team.workers.modal.team') }}</label>
                        <select id="addingWorkerTeamId" class="wp-select" wire:model.live="addingWorkerTeamId">
                            <option value="">{{ __('team.workers.modal.team_placeholder') }}</option>
                            @foreach ($workerModalTeams as $teamOption)
                                <option value="{{ $teamOption->id }}">{{ $teamOption->name }}</option>
                            @endforeach
                        </select>
                        @error('addingWorkerTeamId') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="wp-field">
                        <span class="wp-label">{{ __('team.workers.photo') }}</span>
                        <div class="wp-worker-photo-picker">
                            @php
                                $photoPreviewUrl = $this->workerPhotoPreviewUrl();
                                $photoInitial = mb_strtoupper(mb_substr(trim($workerFirstName !== '' ? $workerFirstName : '?'), 0, 1));
                            @endphp
                            <span @class([
                                'wp-worker-avatar',
                                'wp-worker-avatar--lg',
                                'wp-worker-avatar--photo' => filled($photoPreviewUrl),
                            ]) aria-hidden="true">
                                @if (filled($photoPreviewUrl))
                                    <img src="{{ $photoPreviewUrl }}" alt="" class="wp-worker-avatar__img">
                                @else
                                    {{ $photoInitial }}
                                @endif
                            </span>
                            <div class="wp-stack-tight">
                                <div
                                    class="wp-file-input"
                                    x-data="{ fileName: '', emptyLabel: @js(__('common.file.none_selected')) }"
                                >
                                    <input
                                        type="file"
                                        id="workerPhoto"
                                        class="wp-file-input-native"
                                        accept="image/jpeg,image/png,image/webp,image/*"
                                        aria-label="{{ __('team.workers.photo') }}"
                                        x-on:change="
                                            const input = $event.target;
                                            const file = input.files?.[0];
                                            fileName = file?.name ?? '';
                                            if (!file) {
                                                return;
                                            }
                                            const crop = typeof window.wpCropImageFile === 'function'
                                                ? window.wpCropImageFile(file, {
                                                    aspectRatio: 1,
                                                    circle: true,
                                                    title: @js(__('team.workers.photo_crop_title')),
                                                    applyLabel: @js(__('team.workers.photo_crop_apply')),
                                                    cancelLabel: @js(__('common.button.cancel')),
                                                  })
                                                : Promise.resolve(file);
                                            crop.then((cropped) => {
                                                if (!cropped) {
                                                    return null;
                                                }
                                                if (typeof window.wpCompressImageFile !== 'function') {
                                                    return cropped;
                                                }
                                                return window.wpCompressImageFile(cropped, { maxDimension: 400, quality: 0.8 });
                                            }).then((compressed) => {
                                                if (!compressed) {
                                                    return;
                                                }
                                                $wire.upload('workerPhoto', compressed, () => $wire.set('removeWorkerPhoto', false));
                                            }).finally(() => { input.value = ''; });
                                        "
                                    >
                                    <x-wp-tooltip :text="__('team.workers.photo_hint')" wrap class="wp-tooltip--below">
                                        <label for="workerPhoto" class="btn btn--surface btn--sm wp-file-input-trigger">
                                            {{ __('common.file.browse') }}
                                        </label>
                                    </x-wp-tooltip>
                                    <span class="wp-file-input-name wp-muted wp-text-sm" x-text="fileName || emptyLabel"></span>
                                </div>
                                @if (filled($photoPreviewUrl))
                                    <button
                                        type="button"
                                        class="btn btn--ghost btn--sm"
                                        wire:click="clearWorkerPhotoSelection"
                                    >
                                        {{ __('team.workers.photo_remove') }}
                                    </button>
                                @endif
                            </div>
                        </div>
                        @error('workerPhoto') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="wp-form-grid-2">
                        <div class="wp-field">
                            <label class="sr-only" for="workerFirstName">{{ __('team.workers.first_name') }}</label>
                            <input type="text" id="workerFirstName" class="wp-input" wire:model="workerFirstName" placeholder="{{ __('team.workers.first_name') }}" autocomplete="given-name">
                            @error('workerFirstName') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="wp-field">
                            <label class="sr-only" for="workerLastName">{{ __('team.workers.last_name') }}</label>
                            <input type="text" id="workerLastName" class="wp-input" wire:model="workerLastName" placeholder="{{ __('team.workers.last_name') }}" autocomplete="family-name">
                            @error('workerLastName') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="wp-field">
                        <label class="sr-only" for="workerEmail">{{ __('team.workers.email') }}</label>
                        <input type="email" id="workerEmail" class="wp-input" wire:model="workerEmail" placeholder="{{ __('team.workers.email') }}" autocomplete="email">
                        @error('workerEmail') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                    @if ($presenceComplianceEnabled)
                        <div class="wp-form-grid-2">
                            <div class="wp-field">
                                <label class="sr-only" for="workerPhone">{{ __('team.workers.phone') }}</label>
                                <input type="tel" id="workerPhone" class="wp-input" wire:model="workerPhone" placeholder="{{ __('team.workers.phone') }}" autocomplete="tel">
                                @error('workerPhone') <p class="wp-error">{{ $message }}</p> @enderror
                            </div>
                            <div class="wp-field">
                                <x-wp-tooltip :text="__('team.workers.ssin_hint')" wrap class="wp-tooltip--block">
                                    <label class="sr-only" for="workerSsin">{{ __('team.workers.ssin') }}</label>
                                    <input type="text" id="workerSsin" class="wp-input" wire:model="workerSsin" placeholder="{{ __('team.workers.ssin') }}" inputmode="numeric" autocomplete="off" maxlength="11" aria-label="{{ __('team.workers.ssin') }}">
                                </x-wp-tooltip>
                                @error('workerSsin') <p class="wp-error">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    @else
                        <div class="wp-field">
                            <label class="sr-only" for="workerPhone">{{ __('team.workers.phone') }}</label>
                            <input type="tel" id="workerPhone" class="wp-input" wire:model="workerPhone" placeholder="{{ __('team.workers.phone') }}" autocomplete="tel">
                            @error('workerPhone') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                    @endif
                    @if ($allowsExternalWorkers)
                        <x-wp-tooltip :text="__('team.workers.is_external_hint')" wrap class="wp-tooltip--block">
                            <label class="wp-check wp-check--boxed">
                                <input type="checkbox" wire:model.live="workerIsExternal">
                                <span>{{ __('team.workers.is_external') }}</span>
                            </label>
                        </x-wp-tooltip>
                        @if ($workerIsExternal)
                            <div class="wp-field">
                                <label class="sr-only" for="workerCompanyName">{{ __('team.workers.company_name') }}</label>
                                <input type="text" id="workerCompanyName" class="wp-input" wire:model="workerCompanyName" placeholder="{{ __('team.workers.company_name') }}" maxlength="120">
                                @error('workerCompanyName') <p class="wp-error">{{ $message }}</p> @enderror
                            </div>
                        @endif
                    @endif
                    @if (! $isCheckmate)
                    <div class="wp-field">
                        <div @class(['wp-field-panel', 'is-open' => $workerLocationsPanelOpen])>
                            <button
                                type="button"
                                class="wp-field-panel__trigger"
                                wire:click="toggleWorkerLocationsPanel"
                                aria-expanded="{{ $workerLocationsPanelOpen ? 'true' : 'false' }}"
                            >
                                <span class="wp-stack-tight">
                                    <span class="wp-text-body">{{ __('team.workers.modal.locations_title') }}</span>
                                    <span class="wp-muted wp-text-sm">{{ $workerLocationSummary }}</span>
                                </span>
                                <x-wp-icon name="chevron-down" @class(['wp-disclosure-chevron', 'is-open' => $workerLocationsPanelOpen]) />
                            </button>
                            @if ($workerLocationsPanelOpen)
                                <div class="wp-field-panel__body wp-stack-tight">
                                    @if ($allLocations->isNotEmpty())
                                        @can('changeClocksAllLocations', \App\Models\Worker::class)
                                            <label class="wp-check wp-check--boxed">
                                                <input type="checkbox" wire:model.live="workerClocksAllLocations">
                                                <span>{{ __('team.workers.modal.locations_all_label') }}</span>
                                            </label>
                                        @else
                                            <label class="wp-check wp-check--boxed">
                                                <input type="checkbox" @checked($workerClocksAllLocations) disabled>
                                                <span>{{ __('team.workers.modal.locations_all_label') }}</span>
                                            </label>
                                            <p class="wp-hint">{{ __('team.workers.modal.locations_all_admin_only') }}</p>
                                        @endcan
                                        @unless ($workerClocksAllLocations)
                                            <p class="wp-hint">{{ __('team.workers.modal.locations_hint') }}</p>
                                            <div class="wp-form-grid-2 wp-worker-locations-list">
                                                @foreach ($allLocations as $location)
                                                    <label class="wp-check">
                                                        <input type="checkbox" wire:model.live="selectedWorkerLocationIds" value="{{ $location->id }}">
                                                        <span>{{ $location->name ?: $location->address }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        @endunless
                                        @error('selectedWorkerLocationIds') <p class="wp-error">{{ $message }}</p> @enderror
                                    @else
                                        <p class="wp-muted">{{ __('team.workers.modal.locations_empty') }}</p>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                    @endif
                    @if ($workerDefaultUnits->isNotEmpty() && (! ($hasTimeModule ?? false) || ($timeRosterEnabled ?? false)))
                        <div class="wp-field">
                            <x-wp-tooltip :text="__('team.workers.default_unit_hint')" wrap>
                                <label class="wp-label" for="workerDefaultUnitId">{{ __('team.workers.default_unit') }}</label>
                            </x-wp-tooltip>
                            <select id="workerDefaultUnitId" class="wp-select" wire:model="workerDefaultUnitId">
                                <option value="">{{ __('team.workers.default_unit_none') }}</option>
                                @foreach ($workerDefaultUnits as $unit)
                                    <option value="{{ $unit->id }}">{{ $unit->roster_code }} — {{ $unit->name }}@if ($unit->location) ({{ $unit->location->name }})@endif</option>
                                @endforeach
                            </select>
                            @error('workerDefaultUnitId') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                    @endif
                    @if ($timeRosterEnabled ?? false)
                        <div class="wp-modal-section">
                            <x-wp-tooltip :text="__('team.workers.contract_week_hint')" wrap>
                                <h3 class="wp-label">{{ __('team.workers.contract_week') }}</h3>
                            </x-wp-tooltip>
                            <div class="wp-minutes-row">
                                <label class="wp-minutes-field">
                                    <span class="wp-minutes-field__text">{{ __('team.workers.contract_week_hours') }}</span>
                                    <input id="workerContractHours" class="wp-input" type="number" min="0" max="168" inputmode="numeric" placeholder="0" wire:model="workerContractHours">
                                </label>
                                <label class="wp-minutes-field">
                                    <span class="wp-minutes-field__text">{{ __('team.workers.contract_week_minutes') }}</span>
                                    <input id="workerContractMinutes" class="wp-input" type="number" min="0" max="59" inputmode="numeric" placeholder="0" wire:model="workerContractMinutes">
                                </label>
                                <span class="wp-hint">({{ __('team.workers.contract_week_minutes_hint') }})</span>
                            </div>
                            @error('workerContractHours') <p class="wp-error">{{ $message }}</p> @enderror
                            @error('workerContractMinutes') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="wp-modal-section">
                            <x-wp-tooltip :text="__('time.schedule.month_norm.pattern_hint')" wrap>
                                <h3 class="wp-label">{{ __('time.schedule.month_norm.pattern_title') }}</h3>
                            </x-wp-tooltip>
                            <div class="wp-minutes-row">
                                @for ($day = 1; $day <= 5; $day++)
                                    @if ($day > 1)<span class="wp-minutes-sep" aria-hidden="true">|</span>@endif<label class="wp-minutes-field">
                                        <span class="wp-minutes-field__text">{{ __('time.schedule.weekdays.'.$day) }}</span>
                                        <input id="workerWeekdayMinutes{{ $day }}" class="wp-input" type="number" min="0" max="999" inputmode="numeric" wire:model="workerWeekdayMinutes.{{ $day }}">
                                        <span class="wp-minutes-field__unit">{{ __('time.duration.minute_short') }}</span>
                                    </label>
                                @endfor
                            </div>
                            <div class="wp-minutes-row">
                                @for ($day = 6; $day <= 7; $day++)
                                    @if ($day > 6)<span class="wp-minutes-sep" aria-hidden="true">|</span>@endif<label class="wp-minutes-field">
                                        <span class="wp-minutes-field__text">{{ __('time.schedule.weekdays.'.$day) }}</span>
                                        <input id="workerWeekdayMinutes{{ $day }}" class="wp-input" type="number" min="0" max="999" inputmode="numeric" wire:model="workerWeekdayMinutes.{{ $day }}">
                                        <span class="wp-minutes-field__unit">{{ __('time.duration.minute_short') }}</span>
                                    </label>
                                @endfor
                            </div>
                            @error('workerWeekdayMinutes') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="wp-modal-section">
                            <x-wp-tooltip :text="__('team.workers.leave_entitlement_hint')" wrap>
                                <h3 class="wp-label">{{ __('team.workers.leave_entitlement') }}</h3>
                            </x-wp-tooltip>
                            <div class="wp-minutes-row">
                                <label class="wp-minutes-field">
                                    <span class="wp-minutes-field__text">{{ __('team.workers.leave_entitlement_this_year', ['year' => now()->year]) }}</span>
                                    <input id="workerLeaveDaysThisYear" class="wp-input" type="number" min="0" max="366" step="0.5" inputmode="decimal" wire:model="workerLeaveDaysThisYear">
                                </label>
                                <label class="wp-minutes-field">
                                    <span class="wp-minutes-field__text">{{ __('team.workers.leave_entitlement_next_year', ['year' => now()->year + 1]) }}</span>
                                    <input id="workerLeaveDaysNextYear" class="wp-input" type="number" min="0" max="366" step="0.5" inputmode="decimal" wire:model="workerLeaveDaysNextYear">
                                </label>
                            </div>
                            @error('workerLeaveDaysThisYear') <p class="wp-error">{{ $message }}</p> @enderror
                            @error('workerLeaveDaysNextYear') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                    @endif
                    @if ($editingWorkerId)
                        @php $editingWorker = $this->editingWorkerRecord(); @endphp
                        @if ($editingWorker)
                            <div class="wp-modal-section">
                                <h3 class="wp-label">{{ __('team.workers.modal.role_title') }}</h3>
                                <div class="wp-cluster wp-cluster--tight">
                                    @if ($editingWorker->is_teamleader)
                                        <button type="button" class="btn btn--ghost btn--sm" wire:click="setWorkerTeamleader({{ $editingWorker->id }}, false)">{{ __('team.workers.remove_teamleader') }}</button>
                                    @else
                                        <button type="button" class="btn btn--ghost btn--sm" wire:click="setWorkerTeamleader({{ $editingWorker->id }}, true)">{{ __('team.workers.make_teamleader') }}</button>
                                    @endif
                                </div>
                            </div>
                            @php
                                $workerIsLocked = $editingWorker->field_icon_locked_at !== null;
                                // Ontgrendelen = blokkade weg + pincode (pincodemodus) of icoon (icoonmodus) wissen.
                                $canUnlockWorker = $workerIsLocked
                                    || ($requiresWorkerPin ? $editingWorker->hasClockPin() : filled($editingWorker->field_icon_slug));
                                $canClearWorkerDevice = $editingWorker->clock_device_id !== null;
                                // Icoonmodus: een eventuele klokscherm-pincode blijft apart te wissen.
                                $canClearWorkerPin = ! $requiresWorkerPin && $editingWorker->hasClockPin();
                                $canClearWorkerPasskeys = $editingWorker->passkeyCredentials()->exists();
                            @endphp
                            @if ($canUnlockWorker || $canClearWorkerDevice || $canClearWorkerPin || $canClearWorkerPasskeys)
                                <div class="wp-modal-section">
                                    <h3 class="wp-label">{{ __('team.workers.modal.clock_title') }}</h3>
                                    <p class="wp-hint">{{ $requiresWorkerPin ? __('team.workers.modal.clock_hint_pin') : __('team.workers.modal.clock_hint') }}</p>
                                    @if ($workerIsLocked)
                                        <p class="wp-hint">{{ __('team.workers.modal.unlock_hint') }}</p>
                                    @endif
                                    <div class="wp-cluster wp-cluster--tight">
                                        @if ($canUnlockWorker)
                                            <button type="button" @class(['btn', 'btn--sm', 'btn--primary' => $workerIsLocked, 'btn--ghost' => ! $workerIsLocked]) wire:click="unlockWorker({{ $editingWorker->id }})" wire:confirm="{{ $requiresWorkerPin ? __('team.workers.modal.confirm_unlock_pin', ['name' => $editingWorker->first_name]) : __('team.workers.modal.confirm_unlock_icon', ['name' => $editingWorker->first_name]) }}">{{ __('team.workers.unlock') }}</button>
                                        @endif
                                        @if ($canClearWorkerDevice)
                                            <button type="button" class="btn btn--ghost btn--sm" wire:click="clearWorkerClockDevice({{ $editingWorker->id }})" wire:confirm="{{ __('team.workers.modal.confirm_clear_clock_device') }}">{{ __('team.workers.clear_clock_device') }}</button>
                                        @endif
                                        @if ($canClearWorkerPin)
                                            <button type="button" class="btn btn--ghost btn--sm" wire:click="clearWorkerClockPin({{ $editingWorker->id }})" wire:confirm="{{ __('team.workers.modal.confirm_clear_clock_pin') }}">{{ __('team.workers.clear_clock_pin') }}</button>
                                        @endif
                                        @if ($canClearWorkerPasskeys)
                                            <button type="button" class="btn btn--ghost btn--sm" wire:click="clearWorkerPasskeys({{ $editingWorker->id }})" wire:confirm="{{ __('team.workers.modal.confirm_clear_worker_passkeys') }}">{{ __('team.workers.clear_worker_passkeys') }}</button>
                                        @endif
                                    </div>
                                </div>
                            @endif
                            <div class="wp-modal-section">
                                <h3 class="wp-label">{{ __('team.workers.modal.status_title') }}</h3>
                                <div class="wp-cluster wp-cluster--tight">
                                    @if ($editingWorker->is_active)
                                        <button type="button" class="btn btn--ghost btn--sm" wire:click="setWorkerActive({{ $editingWorker->id }}, false)" wire:confirm="{{ __('team.workers.modal.confirm_deactivate') }}">{{ __('team.workers.deactivate') }}</button>
                                    @else
                                        <button type="button" class="btn btn--ghost btn--sm" wire:click="setWorkerActive({{ $editingWorker->id }}, true)">{{ __('team.workers.activate') }}</button>
                                    @endif
                                    <button type="button" class="btn btn--danger btn--sm" wire:click="deleteWorker({{ $editingWorker->id }})" wire:confirm="{{ __('team.workers.modal.confirm_delete') }}">{{ __('common.button.delete') }}</button>
                                </div>
                            </div>
                        @endif
                    @endif
                </div>

                <div class="wp-modal-foot">
                    <button type="button" class="btn btn--ghost" wire:click="cancelWorkerModal">{{ __('common.button.cancel') }}</button>
                    <button type="submit" class="btn btn--primary">{{ __('team.workers.modal.save') }}</button>
                </div>
            </form>
        </x-wp-modal>
    @endif

    @include('livewire.pages.worker-import-history', ['batches' => $workerImportBatches])

    {{-- Modal: worker CSV / Excel import ------------------------------------}}
    @if ($showWorkerImportModal)
        <x-wp-modal closeMethod="closeWorkerImportModal">
            <div class="wp-card wp-card-pad wp-stack wp-modal-card wp-modal-card--wide">
                <div class="wp-modal-head">
                    <h2 class="wp-section-title">{{ __('team.workers.import_title') }}</h2>
                    <x-wp-modal-close wire:click="closeWorkerImportModal" />
                </div>
                <p class="wp-muted">{{ __('team.workers.import_hint') }}</p>

                <div class="wp-cluster">
                    <button type="button" class="btn btn--ghost btn--sm" wire:click="downloadSampleCsv">
                        {{ __('team.workers.import_download_sample_csv') }}
                    </button>
                    <button type="button" class="btn btn--ghost btn--sm" wire:click="downloadSampleXlsx">
                        {{ __('team.workers.import_download_sample_xlsx') }}
                    </button>
                </div>

                <form wire:submit="importWorkers" class="wp-stack" x-data="{ fileReady: false }">
                    <div class="wp-field">
                        <label class="wp-label" for="workerImportFile">{{ __('team.workers.import_file_label') }}</label>
                        <input type="file" id="workerImportFile" class="wp-input"
                            wire:model="workerImportFile"
                            x-on:change="fileReady = false"
                            x-on:livewire-upload-finish="fileReady = true"
                            x-on:livewire-upload-error="fileReady = false"
                            accept=".csv,.txt,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet">
                        @error('workerImportFile') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>

                    @if (!empty($workerImportErrors))
                        <div class="wp-stack-tight">
                            @foreach ($workerImportErrors as $error)
                                <p class="wp-error">{{ $error }}</p>
                            @endforeach
                        </div>
                    @endif

                    <div class="wp-cluster">
                        <button type="submit" class="btn btn--primary"
                            :disabled="!fileReady"
                            wire:loading.attr="disabled"
                            wire:target="importWorkers,workerImportFile">
                            <span wire:loading wire:target="importWorkers,workerImportFile"><x-wp-spinner size="sm" /></span>
                            <span wire:loading.remove wire:target="importWorkers,workerImportFile">{{ __('team.workers.import_submit') }}</span>
                            <span wire:loading wire:target="importWorkers,workerImportFile">{{ __('team.workers.import_submit') }}</span>
                        </button>
                        <button type="button" class="btn btn--ghost" wire:click="closeWorkerImportModal">{{ __('common.button.cancel') }}</button>
                    </div>
                </form>
            </div>
        </x-wp-modal>
    @endif

    {{-- Modal: team ---------------------------------------------------------}}
    @if ($canEditContent && $showTeamModal)
        <x-wp-modal closeMethod="cancelTeam" aria-labelledby="team-modal-title">
            <form wire:submit="saveTeam" class="wp-card wp-modal-card wp-modal-card--form">
                <div class="wp-modal-head wp-modal-head--bordered">
                    <h2 id="team-modal-title" class="wp-section-title">{{ $editingTeamId ? __('team.teams.modal.edit_title') : __('team.teams.modal.create_title') }}</h2>
                    <x-wp-modal-close wire:click="cancelTeam" />
                </div>
                <div class="wp-modal-body wp-stack">
                    <div class="wp-field">
                        <label class="wp-label" for="teamName">{{ __('team.teams.modal.name') }}</label>
                        <input type="text" id="teamName" class="wp-input" wire:model="teamName">
                        @error('teamName') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>


                    @if ($editingTeamId !== null && auth()->user()?->tenant?->translationsEnabled())
                        <div class="wp-field" x-data="{ open: false }">
                            <div class="wp-cluster">
                                <span class="wp-label">{{ __('team.teams.translation_edit.label') }}</span>
                                <button
                                    type="button"
                                    class="wp-field-panel__trigger wp-field-panel__trigger--auto"
                                    @click="open = !open"
                                    :aria-expanded="open"
                                >
                                    <span>{{ __('team.teams.translation_edit.open') }}</span>
                                    <x-wp-icon name="chevron-down" class="wp-disclosure-chevron" x-bind:class="{ 'is-open': open }" />
                                </button>
                            </div>

                            <div class="wp-field-panel" x-show="open" x-cloak>
                                <div class="wp-field-panel__body wp-stack-tight">
                                    <div class="wp-cluster wp-issue-description-row">
                                        <select
                                            class="wp-select wp-select--compact"
                                            wire:model.live="teamPreviewLocale"
                                            aria-label="{{ __('issues.show.description_language') }}"
                                        >
                                            @foreach ($teamTranslationLocales as $code => $label)
                                                <option value="{{ $code }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <label class="wp-field">
                                        <span class="wp-label">{{ __('team.teams.translation_edit.name') }}</span>
                                        <textarea class="wp-input" wire:model="teamTranslationName" rows="1"></textarea>
                                        @error('teamTranslationName') <span class="wp-error">{{ $message }}</span> @enderror
                                    </label>

                                    <div class="wp-row">
                                        <button
                                            type="button"
                                            class="btn btn--ghost btn--sm"
                                            wire:click="saveTeamTranslationOverride"
                                            wire:loading.attr="disabled"
                                            wire:target="saveTeamTranslationOverride"
                                        >
                                            <span wire:loading wire:target="saveTeamTranslationOverride" class="wp-mr-2">
                                                <x-wp-spinner size="sm" />
                                            </span>
                                            <span>{{ __('team.teams.translation_edit.save') }}</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endif

                    {{-- sort_order blijft in DB (default 0); geen UI meer — lijsten sorteren op naam. --}}
                    <div class="wp-field">
                        <div class="wp-cluster">
                            <label class="wp-label" for="teamSessionLifespanType">{{ __('team.teams.modal.session_lifespan_label') }}</label>
                            <select id="teamSessionLifespanType" class="wp-input wp-input--auto" wire:model.live="teamSessionLifespanType">
                            <option value="daily">{{ __('team.teams.modal.session_lifespan_daily') }}</option>
                            <option value="weekly">{{ __('team.teams.modal.session_lifespan_weekly') }}</option>
                            <option value="custom">{{ __('team.teams.modal.session_lifespan_custom') }}</option>
                            </select>
                        </div>
                    </div>
                    @if ($teamSessionLifespanType === 'custom')
                        <div class="wp-field">
                            <div class="wp-cluster">
                                <label class="wp-label" for="teamSessionLifespanCustomHours">{{ __('team.teams.modal.session_lifespan_custom_hours') }}</label>
                                <input type="number" id="teamSessionLifespanCustomHours" class="wp-input wp-input--compact" wire:model="teamSessionLifespanCustomHours" min="1">
                            </div>
                            @error('teamSessionLifespanCustomHours') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                    @endif
                    {{-- Actief/inactief: knoppen op de teamlijst, niet in dit modal. --}}
                    @if (! $isCheckmate)
                        <label class="wp-check">
                            <input type="checkbox" wire:model="teamClocksAllLocations">
                            {{ __('team.teams.modal.clocks_all_locations') }}
                        </label>
                        <p class="wp-hint">{{ __('team.teams.modal.clocks_all_locations_hint') }}</p>
                    @endif
                    @if ($hasTimeModule)
                        <div class="wp-field">
                            <div class="wp-cluster">
                                <label class="wp-label" for="teamRequiredBreakMinutes">{{ __('team.teams.modal.required_break_minutes') }}</label>
                                <input
                                    type="number"
                                    id="teamRequiredBreakMinutes"
                                    class="wp-input wp-input--compact"
                                    wire:model="teamRequiredBreakMinutes"
                                    min="0"
                                    max="240"
                                    placeholder="{{ __('team.teams.modal.required_break_minutes_placeholder') }}"
                                >
                            </div>
                            <p class="wp-hint">{{ __('team.teams.modal.required_break_minutes_hint') }}</p>
                            @error('teamRequiredBreakMinutes') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="wp-field">
                            <div class="wp-cluster">
                                <label class="wp-label" for="teamLongShiftHours">{{ __('team.teams.modal.long_shift_hours') }}</label>
                                <input
                                    type="number"
                                    id="teamLongShiftHours"
                                    class="wp-input wp-input--compact"
                                    wire:model="teamLongShiftHours"
                                    min="1"
                                    max="24"
                                >
                            </div>
                            <p class="wp-hint">{{ __('team.teams.modal.long_shift_hours_hint') }}</p>
                            @error('teamLongShiftHours') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="wp-field">
                            <div class="wp-cluster">
                                <label class="wp-label" for="teamStaleShiftHours">{{ __('team.teams.modal.stale_shift_hours') }}</label>
                                <input
                                    type="number"
                                    id="teamStaleShiftHours"
                                    class="wp-input wp-input--compact"
                                    wire:model="teamStaleShiftHours"
                                    min="1"
                                    max="24"
                                >
                            </div>
                            <p class="wp-hint">{{ __('team.teams.modal.stale_shift_hours_hint') }}</p>
                            @error('teamStaleShiftHours') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                    @endif

                    @unless ($isCheckmate ?? false)
                        <div class="wp-field">
                            <h3 class="wp-label">{{ __('team.teams.modal.categories_title') }}</h3>
                            <p class="wp-hint">{{ __('team.teams.modal.categories_subtitle') }}</p>
                            @unless ($canSyncTeamCategories)
                                <p class="wp-hint">{{ __('team.teams.modal.categories_admin_only') }}</p>
                            @endunless
                        </div>

                        @if ($categories->isNotEmpty())
                            <div class="wp-form-grid-2">
                                @foreach ($categories as $category)
                                    <label class="wp-check">
                                        <input type="checkbox"
                                               wire:model.live="selectedCategoryIds"
                                               value="{{ $category->id }}"
                                               @disabled(! $canSyncTeamCategories)>
                                        <span>{{ $category->localizedName() }}</span>
                                    </label>
                                @endforeach
                            </div>
                        @else
                            <p class="wp-muted">{{ __('team.teams.modal.categories_empty') }}</p>
                        @endif
                    @endunless
                </div>
                <div class="wp-modal-foot">
                    <button type="button" class="btn btn--ghost" wire:click="cancelTeam">{{ __('common.button.cancel') }}</button>
                    <button type="submit" class="btn btn--primary" wire:loading.attr="disabled" wire:target="saveTeam">
                        <span wire:loading wire:target="saveTeam" class="wp-mr-2">
                            <x-wp-spinner size="sm" />
                        </span>
                        <span>{{ __('common.button.save') }}</span>
                    </button>
                </div>
            </form>
        </x-wp-modal>
    @endif
</div>
