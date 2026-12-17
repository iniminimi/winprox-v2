<div class="wp-stack" data-manual-capture="settings" x-data x-on:ui-theme-changed.window="document.documentElement.dataset.theme = $event.detail.theme">
    <x-wp-page-head-title
        icon="organisation"
        :title="__('settings.title')"
        help-page="settings"
        :subtitle="__('settings.subtitle')"
    />

    @if (session('success'))
        <div class="wp-flash wp-flash--success">{{ session('success') }}</div>
    @endif

    @if (! ($checkmateMode ?? false))
    <div
        class="wp-card wp-card-pad wp-stack-tight wp-settings-section"
        x-data="{ open: false }"
        wire:key="settings-config-overview"
    >
        <button
            type="button"
            class="wp-settings-section-toggle wp-settings-section-toggle--stacked"
            @click="open = !open; if (open) $wire.loadConfigOverview()"
            :aria-expanded="open"
        >
            <x-wp-icon name="chevron-down" class="wp-disclosure-chevron" x-bind:class="{ 'is-open': open }" />
            <span class="wp-grow wp-stack-tight">
                <span class="wp-cluster">
                    <h2 class="wp-section-title">{{ __('settings.config_overview.title') }}</h2>
                    @if ($configIssueCount > 0)
                        <span class="wp-pill wp-pill--closed">{{ trans_choice('health.widget.issues', $configIssueCount, ['count' => $configIssueCount]) }}</span>
                    @endif
                </span>
                <span class="wp-muted" x-show="!open">{{ __('settings.config_overview.subtitle_collapsed') }}</span>
            </span>
        </button>
        <div class="wp-disclosure-panel wp-stack" x-show="open" x-cloak>
            @if ($configOverviewLoaded && $configSummary instanceof \App\Support\Admin\AdminConfigSummary)
                @include('livewire.pages.partials.settings-config-overview', ['configSummary' => $configSummary])
            @else
                <p class="wp-muted">{{ __('settings.config_overview.loading') }}</p>
            @endif
        </div>
    </div>
    @endif

    @php
        // Een rubriek verschijnt alleen als ze voor deze gebruiker en organisatie iets bevat.
        $showTimeSection = $canManageOrganisation && ($hasTimeModule || ($checkmateMode ?? false));
        $showBrandingSection = $canUpdateTenantBranding && $organisationTenant;
        $showIntegrationsSection = $canManageOrganisation || $showApiLink;
    @endphp

    @if ($organisationTenant)
        <x-wp-settings-section
            id="settings-organisation"
            :title="__('settings.sections.organisation.title')"
            :lead="__('settings.sections.organisation.lead')"
        >
            <div class="wp-stack wp-settings-subblocks">
                <div class="wp-settings-subblock">
                    <h3 class="wp-settings-subblock-title">{{ __('settings.org.details_label') }}</h3>
                    @if ($canManageOrganisation)
                        <p class="wp-muted wp-text-sm">{{ __('settings.org.card_hint') }}</p>
                        <div class="wp-org-identity">
                            <p class="wp-org-identity-name">{{ $organisationTenant->name }}</p>
                            @if ($organisationTenant->email)
                                <p>{{ __('settings.org.label_email') }}: {{ $organisationTenant->email }}</p>
                            @endif
                            @if ($organisationTenant->phone)
                                <p>{{ __('settings.org.label_phone') }}: {{ $organisationTenant->phone }}</p>
                            @endif
                            @if ($organisationTenant->organisationAddressLine())
                                <p>{{ $organisationTenant->organisationAddressLine() }}</p>
                            @endif
                        </div>
                        <div class="wp-cluster">
                            <button type="button" class="btn btn--primary btn--sm" wire:click="openOrgModal">
                                {{ __('settings.org.edit') }}
                            </button>
                        </div>
                    @else
                        <p class="wp-muted">{{ __('settings.org.readonly_hint') }}</p>
                        <div class="wp-org-identity">
                            <p class="wp-org-identity-name">{{ $organisationTenant->name }}</p>
                            @if ($organisationTenant->email)
                                <p>{{ __('settings.org.label_email') }}: {{ $organisationTenant->email }}</p>
                            @endif
                            @if ($organisationTenant->phone)
                                <p>{{ __('settings.org.label_phone') }}: {{ $organisationTenant->phone }}</p>
                            @endif
                            @if ($organisationTenant->organisationAddressLine())
                                <p>{{ $organisationTenant->organisationAddressLine() }}</p>
                            @endif
                        </div>
                    @endif
                </div>

                <div class="wp-settings-subblock">
                    <h3 class="wp-settings-subblock-title">{{ __('settings.org.logo_label') }}</h3>
                    @if ($canManageOrganisation)
                        <p class="wp-muted wp-text-sm">{{ __('settings.org.logo_hint') }}</p>
                        <div class="wp-field">
                            @if ($organisationLogoUrl)
                                <img
                                    src="{{ $organisationLogoUrl }}"
                                    alt="{{ __('settings.org.logo_preview_alt') }}"
                                    class="wp-org-logo-preview"
                                    width="120"
                                    height="120"
                                    wire:key="org-logo-inline-{{ md5($organisationLogoUrl) }}"
                                >
                            @endif
                            <x-wp-file-input wireModel="orgLogo" id="orgLogoInline" accept="image/*" />
                            @error('orgLogo') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                    @else
                        @if ($organisationLogoUrl)
                            <img
                                src="{{ $organisationLogoUrl }}"
                                alt="{{ __('settings.org.logo_preview_alt') }}"
                                class="wp-org-logo-preview"
                                width="120"
                                height="120"
                                wire:key="org-logo-readonly-{{ md5($organisationLogoUrl) }}"
                            >
                        @endif
                    @endif
                </div>

                @if ($canManageOrganisation)
                    <div class="wp-settings-subblock">
                        <h3 class="wp-settings-subblock-title">{{ __('settings.groups.employee_rights') }}</h3>
                        <div class="wp-stack-tight">
                            <label class="wp-switch wp-check--boxed">
                                <input type="checkbox" wire:model.live="employeesMayManageLocations">
                                <span class="wp-switch__track" aria-hidden="true"></span>
                                <span>
                                    {{ __('settings.org.employees_manage_locations_label') }}
                                    <br><span class="wp-hint">{{ __('settings.org.employees_manage_locations_hint') }}</span>
                                </span>
                            </label>
                            @if ($organisationTenant?->hasTimeModule() || $organisationTenant?->checkmateMode())
                                <label class="wp-switch wp-check--boxed">
                                    <input type="checkbox" wire:model.live="employeesMayViewOtherLocationsPresence">
                                    <span class="wp-switch__track" aria-hidden="true"></span>
                                    <span>
                                        {{ __('settings.org.employees_view_other_presence_label') }}
                                        <br><span class="wp-hint">{{ __('settings.org.employees_view_other_presence_hint') }}</span>
                                    </span>
                                </label>
                            @endif
                            @if ($organisationTenant?->hasTimeModule() && ! $organisationTenant?->checkmateMode())
                                <label class="wp-switch wp-check--boxed">
                                    <input type="checkbox" wire:model.live="employeesMayCorrectShifts">
                                    <span class="wp-switch__track" aria-hidden="true"></span>
                                    <span>
                                        {{ __('settings.org.employees_correct_shifts_label') }}
                                        <br><span class="wp-hint">{{ __('settings.org.employees_correct_shifts_hint') }}</span>
                                    </span>
                                </label>
                            @endif
                            @if ($organisationTenant?->timeRosterEnabled())
                                <label class="wp-switch wp-check--boxed">
                                    <input type="checkbox" wire:model.live="employeesMayCorrectRoster">
                                    <span class="wp-switch__track" aria-hidden="true"></span>
                                    <span>
                                        {{ __('settings.org.employees_correct_roster_label') }}
                                        <br><span class="wp-hint">{{ __('settings.org.employees_correct_roster_hint') }}</span>
                                    </span>
                                </label>
                            @endif
                            @unless ($organisationTenant?->checkmateMode())
                                <label class="wp-switch wp-check--boxed">
                                    <input type="checkbox" wire:model.live="employeesMayViewSense">
                                    <span class="wp-switch__track" aria-hidden="true"></span>
                                    <span>
                                        {{ __('settings.org.employees_view_sense_label') }}
                                        <br><span class="wp-hint">{{ __('settings.org.employees_view_sense_hint') }}</span>
                                    </span>
                                </label>
                                <label class="wp-switch wp-check--boxed">
                                    <input type="checkbox" wire:model.live="employeesMayManageScreens">
                                    <span class="wp-switch__track" aria-hidden="true"></span>
                                    <span>
                                        {{ __('settings.org.employees_manage_screens_label') }}
                                        <br><span class="wp-hint">{{ __('settings.org.employees_manage_screens_hint') }}</span>
                                    </span>
                                </label>
                            @endunless
                            @if (! ($checkmateMode ?? false))
                                <label class="wp-switch wp-check--boxed">
                                    <input type="checkbox" wire:model.live="cameraPhotosStaffEnabled">
                                    <span class="wp-switch__track" aria-hidden="true"></span>
                                    <span>
                                        {{ __('settings.org.camera_photos_staff_label') }}
                                        <br><span class="wp-hint">{{ __('settings.org.camera_photos_staff_hint') }}</span>
                                    </span>
                                </label>
                            @endif
                        </div>
                    </div>

                    <div class="wp-settings-subblock">
                        <h3 class="wp-settings-subblock-title">{{ __('settings.groups.security') }}</h3>
                        <div class="wp-stack">
                            <label class="wp-switch wp-check--boxed">
                                <input type="checkbox" wire:model.live="backofficePhoneLogin">
                                <span class="wp-switch__track" aria-hidden="true"></span>
                                <span>
                                    {{ __('settings.security.passkey_login') }}
                                    <br><span class="wp-hint">{{ __('settings.security.passkey_login_hint') }}</span>
                                </span>
                            </label>
                            <label class="wp-check wp-check--boxed">
                                <input type="checkbox" wire:model="loginAlertEnabled">
                                <span>
                                    {{ __('settings.security.alert_hours') }}
                                    <br><span class="wp-hint">{{ __('settings.security.alert_hours_hint') }}</span>
                                </span>
                            </label>
                            <div class="wp-cluster">
                                <label class="wp-field">
                                    <span class="wp-label">{{ __('settings.security.alert_start') }}</span>
                                    <input type="time" class="wp-input" wire:model="loginAlertStart">
                                </label>
                                <label class="wp-field">
                                    <span class="wp-label">{{ __('settings.security.alert_end') }}</span>
                                    <input type="time" class="wp-input" wire:model="loginAlertEnd">
                                </label>
                            </div>
                            @error('loginAlertStart') <p class="wp-error">{{ $message }}</p> @enderror
                            @error('loginAlertEnd') <p class="wp-error">{{ $message }}</p> @enderror
                            <button type="button" class="btn btn--primary btn--sm" wire:click="saveLoginSecurity">{{ __('settings.security.save') }}</button>
                        </div>
                    </div>

                    <div class="wp-settings-subblock">
                        <h3 class="wp-settings-subblock-title">{{ __('settings.org.translations_label') }}</h3>
                        <label class="wp-switch wp-check--boxed">
                            <input type="checkbox" wire:model.live="translationsEnabled">
                            <span class="wp-switch__track" aria-hidden="true"></span>
                            <span>
                                {{ __('settings.org.translations_label') }}
                                <br><span class="wp-hint">{{ __('settings.org.translations_hint') }}</span>
                            </span>
                        </label>
                    </div>
                @endif
            </div>
        </x-wp-settings-section>
    @endif

    @if ($showTimeSection)
        <x-wp-settings-section
            id="settings-time"
            :title="__('settings.sections.time.title')"
            :lead="__('settings.sections.time.lead')"
        >
            <p class="wp-muted wp-text-sm">{{ __('settings.time_clock.lead') }}</p>
            <div class="wp-stack wp-settings-subblocks">
                <form wire:submit="saveTimeClockSecurity" class="wp-stack wp-settings-subblocks">
                    @unless ($checkmateMode ?? false)
                        <div class="wp-settings-subblock">
                            <h3 class="wp-settings-subblock-title">{{ __('settings.groups.clock_workers') }}</h3>
                            <div class="wp-stack">
                                <label class="wp-switch">
                                    <input type="checkbox" wire:model="timeBackofficeClock">
                                    <span class="wp-switch__track" aria-hidden="true"></span>
                                    <span>{{ __('settings.time_clock.backoffice_clock') }}</span>
                                </label>
                                <p class="wp-hint">{{ __('settings.time_clock.backoffice_clock_hint') }}</p>
                                @error('time_backoffice_clock') <p class="wp-error">{{ $message }}</p> @enderror

                                <label class="wp-switch">
                                    <input type="checkbox" wire:model="timeAllowExternalWorkers">
                                    <span class="wp-switch__track" aria-hidden="true"></span>
                                    <span>{{ __('settings.time_clock.allow_external_workers') }}</span>
                                </label>
                                <p class="wp-hint">{{ __('settings.time_clock.allow_external_workers_hint') }}</p>
                                @error('time_allow_external_workers') <p class="wp-error">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    @endunless

                    <div class="wp-settings-subblock">
                        <h3 class="wp-settings-subblock-title">{{ __('settings.time_clock.title') }}</h3>
                        <div class="wp-stack">
                            <label class="wp-switch">
                                <input type="checkbox" wire:model="timeRequireWorkerPin">
                                <span class="wp-switch__track" aria-hidden="true"></span>
                                <span>{{ __('settings.time_clock.require_pin') }}</span>
                            </label>
                            <p class="wp-hint">{{ __('settings.time_clock.require_pin_hint') }}</p>
                            @error('timeRequireWorkerPin') <p class="wp-error">{{ $message }}</p> @enderror

                            @unless ($checkmateMode ?? false)
                            <div class="wp-field">
                                <label class="wp-label" for="timeWorkerLockoutRelease">{{ __('settings.time_clock.lockout_release') }}</label>
                                <select id="timeWorkerLockoutRelease" class="wp-select" wire:model="timeWorkerLockoutRelease">
                                    @foreach (\App\Enums\WorkerLockoutRelease::cases() as $lockoutRelease)
                                        <option value="{{ $lockoutRelease->value }}">{{ __($lockoutRelease->labelKey()) }}</option>
                                    @endforeach
                                </select>
                                <p class="wp-hint">{{ __('settings.time_clock.lockout_release_hint') }}</p>
                                @error('worker_lockout_release_minutes') <p class="wp-error">{{ $message }}</p> @enderror
                            </div>
                            @endunless

                            @unless ($checkmateMode ?? false)
                            <label class="wp-switch">
                                <input type="checkbox" wire:model="timeWorkerPasskeys">
                                <span class="wp-switch__track" aria-hidden="true"></span>
                                <span>{{ __('settings.time_clock.worker_passkeys') }}</span>
                            </label>
                            <p class="wp-hint">{{ __('settings.time_clock.worker_passkeys_hint') }}</p>
                            @error('timeWorkerPasskeys') <p class="wp-error">{{ $message }}</p> @enderror
                            @endunless

                            @if (! ($checkmateMode ?? false))
                                <label class="wp-switch">
                                    <input type="checkbox" wire:model="timeEvacuationList">
                                    <span class="wp-switch__track" aria-hidden="true"></span>
                                    <span>{{ __('settings.time_clock.evacuation_list') }}</span>
                                </label>
                                <p class="wp-hint">{{ __('settings.time_clock.evacuation_list_hint') }}</p>
                            @endif
                        </div>
                    </div>

                    <div class="wp-settings-subblock">
                        <h3 class="wp-settings-subblock-title">{{ __('settings.time_clock.work_on_location_title') }}</h3>
                        <p class="wp-muted wp-text-sm">{{ __('settings.time_clock.work_on_location_hint') }}</p>
                        <div class="wp-stack">
                            @unless ($checkmateMode ?? false)
                            <label class="wp-switch">
                                <input type="checkbox" wire:model="timeGpsOnClock">
                                <span class="wp-switch__track" aria-hidden="true"></span>
                                <span>{{ __('settings.time_clock.gps_on_clock') }}</span>
                            </label>
                            <p class="wp-hint">{{ __('settings.time_clock.gps_on_clock_hint') }}</p>
                            @endunless

                            <label class="wp-switch">
                                <input type="checkbox" wire:model="timeGpsVisits">
                                <span class="wp-switch__track" aria-hidden="true"></span>
                                <span>{{ __('settings.time_clock.gps_visits') }}</span>
                            </label>
                            <p class="wp-hint">{{ __('settings.time_clock.gps_visits_hint') }}</p>
                            {{-- Straal alleen tonen als werkbezoeken aanstaan; het veld blijft in het formulier zodat de waarde bewaard blijft. --}}
                            <div class="wp-field" x-show="$wire.timeGpsVisits" x-cloak>
                                <label class="wp-label" for="timeGpsVisitRadius">{{ __('settings.time_clock.gps_visit_radius') }}</label>
                                <div class="wp-cluster">
                                    <div class="wp-field--code">
                                        <input type="number" id="timeGpsVisitRadius" class="wp-input" wire:model="timeGpsVisitRadiusMeters" min="10" max="2000" step="5">
                                    </div>
                                    <p class="wp-muted wp-text-sm">{{ __('settings.time_clock.gps_visit_radius_hint') }}</p>
                                </div>
                            </div>
                            @error('time_gps_visit_radius_meters') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <button type="submit" class="btn btn--primary btn--sm">{{ __('settings.time_clock.save') }}</button>
                </form>

                @if ($hasTimeModule && ! ($checkmateMode ?? false))
                    <div class="wp-settings-subblock">
                        <h3 id="settings-roster" class="wp-settings-subblock-title">{{ __('settings.time_clock.roster') }}</h3>
                        <form wire:submit="saveTimeRoster" class="wp-stack">
                            <label class="wp-switch">
                                <input type="checkbox" wire:model="timeRosterEnabled">
                                <span class="wp-switch__track" aria-hidden="true"></span>
                                <span>{{ __('settings.time_clock.roster_label') }}</span>
                            </label>
                            <p class="wp-hint">{{ __('settings.time_clock.roster_hint') }}</p>
                            @error('time_roster_enabled') <p class="wp-error">{{ $message }}</p> @enderror
                            @if ($timeRosterEnabled)
                                <label class="wp-switch">
                                    <input type="checkbox" wire:model="timeTeamRoster">
                                    <span class="wp-switch__track" aria-hidden="true"></span>
                                    <span>{{ __('settings.time_clock.team_roster') }}</span>
                                </label>
                                <p class="wp-hint">{{ __('settings.time_clock.team_roster_hint') }}</p>
                                @error('time_team_roster') <p class="wp-error">{{ $message }}</p> @enderror
                                <label class="wp-switch">
                                    <input type="checkbox" wire:model="timeClockReminders">
                                    <span class="wp-switch__track" aria-hidden="true"></span>
                                    <span>{{ __('settings.time_clock.clock_reminders') }}</span>
                                </label>
                                <p class="wp-hint">{{ __('settings.time_clock.clock_reminders_hint') }}</p>
                                @error('time_clock_reminders') <p class="wp-error">{{ $message }}</p> @enderror
                                <div class="wp-field">
                                    <label class="wp-label" for="timeClockReminderMinutes">{{ __('settings.time_clock.clock_reminder_minutes') }}</label>
                                    <div class="wp-cluster">
                                        <div class="wp-field--code">
                                            <input type="number" id="timeClockReminderMinutes" class="wp-input" wire:model="timeClockReminderMinutes" min="1" max="60" step="1">
                                        </div>
                                        <p class="wp-muted wp-text-sm">{{ __('settings.time_clock.clock_reminder_minutes_hint') }}</p>
                                    </div>
                                </div>
                                @error('time_clock_reminder_minutes') <p class="wp-error">{{ $message }}</p> @enderror
                            @endif
                            <button type="submit" class="btn btn--primary btn--sm">{{ __('common.button.save') }}</button>
                        </form>
                    </div>
                @endif
            </div>
        </x-wp-settings-section>
    @endif

    @if ($canManageOrganisation)
        <x-wp-settings-section
            id="settings-work"
            :title="__('settings.sections.work.title')"
            :lead="__('settings.sections.work.lead')"
        >
            <div class="wp-stack wp-settings-subblocks">
                @unless ($checkmateMode ?? false)
                    <div class="wp-settings-subblock">
                        <h3 id="settings-work-menu" class="wp-settings-subblock-title">{{ __('settings.work_menu.title') }}</h3>
                        <form wire:submit="saveWorkMenuSettings" class="wp-stack">
                            <p class="wp-muted wp-text-sm">{{ __('settings.work_menu.hint') }}</p>
                            <div class="wp-stack-tight">
                                <label class="wp-switch">
                                    <input type="checkbox" wire:model.live="workMenuIssuesTasksEnabled">
                                    <span class="wp-switch__track" aria-hidden="true"></span>
                                    <span>
                                        {{ __('settings.work_menu.issues_tasks_label') }}
                                        <br><span class="wp-hint">{{ __('settings.work_menu.issues_tasks_hint') }}</span>
                                    </span>
                                </label>
                                @if ($workMenuIssuesTasksEnabled)
                                <label class="wp-switch">
                                    <input type="checkbox" wire:model="workMenuInspectionRoundsEnabled">
                                    <span class="wp-switch__track" aria-hidden="true"></span>
                                    <span>
                                        {{ __('settings.work_menu.inspection_rounds_label') }}
                                        <br><span class="wp-hint">{{ __('settings.work_menu.inspection_rounds_hint') }}</span>
                                    </span>
                                </label>
                                <label class="wp-switch">
                                    <input type="checkbox" wire:model="workMenuChecklistsEnabled">
                                    <span class="wp-switch__track" aria-hidden="true"></span>
                                    <span>
                                        {{ __('settings.work_menu.checklists_label') }}
                                        <br><span class="wp-hint">{{ __('settings.work_menu.checklists_hint') }}</span>
                                    </span>
                                </label>
                                <label class="wp-switch">
                                    <input type="checkbox" wire:model="workMenuUnitChecksEnabled">
                                    <span class="wp-switch__track" aria-hidden="true"></span>
                                    <span>
                                        {{ __('settings.work_menu.unit_checks_label') }}
                                        <br><span class="wp-hint">{{ __('settings.work_menu.unit_checks_hint') }}</span>
                                    </span>
                                </label>
                                <label class="wp-switch">
                                    <input type="checkbox" wire:model="workMenuCalendarEnabled">
                                    <span class="wp-switch__track" aria-hidden="true"></span>
                                    <span>
                                        {{ __('settings.work_menu.calendar_label') }}
                                        <br><span class="wp-hint">{{ __('settings.work_menu.calendar_hint') }}</span>
                                    </span>
                                </label>
                                <label class="wp-switch">
                                    <input type="checkbox" wire:model="workMenuReservationsEnabled">
                                    <span class="wp-switch__track" aria-hidden="true"></span>
                                    <span>
                                        {{ __('settings.work_menu.reservations_label') }}
                                        <br><span class="wp-hint">{{ __('settings.work_menu.reservations_hint') }}</span>
                                    </span>
                                </label>
                                <label class="wp-switch">
                                    <input type="checkbox" wire:model="workMenuUnitMeasurementsEnabled">
                                    <span class="wp-switch__track" aria-hidden="true"></span>
                                    <span>
                                        {{ __('settings.work_menu.unit_measurements_label') }}
                                        <br><span class="wp-hint">{{ __('settings.work_menu.unit_measurements_hint') }}</span>
                                    </span>
                                </label>
                                @endif
                            </div>
                            <button type="submit" class="btn btn--primary btn--sm">{{ __('settings.work_menu.confirm') }}</button>
                        </form>
                    </div>
                @endunless

                <div class="wp-settings-subblock">
                    <h3 class="wp-settings-subblock-title">{{ __('settings.customers_on_location.title') }}</h3>
                    <p class="wp-muted wp-text-sm">{{ __('settings.customers_on_location.lead') }}</p>
                    <form wire:submit="saveCustomersOnLocation" class="wp-stack">
                        <label class="wp-switch">
                            <input
                                type="checkbox"
                                wire:model="customersOnLocation"
                                @disabled($checkmateMode ?? false)
                            >
                            <span class="wp-switch__track" aria-hidden="true"></span>
                            <span>{{ __('settings.customers_on_location.label') }}</span>
                        </label>
                        <p class="wp-hint">
                            @if ($checkmateMode ?? false)
                                {{ __('settings.customers_on_location.checkmate_hint') }}
                            @else
                                {{ __('settings.customers_on_location.hint') }}
                            @endif
                        </p>
                        @error('customersOnLocation') <p class="wp-error">{{ $message }}</p> @enderror
                        @unless ($checkmateMode ?? false)
                            <button type="submit" class="btn btn--primary btn--sm">{{ __('settings.customers_on_location.save') }}</button>
                        @endunless
                    </form>
                </div>

                @unless ($checkmateMode ?? false)
                    <div class="wp-settings-subblock">
                        <h3 id="settings-messages" class="wp-settings-subblock-title">{{ __('settings.messages.title') }}</h3>
                        <p class="wp-muted wp-text-sm">{{ __('settings.messages.lead') }}</p>
                        <form wire:submit="saveMessagesSettings" class="wp-stack">
                            <label class="wp-switch">
                                <input type="checkbox" wire:model.live="messagesEnabled">
                                <span class="wp-switch__track" aria-hidden="true"></span>
                                <span>{{ __('settings.messages.label') }}</span>
                            </label>
                            <p class="wp-hint">{{ __('settings.messages.hint') }}</p>
                            @if ($messagesEnabled)
                                <fieldset class="wp-stack-tight">
                                    <legend class="wp-label">{{ __('settings.messages.scope_label') }}</legend>
                                    <label class="wp-check">
                                        <input type="radio" wire:model="messagesContactScope" value="location">
                                        <span>{{ __('settings.messages.scope_location') }}</span>
                                    </label>
                                    <label class="wp-check">
                                        <input type="radio" wire:model="messagesContactScope" value="tenant">
                                        <span>{{ __('settings.messages.scope_tenant') }}</span>
                                    </label>
                                </fieldset>
                            @endif
                            @error('messagesEnabled') <p class="wp-error">{{ $message }}</p> @enderror
                            @error('messagesContactScope') <p class="wp-error">{{ $message }}</p> @enderror
                            <button type="submit" class="btn btn--primary btn--sm">{{ __('settings.messages.save') }}</button>
                        </form>
                    </div>

                    <div class="wp-settings-subblock">
                        <h3 class="wp-settings-subblock-title">{{ __('settings.org.photo_album_label') }}</h3>
                        <label class="wp-switch wp-check--boxed">
                            <input type="checkbox" wire:model.live="photoAlbumEnabled">
                            <span class="wp-switch__track" aria-hidden="true"></span>
                            <span>
                                {{ __('settings.org.photo_album_label') }}
                                <br><span class="wp-hint">{{ __('settings.org.photo_album_hint') }}</span>
                            </span>
                        </label>
                    </div>
                @endunless
            </div>
        </x-wp-settings-section>
    @endif

    @if ($showBrandingSection)
        <x-wp-settings-section
            id="settings-branding"
            :title="__('settings.sections.branding.title')"
            :lead="__('settings.sections.branding.lead')"
        >
            <div class="wp-stack wp-settings-subblocks">
                <div class="wp-settings-subblock" x-data="{ target: 'portal' }">
                    <h3 class="wp-settings-subblock-title">{{ __('settings.org.background_label') }}</h3>

                    <div class="wp-portal-bg-settings wp-stack-tight">
                        <div class="wp-field">
                            <label class="wp-label" for="backgroundTarget">{{ __('settings.org.background_target_label') }}</label>
                            <select id="backgroundTarget" class="wp-select wp-portal-bg-preset-select" x-model="target">
                                <option value="portal">{{ __('settings.org.portal_background_label') }}</option>
                                <option value="shell">{{ __('settings.org.shell_background_label') }}</option>
                            </select>
                            <p class="wp-muted wp-text-sm" x-show="target === 'portal'">{{ __('settings.org.portal_background_hint') }}</p>
                            <p class="wp-muted wp-text-sm" x-show="target === 'shell'" x-cloak>{{ __('settings.org.shell_background_hint') }}</p>
                        </div>

                        <div class="wp-stack-tight" x-show="target === 'portal'">
                            <div class="wp-field">
                                <label class="wp-label" for="portalBackgroundStockPreset">{{ __('settings.qr_stickers.branding.preset_label') }}</label>
                                <select
                                    id="portalBackgroundStockPreset"
                                    class="wp-select wp-portal-bg-preset-select"
                                    wire:model.live="portalBackgroundStockPreset"
                                >
                                    <option value="">{{ __('settings.org.portal_background_stock_none') }}</option>
                                    @foreach ($qrPrintableBackgroundPresets as $preset)
                                        <option value="{{ $preset['value'] }}">{{ $preset['label'] }}</option>
                                    @endforeach
                                </select>
                                @error('portalBackgroundStockPreset') <p class="wp-error">{{ $message }}</p> @enderror
                                <p class="wp-muted wp-text-sm">{{ __('settings.org.portal_background_stock_hint') }}</p>
                            </div>

                            <div class="wp-field wp-portal-bg-upload">
                                <span class="wp-label">{{ __('settings.org.portal_background_upload_label') }}</span>
                                @if ($portalBackgroundUrl)
                                    <img
                                        src="{{ $portalBackgroundUrl }}"
                                        alt="{{ __('settings.org.portal_background_preview_alt') }}"
                                        class="wp-portal-bg-preview"
                                        wire:key="portal-bg-inline-{{ md5($portalBackgroundUrl) }}"
                                    >
                                @endif
                                <x-wp-file-input wireModel="portalBackground" id="portalBackgroundInline" accept="image/*" />
                                @error('portalBackground') <p class="wp-error">{{ $message }}</p> @enderror
                                @if (filled($organisationTenant->portal_background_path))
                                    <div class="wp-cluster">
                                        <button
                                            type="button"
                                            class="btn btn--ghost btn--sm"
                                            wire:click="removeOrganisationPortalBackground"
                                            wire:confirm="{{ __('settings.org.portal_background_remove_confirm') }}"
                                        >
                                            {{ __('settings.org.portal_background_remove') }}
                                        </button>
                                    </div>
                                @endif
                            </div>
                        </div>

                        <div class="wp-stack-tight" x-show="target === 'shell'" x-cloak>
                            <div class="wp-field">
                                <label class="wp-label" for="shellBackgroundStockPreset">{{ __('settings.qr_stickers.branding.preset_label') }}</label>
                                <select
                                    id="shellBackgroundStockPreset"
                                    class="wp-select wp-portal-bg-preset-select"
                                    wire:model.live="shellBackgroundStockPreset"
                                >
                                    <option value="">{{ __('settings.org.shell_background_stock_none') }}</option>
                                    @foreach ($qrPrintableBackgroundPresets as $preset)
                                        <option value="{{ $preset['value'] }}">{{ $preset['label'] }}</option>
                                    @endforeach
                                    @foreach (\App\Support\TenantPortalBackground::shellAssetChoices() as $assetChoice)
                                        <option value="{{ $assetChoice['value'] }}">{{ $assetChoice['label'] }}</option>
                                    @endforeach
                                </select>
                                @error('shellBackgroundStockPreset') <p class="wp-error">{{ $message }}</p> @enderror
                                <p class="wp-muted wp-text-sm">{{ __('settings.org.shell_background_stock_hint') }}</p>
                            </div>

                            <div class="wp-field wp-portal-bg-upload">
                                <span class="wp-label">{{ __('settings.org.shell_background_upload_label') }}</span>
                                @if ($shellBackgroundUrl)
                                    <img
                                        src="{{ $shellBackgroundUrl }}"
                                        alt="{{ __('settings.org.shell_background_preview_alt') }}"
                                        class="wp-portal-bg-preview"
                                        wire:key="shell-bg-inline-{{ md5($shellBackgroundUrl) }}"
                                    >
                                @endif
                                <x-wp-file-input wireModel="shellBackground" id="shellBackgroundInline" accept="image/*" />
                                @error('shellBackground') <p class="wp-error">{{ $message }}</p> @enderror
                                @if (filled($organisationTenant->shell_background_path))
                                    <div class="wp-cluster">
                                        <button
                                            type="button"
                                            class="btn btn--ghost btn--sm"
                                            wire:click="removeOrganisationShellBackground"
                                            wire:confirm="{{ __('settings.org.shell_background_remove_confirm') }}"
                                        >
                                            {{ __('settings.org.shell_background_remove') }}
                                        </button>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                <div class="wp-settings-subblock">
                    <h3 class="wp-settings-subblock-title">{{ __('settings.org.portal_colors_label') }}</h3>
                    <form wire:submit="saveOrganisationInline" class="wp-stack-tight">
                        <div class="wp-settings-split">
                            <div class="wp-stack-tight">
                                <div class="wp-field">
                                    <label class="wp-label" for="customThemeBgInline">{{ __('settings.org.custom_theme_bg_label') }}</label>
                                    <div class="wp-color-input-row">
                                        <input type="color" id="customThemeBgInline" wire:model.live="customThemeBg" class="wp-color-input-swatch">
                                        <input type="text" wire:model.live="customThemeBg" class="wp-input wp-color-input-hex" placeholder="#e7e8ec" pattern="^#[a-fA-F0-9]{6}$">
                                    </div>
                                    @error('customThemeBg') <p class="wp-error">{{ $message }}</p> @enderror
                                </div>
                                <div class="wp-field">
                                    <label class="wp-label" for="customThemeBtnInline">{{ __('settings.org.custom_theme_btn_label') }}</label>
                                    <div class="wp-color-input-row">
                                        <input type="color" id="customThemeBtnInline" wire:model.live="customThemeBtn" class="wp-color-input-swatch">
                                        <input type="text" wire:model.live="customThemeBtn" class="wp-input wp-color-input-hex" placeholder="#059669" pattern="^#[a-fA-F0-9]{6}$">
                                    </div>
                                    @error('customThemeBtn') <p class="wp-error">{{ $message }}</p> @enderror
                                </div>

                                <div class="wp-cluster wp-settings-theme-save">
                                    <button type="submit" class="btn btn--primary btn--sm">{{ __('common.button.save') }}</button>
                                </div>
                            </div>

                            <div class="wp-settings-split-preview wp-theme-preview">
                                <div
                                    class="wp-theme-preview-card"
                                    x-data="{
                                        bg: @js($customThemeBg),
                                        btn: @js($customThemeBtn)
                                    }"
                                    x-init="$watch('$wire.customThemeBg', (val) => { bg = val; }); $watch('$wire.customThemeBtn', (val) => { btn = val; });"
                                    :style="{
                                        backgroundColor: bg,
                                        border: '8px solid #1f2937',
                                        borderRadius: '24px',
                                        padding: '1rem',
                                        minHeight: '280px',
                                        maxWidth: '200px',
                                        margin: '0 auto',
                                        boxShadow: '0 4px 6px rgba(0, 0, 0, 0.1)'
                                    }"
                                >
                                    <div class="wp-theme-preview-header">
                                        <div class="wp-theme-preview-title">{{ __('settings.org.theme_preview_title') }}</div>
                                        <div class="wp-theme-preview-subtitle">{{ __('settings.org.theme_preview_subtitle') }}</div>
                                    </div>
                                    <div class="wp-theme-preview-actions">
                                        <button type="button" class="btn btn--primary btn--sm btn--block wp-theme-preview-btn"
                                            :style="{ backgroundColor: btn, borderColor: btn }">
                                            {{ __('settings.org.theme_preview_report') }}
                                        </button>
                                        <button type="button" class="btn btn--primary btn--sm btn--block wp-theme-preview-btn"
                                            :style="{ backgroundColor: btn, borderColor: btn }">
                                            {{ __('settings.org.theme_preview_issues') }}
                                        </button>
                                        <div class="wp-theme-preview-card">
                                            <div class="wp-theme-preview-card-label">{{ __('settings.org.theme_preview_issue_label') }}</div>
                                            <div class="wp-theme-preview-card-title">{{ __('settings.org.theme_preview_issue_title') }}</div>
                                            <div class="wp-theme-preview-card-desc">{{ __('settings.org.theme_preview_issue_desc') }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>

                @unless ($checkmateMode ?? false)
                    <div class="wp-settings-subblock">
                        <h3 class="wp-settings-subblock-title">{{ __('settings.qr_stickers.title') }}</h3>
                        <p class="wp-muted wp-text-sm">{{ __('settings.qr_stickers.hint') }}</p>
                        @include('livewire.pages.partials.qr-branding-editor')
                    </div>
                @endunless
            </div>
        </x-wp-settings-section>
    @endif

    @if ($showIntegrationsSection)
        <x-wp-settings-section
            id="settings-integrations"
            :title="__('settings.sections.integrations.title')"
            :lead="__('settings.sections.integrations.lead')"
            :open-by-default="in_array(request()->query('open'), ['presence', 'privacy'], true)"
        >
            <div class="wp-stack wp-settings-subblocks">
                @if ($canManageOrganisation && ($hasTimeModule || ($checkmateMode ?? false)))
                    <div id="settings-presence" @class(['wp-settings-subblock', 'wp-settings-subblock--locked' => ! $presenceComplianceEnabled])>
                        <h3 class="wp-settings-subblock-title">{{ __('settings.presence.title') }}</h3>
                        <div class="wp-stack-tight">
                            @if (! $presenceComplianceEnabled)
                                @if ($presenceComplianceRequested ?? false)
                                    <div class="wp-flash wp-flash--muted" role="status">
                                        {{ __('settings.presence.request_pending') }}
                                    </div>
                                @elseif ($checkmateMode ?? false)
                                    <p class="wp-muted wp-text-sm">{{ __('settings.presence.lead') }}</p>
                                    <p class="wp-muted wp-text-sm">{{ __('settings.presence.request_intro') }}</p>
                                    <form wire:submit="requestPresenceCompliance" class="wp-stack">
                                        <div class="wp-field">
                                            <label class="wp-label" for="enterpriseNumber">{{ __('settings.presence.enterprise_number') }}</label>
                                            <input type="text" id="enterpriseNumber" class="wp-input" wire:model="enterpriseNumber" autocomplete="off" inputmode="numeric">
                                            <p class="wp-hint">{{ __('settings.presence.enterprise_hint') }}</p>
                                            @error('enterpriseNumber') <p class="wp-error">{{ $message }}</p> @enderror
                                        </div>
                                        <div class="wp-field">
                                            <label class="wp-label" for="foreignVatNumber">{{ __('settings.presence.foreign_vat') }}</label>
                                            <input type="text" id="foreignVatNumber" class="wp-input" wire:model="foreignVatNumber" autocomplete="off">
                                            <p class="wp-hint">{{ __('settings.presence.foreign_vat_hint') }}</p>
                                            @error('foreignVatNumber') <p class="wp-error">{{ $message }}</p> @enderror
                                        </div>
                                        <button type="submit" class="btn btn--primary btn--sm">{{ __('settings.presence.request_submit') }}</button>
                                    </form>
                                @else
                                    <p class="wp-muted wp-text-sm">{{ __('settings.presence.lead') }}</p>
                                    <p class="wp-muted wp-text-sm">{{ __('settings.presence.request_hint') }}</p>
                                    <a href="mailto:{{ __('contact.email') }}" class="btn btn--ghost btn--sm">{{ __('contact.email') }}</a>
                                @endif
                                @error('presenceComplianceEnabled') <p class="wp-error">{{ $message }}</p> @enderror
                            @else
                                <p class="wp-muted wp-text-sm">{{ __('settings.presence.enabled_note') }}</p>
                                <form wire:submit="savePresenceCompliance" class="wp-stack">
                                    @if (count($availablePresenceScopes) > 1)
                                        <div class="wp-field">
                                            <label class="wp-label" for="presenceComplianceScope">{{ __('settings.presence.scope') }}</label>
                                            <select id="presenceComplianceScope" class="wp-select" wire:model="presenceComplianceScope">
                                                @foreach ($availablePresenceScopes as $scope)
                                                    <option value="{{ $scope->value }}">{{ __($scope->settingsLabelKey()) }}</option>
                                                @endforeach
                                            </select>
                                            @error('presenceComplianceScope') <p class="wp-error">{{ $message }}</p> @enderror
                                        </div>
                                    @endif

                                    <div class="wp-field">
                                        <label class="wp-label" for="enterpriseNumber">{{ __('settings.presence.enterprise_number') }}</label>
                                        <input type="text" id="enterpriseNumber" class="wp-input" wire:model="enterpriseNumber" autocomplete="off" inputmode="numeric">
                                        <p class="wp-hint">{{ __('settings.presence.enterprise_hint') }}</p>
                                        @error('enterpriseNumber') <p class="wp-error">{{ $message }}</p> @enderror
                                    </div>

                                    <div class="wp-field">
                                        <label class="wp-label" for="foreignVatNumber">{{ __('settings.presence.foreign_vat') }}</label>
                                        <input type="text" id="foreignVatNumber" class="wp-input" wire:model="foreignVatNumber" autocomplete="off">
                                        <p class="wp-hint">{{ __('settings.presence.foreign_vat_hint') }}</p>
                                        @error('foreignVatNumber') <p class="wp-error">{{ $message }}</p> @enderror
                                    </div>

                                    <button type="submit" class="btn btn--primary btn--sm">{{ __('settings.presence.save') }}</button>
                                </form>

                                <p class="wp-mt-4">
                                    <a href="{{ route('time.ciao.index') }}" class="btn btn--sm btn--surface">{{ __('settings.presence.view_all') }}</a>
                                </p>
                            @endif
                        </div>
                    </div>
                @endif

                @if ($canManageOrganisation)
                    <div id="settings-privacy" class="wp-settings-subblock">
                        <h3 class="wp-settings-subblock-title">{{ __('settings.privacy.title') }}</h3>
                        <p class="wp-muted">{{ __('settings.privacy.hint') }}</p>
                        <div
                            x-data="{
                                downloading: false,
                                error: null,
                                async downloadExport() {
                                    if (this.downloading) {
                                        return;
                                    }

                                    this.downloading = true;
                                    this.error = null;

                                    try {
                                        await window.wpDownloadAuthenticatedFile(
                                            @js(route('account.data-export')),
                                            'application/zip,*/*',
                                        );
                                    } catch (exception) {
                                        this.error = exception?.message || @js(__('settings.privacy.download_failed'));
                                    } finally {
                                        this.downloading = false;
                                    }
                                },
                            }"
                        >
                            <button
                                type="button"
                                class="btn btn--ghost btn--sm"
                                @click="downloadExport()"
                                :disabled="downloading"
                                :aria-busy="downloading"
                            >
                                <span class="wp-cluster" x-show="downloading" x-cloak>
                                    <x-wp-hourglass size="sm" :visible="true" />
                                    <span>{{ __('settings.privacy.preparing') }}</span>
                                </span>
                                <span x-show="!downloading">{{ __('settings.privacy.download') }}</span>
                            </button>
                            <p class="wp-error wp-text-sm" x-show="error" x-text="error" x-cloak></p>
                        </div>
                    </div>
                @endif

                @if ($showApiLink)
                    <div class="wp-settings-subblock">
                        <h3 class="wp-settings-subblock-title">{{ __('settings.api.nav') }}</h3>
                        <div class="wp-stack-tight">
                            <p class="wp-muted wp-text-sm">{{ __('settings.api.subtitle') }}</p>
                            <div class="wp-cluster">
                                <a href="{{ route('settings.api') }}" class="btn btn--ghost btn--sm">{{ __('settings.groups.api_open') }}</a>
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </x-wp-settings-section>
    @endif

    <x-wp-settings-section
        id="settings-account"
        :title="__('settings.sections.account.title')"
        :lead="__('settings.sections.account.lead')"
    >
        <div class="wp-stack wp-settings-subblocks">
            <div class="wp-settings-subblock">
                <h3 class="wp-settings-subblock-title">{{ __('settings.style.title') }}</h3>
                <div class="wp-stack-tight">
                    <p class="wp-muted">{{ __('settings.style.hint') }}</p>
                    <div class="wp-style-options" role="radiogroup" aria-label="{{ __('settings.style.title') }}">
                        @foreach ($themeChoices as $choice)
                            <label class="wp-style-option {{ $uiTheme === $choice->value ? 'is-selected' : '' }}">
                                <input
                                    type="radio"
                                    name="uiTheme"
                                    value="{{ $choice->value }}"
                                    wire:model.live="uiTheme"
                                    class="wp-style-option-input"
                                >
                                <span class="wp-style-option-label">{{ __('settings.style.options.'.$choice->value.'.label') }}</span>
                                <span class="wp-style-option-desc">{{ __('settings.style.options.'.$choice->value.'.description') }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>

            @can('managePasskeys', auth()->user())
                <div class="wp-settings-subblock">
                    <h3 id="settings-passkeys" class="wp-settings-subblock-title">{{ __('settings.passkeys.title') }}</h3>
                    <livewire:auth.my-passkeys />
                </div>
            @endcan

            @if ($organisationTenant && ! ($checkmateMode ?? false) && ($organisationTenant?->workMenuIssuesTasksEnabled() ?? true))
                <div class="wp-settings-subblock">
                    <h3 class="wp-settings-subblock-title">{{ __('settings.notifications.title') }}</h3>
                    <p class="wp-muted wp-text-sm">{{ __('settings.notifications.hint') }}</p>
                    <label class="wp-switch wp-check--boxed">
                        <input type="checkbox" wire:model.live="notifyOnNewIssueEmail">
                        <span class="wp-switch__track" aria-hidden="true"></span>
                        <span>
                            {{ __('settings.notifications.new_qr_issue_label') }}
                            <br><span class="wp-hint">{{ __('settings.notifications.new_qr_issue_hint') }}</span>
                        </span>
                    </label>
                </div>
            @endif
        </div>
    </x-wp-settings-section>

    @if ($canManageOrganisation && $showOrgModal)
        @teleport('body')
        <x-wp-modal closeMethod="closeOrgModal" aria-labelledby="org-edit-title">
            <form wire:submit="saveOrganisation" class="wp-card wp-modal-card wp-modal-card--form">
                <div class="wp-modal-head wp-modal-head--bordered">
                    <div class="wp-stack-tight">
                        <h2 id="org-edit-title" class="wp-section-title">{{ __('settings.org.modal_title') }}</h2>
                        <p class="wp-muted wp-text-sm">{{ __('settings.org.modal_hint') }}</p>
                    </div>
                    <x-wp-modal-close wire:click="closeOrgModal" />
                </div>

                <div class="wp-modal-body wp-stack">
                    <div class="wp-field">
                        <input type="text" id="orgName" class="wp-input" wire:model="orgName"
                               placeholder="{{ __('settings.org.placeholder_name') }}" autocomplete="organization">
                        @error('name') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="wp-field">
                        <input type="email" id="orgEmail" class="wp-input" wire:model="orgEmail"
                               placeholder="{{ __('settings.org.placeholder_email') }}" autocomplete="email">
                        @error('email') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="wp-field">
                        <input type="text" id="orgPhone" class="wp-input" wire:model="orgPhone"
                               placeholder="{{ __('settings.org.placeholder_phone') }}" autocomplete="tel">
                        @error('phone') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="wp-field">
                        <input type="text" id="orgStreet" class="wp-input" wire:model="orgStreet"
                               placeholder="{{ __('settings.org.placeholder_street') }}" autocomplete="street-address">
                        @error('street') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="wp-form-grid-2">
                        <div class="wp-field">
                            <input type="text" id="orgHouseNumber" class="wp-input" wire:model="orgHouseNumber"
                                   placeholder="{{ __('settings.org.placeholder_house_number') }}">
                            @error('house_number') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="wp-field">
                            <input type="text" id="orgPostalCode" class="wp-input" wire:model="orgPostalCode"
                                   placeholder="{{ __('settings.org.placeholder_postal_code') }}" autocomplete="postal-code">
                            @error('postal_code') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="wp-field">
                        <input type="text" id="orgCity" class="wp-input" wire:model="orgCity"
                               placeholder="{{ __('settings.org.placeholder_city') }}" autocomplete="address-level2">
                        @error('city') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="wp-field">
                        <input type="text" id="orgCountryCode" class="wp-input" wire:model="orgCountryCode"
                               maxlength="2" placeholder="{{ __('settings.org.placeholder_country') }}"
                               autocomplete="country">
                        @error('country_code') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="wp-modal-foot">
                    <button type="button" class="btn btn--ghost" wire:click="closeOrgModal">{{ __('common.button.cancel') }}</button>
                    <button type="submit" class="btn btn--primary">{{ __('common.button.save') }}</button>
                </div>
            </form>
        </x-wp-modal>
        @endteleport
    @endif
</div>
