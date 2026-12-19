<div class="wp-stack" @if ($canAct ?? false) wire:poll.visible.30s @endif>
    @if ($canonicalPortalUrl ?? null)
        {{-- Scherm-QR verloopt na ~1 min: herladen of terugkeren opent de vaste link (geen nieuwe scan). --}}
        @push('head')
            <script>history.replaceState(history.state, '', @js($canonicalPortalUrl));</script>
        @endpush
    @endif
    @if ($offerHomescreenShortcut ?? false)
        @push('head')
            <link rel="manifest" href="{{ $homescreenManifestUrl }}">
            <meta name="mobile-web-app-capable" content="yes">
            <meta name="apple-mobile-web-app-capable" content="yes">
            <meta name="apple-mobile-web-app-title" content="WinProx">
            <link rel="apple-touch-icon" href="{{ asset('images/pwa/winprox-192.png') }}">
            <meta name="theme-color" content="#059669">
            <script>
                (function () {
                    var ua = navigator.userAgent || '';
                    var ios = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
                    var android = /Android/i.test(ua);
                    document.documentElement.classList.add(ios ? 'wp-homescreen-ios' : (android ? 'wp-homescreen-android' : 'wp-homescreen-other'));
                })();
            </script>
        @endpush
    @endif
    <script>
        window.__wpFieldSync = Object.assign(window.__wpFieldSync || {}, {
            identity: @json(($canAct ?? false) && isset($verifiedWorker) && $verifiedWorker ? 'w:'.$verifiedWorker->id : ''),
        });
    </script>
    <div class="wp-portal-head">
        <div class="wp-portal-head-top">
            <span class="wp-brand">
                @php
                    $tenant = \App\Support\Tenancy::id() ? \App\Models\Tenant::find(\App\Support\Tenancy::id()) : null;
                    $logoUrl = $tenant ? $tenant->logoPublicUrl() : null;
                @endphp
                @if($logoUrl)
                    <img src="{{ $logoUrl }}" alt="{{ $tenant->name ?? 'Logo' }}">
                @else
                    <img src="{{ asset('images/Winprox_logo_100.png') }}" alt="WinProx">
                @endif
            </span>
            <div class="wp-portal-head-tools">
                <div class="wp-cluster wp-cluster--tight">
                    <x-wp-page-help page="portal.time" />
                    @include('partials.wp-portal-theme')
                    @include('partials.wp-portal-lang')
                </div>
            </div>
        </div>
        @unless ($canAct ?? false)
            <x-wp-page-head-title variant="portal" icon="time" :title="__('time.portal.title')">
                @if ($showClockPointName ?? false)
                    <p class="wp-muted">{{ $clockPointName }}</p>
                @endif
            </x-wp-page-head-title>
            @if ($offerHomescreenShortcut ?? false)
                <div class="wp-card wp-card-pad wp-portal-homescreen-card wp-card--prio-pulse">
                    @include('partials.wp-homescreen-shortcut')
                </div>
            @endif
        @else
            @if ($offerHomescreenShortcut ?? false)
                <div class="wp-card wp-card-pad wp-portal-homescreen-card wp-card--prio-pulse">
                    @include('partials.wp-homescreen-shortcut')
                </div>
            @endif
            @if (($pushPublicKey ?? '') !== '')
                <div class="wp-card wp-card-pad wp-portal-push-card wp-card--prio-pulse">
                    <div
                        class="wp-stack wp-portal-push-card__actions"
                        data-wp-push
                        data-public-key="{{ $pushPublicKey }}"
                        data-endpoint-hash="{{ $pushEndpointHash ?? '' }}"
                        data-url="{{ route('public.time-portal.push-subscription', absolute: false) }}"
                        data-locale="{{ str_replace('_', '-', app()->getLocale()) }}"
                    >
                        <div class="wp-stack wp-portal-push-card__copy">
                            <h2 class="wp-h2">{{ __('time.portal.homescreen.help_push_title') }}</h2>
                            <p>{{ __('time.portal.homescreen.help_push_intro') }}</p>
                            <p class="wp-muted">{{ __('time.portal.homescreen.help_push') }}</p>
                            <p class="wp-muted">{{ __('time.portal.homescreen.help_push_examples') }}</p>
                            <p class="wp-muted wp-homescreen-help__ios">{{ __('time.portal.homescreen.help_push_ios') }}</p>
                        </div>
                        <button type="button" class="btn btn--primary btn--block" data-wp-push-enable>
                            {{ __('time.portal.push.enable') }}
                        </button>
                        <button type="button" class="btn btn--ghost btn--block" data-wp-push-decline>
                            {{ __('time.portal.push.decline') }}
                        </button>
                        <button type="button" class="btn btn--surface btn--block" data-wp-push-blocked>
                            {{ __('time.portal.push.blocked') }}
                        </button>
                        <p class="wp-error" data-wp-push-error role="alert" hidden wire:ignore>
                            {{ __('time.portal.push.subscribe_failed') }}
                        </p>
                    </div>
                </div>
            @endif
        @endunless
    </div>

    @if (($canAct ?? false) && ($pushPublicKey ?? '') !== '')
        {{-- Buiten de knipperende push-kaart: geen opacity-animatie en eigen stapelvolgorde. --}}
        <div
            class="wp-modal wp-push-help"
            data-wp-push-help
            hidden
            wire:ignore
            role="dialog"
            aria-modal="true"
            aria-hidden="true"
            aria-labelledby="wp-push-help-title"
        >
            <div class="wp-card wp-card-pad wp-stack wp-modal-card">
                <h2 id="wp-push-help-title" class="wp-h2">{{ __('time.portal.push.blocked_title') }}</h2>
                <p>{{ __('time.portal.push.blocked_intro') }}</p>
                <p class="wp-muted">{{ __('time.portal.push.blocked_android') }}</p>
                <p class="wp-muted">{{ __('time.portal.push.blocked_android_chrome') }}</p>
                <p class="wp-muted">{{ __('time.portal.push.blocked_ios') }}</p>
                <p class="wp-error" data-wp-push-still role="alert" hidden>{{ __('time.portal.push.blocked_still') }}</p>
                <div class="wp-cluster">
                    <button type="button" class="btn btn--primary" data-wp-push-retry>
                        {{ __('time.portal.push.blocked_retry') }}
                    </button>
                    <button type="button" class="btn btn--ghost" data-wp-push-help-close>
                        {{ __('common.button.close') }}
                    </button>
                </div>
            </div>
        </div>
    @endif

    @if ($inactiveReasonKey !== null)
        <div class="wp-card wp-card-pad wp-stack">
            <h2 class="wp-section-title">{{ __('portal.inactive.title') }}</h2>
            <p class="wp-muted">{{ __($inactiveReasonKey) }}</p>
        </div>
    @else
        @php
            $taskHintKey = null;
            if (($tasks ?? collect())->isNotEmpty()) {
                if (! ($gpsVisits ?? false)) {
                    $taskHintKey = 'portal.team.read_only_hint';
                } elseif ($openShift !== null && ($openVisitLocationId ?? null) === null) {
                    $taskHintKey = 'portal.team.complete_needs_visit';
                }
            }
            $taskHint = $taskHintKey !== null ? __($taskHintKey) : null;
            $hideVisitStartedFlash = ($onSiteGuidance ?? null) !== null
                && ($flashMessageKey ?? '') === 'time.portal.visit_started';
            $hideDuplicateTaskHint = $taskHintKey !== null
                && ($flashMessageKey ?? '') === $taskHintKey;
        @endphp
        @if ($flashMessage !== '' && ! $hideDuplicateTaskHint && ! $hideVisitStartedFlash)
            <div class="wp-flash"
                @if (! str_contains((string) ($flashMessageKey ?? ''), '.errors.'))
                    x-data="{ hide: false }" x-init="setTimeout(() => hide = true, 3000)" x-show="! hide"
                @endif
            >{{ $flashMessage }}</div>
        @endif

        @if ($registerOnly || $showRegisterForm)
            <div class="wp-card wp-card-pad wp-stack" data-manual-capture="portal-team-register">
                <h2 class="wp-section-title">{{ __('portal.team.register.title') }}</h2>
                <p class="wp-muted">{{ $registerOnly ? __('portal.team.register.empty_team_hint') : __('portal.team.register.hint') }}</p>

                <form wire:submit="completeOnboarding" class="wp-stack">
                    <div class="wp-field">
                        <label class="wp-label" for="reg_first">{{ __('portal.worker.first_name') }}</label>
                        <input id="reg_first" type="text" class="wp-input" wire:model="first_name" autocomplete="given-name">
                        @error('first_name') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="wp-field">
                        <label class="wp-label" for="reg_last">{{ __('portal.worker.last_name') }}</label>
                        <input id="reg_last" type="text" class="wp-input" wire:model="last_name" autocomplete="family-name">
                        @error('last_name') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="wp-field">
                        <label class="wp-label">{{ __('portal.team.register.choose_icon') }}</label>
                        <div class="wp-icon-grid">
                            @foreach (\App\Support\Portal\WorkerIcon::SLUGS as $slug)
                                <button type="button"
                                        wire:key="reg-icon-{{ $slug }}"
                                        wire:click="$set('selected_icon_slug', '{{ $slug }}')"
                                        @class(['wp-icon-tile', 'is-selected' => $selected_icon_slug === $slug])
                                        title="{{ \App\Support\Portal\WorkerIcon::label($slug) }}"
                                        aria-label="{{ \App\Support\Portal\WorkerIcon::label($slug) }}">
                                    <x-wp-worker-icon :slug="$slug" />
                                </button>
                            @endforeach
                        </div>
                        @error('selected_icon_slug') <p class="wp-error">{{ $message }}</p> @enderror
                        @error('identify') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="wp-stack-tight">
                        <button type="submit" class="btn btn--primary btn--block">{{ __('portal.team.register.submit') }}</button>
                        @unless ($registerOnly)
                            <button type="button" class="btn btn--ghost btn--block btn--sm" wire:click="cancelRegistration">{{ __('common.button.cancel') }}</button>
                        @endunless
                    </div>
                </form>
            </div>
        @elseif ($showIdentify)
            <div class="wp-card wp-card-pad wp-stack" data-wp-signin="identify" data-manual-capture="portal-team-identify">
                <h2 class="wp-section-title">{{ __('portal.worker.sign_in_at', ['tenant' => $tenantName]) }}</h2>
                <p class="wp-muted" aria-hidden="true">&nbsp;</p>
                <form wire:submit="identifyWorker" class="wp-stack">
                    <div class="wp-field">
                        <label class="wp-label" for="first_name">{{ __('portal.worker.first_name') }}</label>
                        <input id="first_name" type="text" class="wp-input" wire:model="first_name" autocomplete="given-name">
                    </div>
                    <div class="wp-field">
                        <label class="wp-label" for="last_name">{{ __('portal.worker.last_name') }}</label>
                        <input id="last_name" type="text" class="wp-input" wire:model="last_name" autocomplete="family-name">
                    </div>
                    @error('first_name') <p class="wp-error">{{ $message }}</p> @enderror
                    @error('last_name') <p class="wp-error">{{ $message }}</p> @enderror
                    @error('identify') <p class="wp-error">{{ $message }}</p> @enderror
                    <button type="submit" class="btn btn--primary btn--block">{{ __('portal.worker.continue') }}</button>
                </form>
                @if ($allowOpenRegistration)
                    <button type="button" class="btn btn--ghost btn--block btn--sm" wire:click="showRegister">{{ __('portal.team.register.cta') }}</button>
                @endif
            </div>
        @elseif ($showPinSetup)
            @if ($phoneReleaseNotice)
                <div class="wp-card wp-card-pad" data-wp-signin="phone-released">
                    <p class="wp-text-body">{{ __('portal.worker.phone_released', $phoneReleaseNotice) }}</p>
                </div>
            @endif
            <div class="wp-card wp-card-pad wp-stack" data-wp-signin="pin-setup">
                <h2 class="wp-section-title">{{ __('portal.worker.pin_setup_title') }}</h2>
                <p class="wp-muted">
                    {{ __('portal.worker.pin_setup_hint') }}
                    @if ($deviceWorker) <strong>{{ $deviceWorker->displayName() }}</strong>@endif
                </p>
                <form wire:submit="completePinSetup" class="wp-stack">
                    <div class="wp-field">
                        <label class="wp-label" for="pin_code_setup">{{ __('portal.worker.pin') }}</label>
                        <input id="pin_code_setup" type="password" inputmode="numeric" autocomplete="one-time-code" maxlength="4" class="wp-input" wire:model="pin_code">
                        @error('pin_code') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="wp-field">
                        <label class="wp-label" for="pin_code_confirm">{{ __('portal.worker.pin_confirm') }}</label>
                        <input id="pin_code_confirm" type="password" inputmode="numeric" autocomplete="one-time-code" maxlength="4" class="wp-input" wire:model="pin_code_confirm">
                        @error('pin_code_confirm') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="btn btn--primary btn--block">{{ __('portal.worker.pin_save') }}</button>
                </form>
            </div>
        @elseif ($showPinVerify)
            <div class="wp-card wp-card-pad wp-stack @if ($deviceWorkerHasPasskey ?? false) wp-card--passkey @endif" data-wp-signin="pin"
                @if ($deviceWorkerHasPasskey ?? false)
                    x-data="wpPortalPasskey({
                        urls: {
                            assertOptions: @js(route('public.time-portal.passkey.assert-options', $passkeyTenantId)),
                            assert: @js(route('public.time-portal.passkey.assert', $passkeyTenantId)),
                        },
                        i18n: {
                            error_cancelled: @js(__('portal.passkey.error_cancelled')),
                            error_failed: @js(__('portal.passkey.error_failed')),
                            error_device: @js(__('portal.passkey.error_device')),
                        },
                    })"
                @endif
            >
                @if ($deviceWorkerHasPasskey ?? false)
                    <div class="wp-passkey-badge" :class="{ 'is-busy': busy }" x-show="supported" x-cloak aria-hidden="true">
                        <x-wp-icon name="fingerprint" />
                    </div>
                @endif
                <h2 class="wp-section-title">{{ __('portal.worker.title') }}</h2>
                <p class="wp-muted">
                    {{ ($deviceWorkerHasPasskey ?? false) ? __('portal.passkey.verify_subtitle') : __('portal.worker.pin_verify_hint') }}
                    @if ($deviceWorker) <strong>{{ $deviceWorker->displayName() }}</strong>@endif
                </p>
                @if ($deviceWorkerHasPasskey ?? false)
                    @include('partials.wp-portal-passkey-verify')
                    <p class="wp-or-divider" x-show="supported" x-cloak><span>{{ __('portal.passkey.or') }}</span></p>
                @endif
                <form wire:submit="signInWithPin" class="wp-stack">
                    <div class="wp-field">
                        <label class="wp-label" for="pin_code_verify">{{ __('portal.worker.pin') }}</label>
                        <input id="pin_code_verify" type="password" inputmode="numeric" autocomplete="one-time-code" maxlength="4" class="wp-input" wire:model="pin_code">
                        @error('pin_code') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                    <p class="wp-hint">{{ __('portal.worker.attempts_left', ['count' => $remainingAttempts]) }}</p>
                    <button type="submit" class="btn {{ ($deviceWorkerHasPasskey ?? false) ? 'btn--ghost' : 'btn--primary' }} btn--block">{{ __('portal.worker.confirm_pin') }}</button>
                </form>
                @if ($ownDeviceReleaseOffered ?? false)
                    <p class="wp-muted">{{ __('portal.teamleader.device_self_hint') }}</p>
                    <button type="button" class="btn btn--warning btn--block" wire:click="releaseOwnClockDevice">
                        {{ __('portal.teamleader.device_self_submit') }}
                    </button>
                @endif
            </div>
        @elseif ($showVerify)
            <div class="wp-card wp-card-pad wp-stack @if ($deviceWorkerHasPasskey ?? false) wp-card--passkey @endif" data-wp-signin="icon"
                @if ($deviceWorkerHasPasskey ?? false)
                    x-data="wpPortalPasskey({
                        urls: {
                            assertOptions: @js(route('public.time-portal.passkey.assert-options', $passkeyTenantId)),
                            assert: @js(route('public.time-portal.passkey.assert', $passkeyTenantId)),
                        },
                        i18n: {
                            error_cancelled: @js(__('portal.passkey.error_cancelled')),
                            error_failed: @js(__('portal.passkey.error_failed')),
                            error_device: @js(__('portal.passkey.error_device')),
                        },
                    })"
                @endif
            >
                @if ($deviceWorkerHasPasskey ?? false)
                    <div class="wp-passkey-badge" :class="{ 'is-busy': busy }" x-show="supported" x-cloak aria-hidden="true">
                        <x-wp-icon name="fingerprint" />
                    </div>
                @endif
                <h2 class="wp-section-title">{{ __('portal.worker.title') }}</h2>
                <p class="wp-muted">
                    {{ ($deviceWorkerHasPasskey ?? false) ? __('portal.passkey.verify_subtitle') : __('portal.worker.verify_hint') }}
                    @if ($deviceWorker) <strong>{{ $deviceWorker->displayName() }}</strong>@endif
                </p>
                @if ($deviceWorkerHasPasskey ?? false)
                    @include('partials.wp-portal-passkey-verify')
                    <p class="wp-or-divider" x-show="supported" x-cloak><span>{{ __('portal.passkey.or') }}</span></p>
                @endif
                <div class="wp-icon-grid">
                    @foreach (\App\Support\Portal\WorkerIcon::SLUGS as $slug)
                        <button type="button"
                                wire:key="verify-icon-{{ $slug }}"
                                wire:click="$set('sign_in_icon_slug', '{{ $slug }}')"
                                @class(['wp-icon-tile', 'is-selected' => $sign_in_icon_slug === $slug])
                                title="{{ \App\Support\Portal\WorkerIcon::label($slug) }}"
                                aria-label="{{ \App\Support\Portal\WorkerIcon::label($slug) }}">
                            <x-wp-worker-icon :slug="$slug" />
                        </button>
                    @endforeach
                </div>
                @error('sign_in_icon_slug') <p class="wp-error">{{ $message }}</p> @enderror
                <p class="wp-hint">{{ __('portal.worker.attempts_left', ['count' => $remainingAttempts]) }}</p>
                <button type="button" class="btn {{ ($deviceWorkerHasPasskey ?? false) ? 'btn--ghost' : 'btn--primary' }} btn--block" wire:click="signInWithIcon" @disabled($sign_in_icon_slug === '')>
                    {{ __('portal.worker.confirm_icon') }}
                </button>
                @if ($ownDeviceReleaseOffered ?? false)
                    <p class="wp-muted">{{ __('portal.teamleader.device_self_hint') }}</p>
                    <button type="button" class="btn btn--warning btn--block" wire:click="releaseOwnClockDevice">
                        {{ __('portal.teamleader.device_self_submit') }}
                    </button>
                @endif
            </div>
        @elseif ($iconBlocked)
            <div class="wp-card wp-card-pad wp-stack">
                <p class="wp-error">{{ __('portal.worker.errors.blocked') }}</p>
            </div>
        @elseif ($showNoWorkers)
            <div class="wp-card wp-card-pad">
                <p class="wp-muted">{{ __('portal.worker.no_workers') }}</p>
            </div>
        @endif

        @if ($canAct)
            <div class="wp-stack" data-manual-capture="portal-team-signed-in">
                @if ($hoursListOpen && $hoursBreakdownOpen && $overview !== null)
                    <x-wp-portal-back wire:click="closeHoursBreakdown" />
                    <x-wp-page-head-title variant="portal" icon="time" :title="__('time.portal.overview.breakdown_title')">
                        <p class="wp-muted">{{ __('time.portal.overview.breakdown_subtitle') }}</p>
                    </x-wp-page-head-title>
                    @include('partials.wp-portal-hours-breakdown', ['overview' => $overview])
                @elseif ($hoursListOpen && $hours !== null)
                    <x-wp-portal-back wire:click="closeHours" />
                    @if ($overview !== null)
                        <x-wp-page-head-title variant="portal" icon="time" :title="__('time.portal.overview.title')">
                            <p class="wp-muted">{{ __('time.portal.overview.subtitle') }}</p>
                        </x-wp-page-head-title>
                        @include('partials.wp-portal-worker-overview', ['overview' => $overview])
                        <h2 class="wp-section-title">{{ __('time.portal.overview.clocked_title') }}</h2>
                    @else
                        <x-wp-page-head-title variant="portal" icon="time" :title="__('time.portal.hours.title')">
                            <p class="wp-muted">{{ __('time.portal.hours.subtitle') }}</p>
                        </x-wp-page-head-title>
                    @endif
                    @include('partials.wp-portal-worker-hours', [
                        'hours' => $hours,
                        'hoursMonthLabel' => $hoursMonthLabel,
                        'hoursIsCurrentMonth' => $hoursIsCurrentMonth,
                    ])
                @elseif ($scheduleListOpen && $schedule !== null)
                    <div class="wp-portal-schedule-nav">
                        <x-wp-portal-back wire:click="closeSchedule" />
                        @if ($teamScheduleEnabled ?? false)
                            <button type="button" class="btn btn--surface btn--sm wp-back" wire:click="openTeamSchedule">
                                {{ __('time.portal.team_schedule.title') }} &rarr;
                            </button>
                        @endif
                    </div>
                    <x-wp-page-head-title variant="portal" icon="time" :title="__('time.portal.schedule.title')">
                        <p class="wp-muted">{{ __('time.portal.schedule.subtitle') }}</p>
                    </x-wp-page-head-title>
                    @include('partials.wp-portal-worker-schedule', [
                        'schedule' => $schedule,
                        'scheduleMonthLabel' => $scheduleMonthLabel,
                        'scheduleChangedDates' => $scheduleChangedDates,
                        'scheduleChangedDaysLabel' => $scheduleChangedDaysLabel,
                        'schedulePublishedLabel' => $schedulePublishedLabel,
                    ])
                @elseif ($teamScheduleOpen && $teamSchedule !== null)
                    <div class="wp-portal-schedule-nav">
                        <x-wp-portal-back wire:click="closeTeamSchedule" />
                        <button type="button" class="btn btn--surface btn--sm wp-back" wire:click="openSchedule">
                            {{ __('time.portal.schedule.title') }} &rarr;
                        </button>
                    </div>
                    <x-wp-page-head-title variant="portal" icon="time" :title="__('time.portal.team_schedule.title')">
                        <p class="wp-muted">{{ __('time.portal.team_schedule.subtitle') }}</p>
                    </x-wp-page-head-title>
                    @if (($teamPdf ?? []) !== [])
                        <div class="wp-card wp-card-pad wp-stack-tight">
                            @if (count($teamPdfLocations ?? []) > 1)
                                <select class="wp-select" wire:model.live="teamPdfLocationId" aria-label="{{ __('time.portal.team_schedule.location') }}">
                                    @foreach ($teamPdfLocations as $location)
                                        <option value="{{ $location['id'] }}">{{ $location['name'] }}</option>
                                    @endforeach
                                </select>
                            @endif
                            <div class="wp-cluster wp-cluster--tight">
                                @foreach ($teamPdf as $pdf)
                                    <a class="btn btn--surface btn--sm" href="{{ $pdf['url'] }}" target="_blank" rel="noopener">{{ __('time.portal.team_schedule.pdf_button') }} · {{ $pdf['label'] }}</a>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    @include('partials.wp-portal-team-schedule', [
                        'teamSchedule' => $teamSchedule,
                        'teamScheduleWeekLabel' => $teamScheduleWeekLabel,
                    ])
                @elseif ($absenceListOpen)
                    <x-wp-portal-back wire:click="closeAbsence" />
                    <x-wp-page-head-title variant="portal" icon="time" :title="__('time.portal.absence.title')">
                        <p class="wp-muted">{{ __('time.portal.absence.subtitle') }}</p>
                    </x-wp-page-head-title>
                    @include('partials.wp-portal-absence-requests', [
                        'absenceRequests' => $absenceRequests,
                        'leaveBalances' => $leaveBalances,
                        'recupHours' => $recupHours,
                        'requestableAbsenceTypes' => $requestableAbsenceTypes,
                        'absenceShiftTypeId' => $absenceShiftTypeId,
                    ])
                @elseif ($rosterListOpen && $roster !== null)
                    <x-wp-portal-back wire:click="closeRoster" />
                    <x-wp-page-head-title variant="portal" icon="fire" :title="__('time.roster.title')">
                        <p class="wp-muted">{{ __('time.roster.subtitle') }}</p>
                    </x-wp-page-head-title>
                    @include('partials.wp-time-roster-list', ['roster' => $roster])
                @elseif ($customerFormOpen ?? false)
                    <x-wp-portal-back wire:click="closeCustomerForm" />
                    <x-wp-page-head-title variant="portal" icon="team" :title="__('time.portal.customer.title')">
                        <p class="wp-muted">{{ __('time.portal.customer.subtitle') }}</p>
                    </x-wp-page-head-title>
                    <div
                        class="wp-card wp-card-pad wp-stack"
                        x-data="{
                            submitVisit() {
                                if (!navigator.geolocation) {
                                    $wire.submitCustomerLocation(null, null);
                                    return;
                                }
                                navigator.geolocation.getCurrentPosition(
                                    (pos) => $wire.submitCustomerLocation(String(pos.coords.latitude), String(pos.coords.longitude)),
                                    () => $wire.submitCustomerLocation(null, null),
                                    { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
                                );
                            }
                        }"
                    >
                        <div class="wp-field">
                            <label class="wp-label" for="portalCustomerId">{{ __('time.portal.customer.pick_existing') }}</label>
                            <select id="portalCustomerId" class="wp-select" wire:model.live="customerId">
                                <option value="0">{{ __('time.portal.customer.new') }}</option>
                                @foreach ($customerOptions as $customerOption)
                                    <option value="{{ $customerOption->id }}">{{ $customerOption->name }}</option>
                                @endforeach
                            </select>
                            @error('customerId') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>

                        @if ((int) $customerId <= 0)
                            <div class="wp-field">
                                <label class="wp-label" for="portalCustomerName">{{ __('customers.form.name') }}</label>
                                <input id="portalCustomerName" type="text" class="wp-input" wire:model.live.debounce.300ms="customerName" autocomplete="off">
                                @if ($customerNameMatches !== [])
                                    <p class="wp-hint">
                                        {{ __('customers.form.name_matches') }}
                                        {{ implode(', ', array_column($customerNameMatches, 'name')) }}
                                    </p>
                                @endif
                                @error('customer_name') <p class="wp-error">{{ $message }}</p> @enderror
                            </div>
                            <div class="wp-field">
                                <label class="wp-label" for="portalCustomerContact">{{ __('customers.form.contact_name') }}</label>
                                <input id="portalCustomerContact" type="text" class="wp-input" wire:model="customerContactName" autocomplete="off">
                            </div>
                            <div class="wp-field">
                                <label class="wp-label" for="portalCustomerEmail">{{ __('customers.form.email') }}</label>
                                <input id="portalCustomerEmail" type="email" class="wp-input" wire:model="customerEmail" autocomplete="off">
                                @error('email') <p class="wp-error">{{ $message }}</p> @enderror
                            </div>
                            <div class="wp-field">
                                <label class="wp-label" for="portalCustomerPhone">{{ __('customers.form.phone') }}</label>
                                <input id="portalCustomerPhone" type="text" class="wp-input" wire:model="customerPhone" autocomplete="off">
                            </div>
                        @endif

                        <div class="wp-field">
                            <label class="wp-label" for="portalLocationName">{{ __('time.portal.customer.location_name') }}</label>
                            <input id="portalLocationName" type="text" class="wp-input" wire:model="customerLocationName" autocomplete="off">
                            <p class="wp-hint">{{ __('time.portal.customer.location_name_hint') }}</p>
                        </div>
                        <div class="wp-form-grid-2">
                            <div class="wp-field">
                                <label class="wp-label" for="portalStreet">{{ __('customers.location_form.street') }}</label>
                                <input id="portalStreet" type="text" class="wp-input" wire:model="customerStreet" autocomplete="off">
                            </div>
                            <div class="wp-field">
                                <label class="wp-label" for="portalHouseNumber">{{ __('customers.location_form.house_number') }}</label>
                                <input id="portalHouseNumber" type="text" class="wp-input" wire:model="customerHouseNumber" autocomplete="off">
                            </div>
                        </div>
                        <div class="wp-form-grid-2">
                            <div class="wp-field">
                                <label class="wp-label" for="portalPostalCode">{{ __('customers.location_form.postal_code') }}</label>
                                <input id="portalPostalCode" type="text" class="wp-input" wire:model="customerPostalCode" autocomplete="off">
                            </div>
                            <div class="wp-field">
                                <label class="wp-label" for="portalCity">{{ __('customers.location_form.city') }}</label>
                                <input id="portalCity" type="text" class="wp-input" wire:model="customerCity" autocomplete="off">
                            </div>
                        </div>
                        <div class="wp-field">
                            <label class="wp-label" for="portalDdt">{{ __('locations.fields.ddt') }}</label>
                            <input id="portalDdt" type="text" class="wp-input" wire:model="customerDdt" autocomplete="off" maxlength="13">
                            <p class="wp-hint">{{ __('locations.fields.ddt_hint') }}</p>
                            @error('contractual_relationship_reference') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>

                        <p class="wp-hint">{{ __('time.portal.customer.gps_hint') }}</p>
                        <button type="button" class="btn btn--primary btn--block" @click="submitVisit()">
                            {{ __('time.portal.customer.submit') }}
                        </button>
                    </div>
                @elseif ($albumOpen && ($photoAlbum ?? null) !== null)
                    <div data-manual-capture="portal-clock-point-album" class="wp-stack">
                        <x-wp-portal-back wire:click="closeAlbum" />
                        <x-wp-page-head-title variant="portal" icon="album" :title="__('portal.album.title')">
                            <p class="wp-muted">{{ __('portal.album.subtitle_clock_point') }}</p>
                        </x-wp-page-head-title>
                        <p class="wp-portal-unit-name">
                            @if ($clockPointAlbumUnit?->location)<span>{{ $clockPointAlbumUnit->location->localizedName() }}</span> &middot; @endif<span>{{ $clockPointAlbumUnit?->localizedName() }}</span>
                        </p>
                        @include('partials.wp-portal-unit-album', ['photoAlbum' => $photoAlbum])
                    </div>
                @elseif ($checkingUnit)
                    @if ($skipRoundTaskId)
                        <x-wp-modal closeMethod="closeSkipRoundStop" aria-labelledby="skip-round-title">
                            <div class="wp-card wp-card-pad wp-stack wp-modal-card">
                                <div class="wp-modal-head">
                                    <h2 id="skip-round-title" class="wp-section-title">{{ __('portal.round.skip_title') }}</h2>
                                    <x-wp-modal-close wire:click="closeSkipRoundStop" />
                                </div>
                                <p class="wp-muted">{{ __('portal.round.skip_help') }}</p>
                                <div class="wp-field">
                                    <label class="wp-label" for="skipReason">{{ __('portal.round.skip_reason') }}</label>
                                    <textarea id="skipReason" class="wp-textarea" rows="3" wire:model="skipReason" maxlength="500"></textarea>
                                    @error('skipReason') <p class="wp-error">{{ $message }}</p> @enderror
                                </div>
                                <div class="wp-cluster">
                                    <button type="button" class="btn btn--primary" wire:click="submitSkipRoundStop">{{ __('portal.round.skip_confirm') }}</button>
                                    <button type="button" class="btn btn--ghost" wire:click="closeSkipRoundStop">{{ __('common.button.cancel') }}</button>
                                </div>
                            </div>
                        </x-wp-modal>
                    @endif
                    <x-wp-portal-back wire:click="closeClockPointUnitCheck" />
                    <x-wp-page-head-title variant="portal" icon="tasks" :title="__('portal.unit_check.title')" />
                    <p class="wp-muted">{{ $checkingUnit->localizedName() }}</p>
                    @if ($clockPointRoundProgress)
                        @include('partials.wp-portal-round-progress', [
                            'progress' => $clockPointRoundProgress,
                            'currentUnitId' => (int) $checkingUnit->id,
                        ])
                    @endif
                    @if ($clockPointRoundTask && ! $clockPointIsNextStop && ($clockPointRoundProgress['open'] ?? 0) > 0)
                        <p class="wp-muted">{{ __('portal.round.wait_for_next', ['name' => $clockPointRoundProgress['next_unit_name'] ?? '—']) }}</p>
                    @elseif ($checkingUnit->allowsUnitChecks())
                        <div class="wp-card wp-card-pad wp-stack">
                            <p class="wp-muted">{{ __('portal.unit_check.lead') }}</p>
                            @if (($clockPointUnitCheckListItems ?? collect())->isNotEmpty())
                                <div class="wp-stack-tight">
                                    <p class="wp-section-title">{{ __('portal.unit_check.checklist_title') }}</p>
                                    @foreach ($clockPointUnitCheckListItems as $item)
                                        <label class="wp-check" wire:key="cp-check-item-{{ $item->id }}">
                                            <input type="checkbox" value="{{ $item->label }}" wire:model="checkChecklistItems">
                                            <span>{{ $clockPointUnitCheckList?->localizedItemLabel($item->label) ?? $item->label }}</span>
                                        </label>
                                    @endforeach
                                    @error('checkChecklistItems') <p class="wp-error">{{ $message }}</p> @enderror
                                </div>
                            @endif
                            @include('partials.wp-portal-unit-check-evidence', [
                                'descriptionId' => 'cp-check-description',
                                'preferCamera' => true,
                                'storeLocal' => false,
                            ])
                            <div class="wp-cluster wp-cluster--wrap">
                                <button type="button" class="btn btn--primary" wire:click="submitClockPointUnitCheck('ok')">
                                    {{ __('portal.unit_check.ok') }}
                                </button>
                                <button type="button" class="btn btn--ghost" wire:click="submitClockPointUnitCheck('not_ok')">
                                    {{ __('portal.unit_check.not_ok') }}
                                </button>
                            </div>
                            @error('checkResult') <p class="wp-error">{{ $message }}</p> @enderror
                            @error('checkLatitude') <p class="wp-error">{{ $message }}</p> @enderror
                            @error('checkLongitude') <p class="wp-error">{{ $message }}</p> @enderror
                            @error('checkCheckedAt') <p class="wp-error">{{ $message }}</p> @enderror
                            @if ($clockPointIsNextStop && $clockPointRoundTask)
                                <p class="wp-muted wp-text-sm">{{ __('portal.round.do_check_here') }}</p>
                                <button type="button" class="btn btn--ghost btn--block btn--sm" wire:click="openSkipRoundStop({{ $clockPointRoundTask->id }})">
                                    {{ __('portal.round.skip_stop') }}
                                </button>
                            @endif
                        </div>
                    @else
                        <p class="wp-muted">{{ __('portal.worker.errors.no_permission') }}</p>
                    @endif
                @elseif ($teamDocumentsOpen)
                    <x-wp-portal-back wire:click="closeTeamDocuments" />
                    <x-wp-page-head-title variant="portal" icon="document" :title="__('portal.tiles.documents')" />
                    <div class="wp-list">
                        @forelse ($workerDocuments as $document)
                            @php
                                $documentUnopened = in_array($document->id, $unopenedDocumentIds ?? [], true);
                            @endphp
                            <div @class(['wp-card wp-card-pad wp-stack-tight', 'wp-portal-library-item--opened' => ! $documentUnopened]) wire:key="worker-doc-{{ $document->id }}">
                                @if ($documentUnopened)
                                    <span class="wp-pill wp-pill--new wp-portal-library-item__pill">{{ $document->is_revised ? __('portal.library.revised') : __('portal.library.new') }}</span>
                                @endif
                                <p class="wp-doc-title">{{ $document->title }}</p>
                                @if ($document->description)<p class="wp-muted">{{ $document->description }}</p>@endif
                                @if ($document->published_at)
                                    <p class="wp-muted">{{ __('portal.documents.published', ['date' => $document->published_at->isoFormat('D MMM YYYY')]) }}</p>
                                @endif
                                <a class="btn btn--ghost btn--sm" href="{{ route('team-documents.file', $document) }}" target="_blank" rel="noopener">
                                    {{ __('portal.documents.download') }}
                                </a>
                            </div>
                        @empty
                            <div class="wp-card wp-card-pad"><p class="wp-muted">{{ __('portal.documents.empty') }}</p></div>
                        @endforelse
                    </div>
                @elseif ($teamAnnouncementsOpen)
                    <x-wp-portal-back wire:click="closeTeamAnnouncements" />
                    <x-wp-page-head-title variant="portal" icon="document" :title="__('portal.tiles.announcements')" />
                    <div class="wp-list">
                        @forelse ($workerAnnouncements as $announcement)
                            @php
                                $announcementUnopened = in_array($announcement->id, $unopenedAnnouncementIds ?? [], true);
                            @endphp
                            <div @class(['wp-card wp-card-pad wp-stack-tight', 'wp-portal-library-item--opened' => ! $announcementUnopened]) wire:key="worker-announcement-{{ $announcement->id }}">
                                @if ($announcementUnopened)
                                    <span class="wp-pill wp-pill--new wp-portal-library-item__pill">{{ $announcement->is_revised ? __('portal.library.revised') : __('portal.library.new') }}</span>
                                @endif
                                <p class="wp-text-body">{{ $announcement->description }}</p>
                                <p class="wp-muted">{{ $announcement->published_at?->isoFormat('D MMM YYYY') }}</p>
                            </div>
                        @empty
                            <div class="wp-card wp-card-pad"><p class="wp-muted">{{ __('portal.announcements.empty') }}</p></div>
                        @endforelse
                    </div>
                @elseif ($messagesOpen && ($messagesAvailable ?? false))
                    <x-wp-portal-back wire:click="closeMessages" />
                    @if ($messagesConversation ?? null)
                        <x-wp-page-head-title variant="portal" icon="chat-bubble" :title="$messagesConversation['name']" />
                        @include('partials.wp-messages-conversation', [
                            'conversation' => $messagesConversation,
                            'actor' => $messagesActor,
                            'sendMethod' => 'sendPortalMessage',
                            'model' => 'messageDescription',
                            'pollMethod' => 'refreshMessageConversation',
                            'backMethod' => 'closeMessages',
                        ])
                    @elseif ($messagesContacts ?? null)
                        <x-wp-page-head-title variant="portal" icon="chat-bubble" :title="__('portal.messages.contacts_title')" />
                        @include('partials.wp-messages-contacts', [
                            'contacts' => $messagesContacts,
                            'openMethod' => 'openMessageConversation',
                        ])
                    @else
                        <x-wp-page-head-title variant="portal" icon="chat-bubble" :title="__('portal.messages.title')" />
                        @include('partials.wp-messages-conversations', [
                            'conversations' => $messagesConversations ?? collect(),
                            'openMethod' => 'openMessageConversation',
                            'newMethod' => 'openMessageContacts',
                        ])
                    @endif
                @elseif ($teamleaderOpen)
                    <x-wp-portal-back wire:click="closeTeamleader" />
                    <x-wp-page-head-title variant="portal" icon="star" :title="__('portal.teamleader.page_title')">
                        <p class="wp-muted">{{ __('portal.teamleader.page_subtitle') }}</p>
                    </x-wp-page-head-title>
                    @include('partials.wp-portal-teamleader-release')
                @else
                    @if ($showPasskeyEnroll ?? false)
                        @include('partials.wp-portal-passkey-enroll')
                    @endif

                    @unless ($hasTimeModule)
                        @include('partials.wp-portal-presence')
                        @include('partials.wp-worker-library-tiles', [
                            'showDocuments' => ($workerDocumentUnreadCount ?? 0) > 0,
                            'showAnnouncements' => ($workerAnnouncementUnreadCount ?? 0) > 0,
                            'documentCount' => $workerDocuments->count(),
                            'announcementCount' => $workerAnnouncements->count(),
                            'documentUnreadCount' => $workerDocumentUnreadCount ?? 0,
                            'announcementUnreadCount' => $workerAnnouncementUnreadCount ?? 0,
                        ])
                    @endunless

                    @if ($hasTimeModule)
                    <div
                        class="wp-stack"
                        x-data="{
                            gpsOn: @js($gpsOnClock ?? false),
                            gpsVisits: @js($gpsVisits ?? false),
                            hereLat: null,
                            hereLng: null,
                            openVisitUnitId: @js($openVisitUnitId),
                            openVisitLocationId: @js($openVisitLocationId ?? null),
                            async withGps(method) {
                                const run = () => $wire[method]();
                                const clockInNeedsGps = this.gpsOn && method === 'clockIn';
                                if (!this.gpsOn || !navigator.geolocation) {
                                    if (clockInNeedsGps) {
                                        $wire.reportMissingClockGps();
                                        return;
                                    }
                                    run();
                                    return;
                                }
                                navigator.geolocation.getCurrentPosition(
                                    (pos) => {
                                        $wire.clockGpsLatitude = String(pos.coords.latitude);
                                        $wire.clockGpsLongitude = String(pos.coords.longitude);
                                        run();
                                    },
                                    () => {
                                        if (clockInNeedsGps) {
                                            $wire.reportMissingClockGps();
                                            return;
                                        }
                                        run();
                                    },
                                    { enableHighAccuracy: false, timeout: 8000, maximumAge: 60000 }
                                );
                            },
                            async withFreshGps(method, arg, extra) {
                                const call = (lat, lng) => {
                                    if (arg === undefined) {
                                        $wire[method](lat, lng);
                                    } else if (extra === undefined) {
                                        $wire[method](arg, lat, lng);
                                    } else {
                                        $wire[method](arg, lat, lng, extra);
                                    }
                                };
                                if (!navigator.geolocation) {
                                    call(null, null);
                                    return;
                                }
                                navigator.geolocation.getCurrentPosition(
                                    (pos) => {
                                        this.hereLat = pos.coords.latitude;
                                        this.hereLng = pos.coords.longitude;
                                        call(pos.coords.latitude, pos.coords.longitude);
                                    },
                                    () => call(null, null),
                                    { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
                                );
                            },
                            metersBetween(latA, lngA, latB, lngB) {
                                const earth = 6371000;
                                const dLat = (latB - latA) * Math.PI / 180;
                                const dLng = (lngB - lngA) * Math.PI / 180;
                                const a = Math.sin(dLat / 2) ** 2
                                    + Math.cos(latA * Math.PI / 180) * Math.cos(latB * Math.PI / 180) * Math.sin(dLng / 2) ** 2;
                                return earth * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(Math.max(0, 1 - a)));
                            },
                            inRange(dest) {
                                if (!dest.can_start || dest.pin_latitude === null || dest.pin_longitude === null) {
                                    return false;
                                }
                                if (this.hereLat === null || this.hereLng === null) {
                                    return false;
                                }
                                if (this.openVisitUnitId && Number(this.openVisitUnitId) === Number(dest.unit_id)) {
                                    return false;
                                }
                                if (this.openVisitLocationId && Number(this.openVisitLocationId) === Number(dest.location_id)) {
                                    return false;
                                }
                                return this.metersBetween(this.hereLat, this.hereLng, dest.pin_latitude, dest.pin_longitude) <= dest.radius_meters;
                            },
                            todayGroups: @js($todayDestinations ?? []),
                            inLocationRange(group) {
                                if (!group.location_can_start || group.location_pin_latitude === null || group.location_pin_longitude === null) {
                                    return false;
                                }
                                if (this.hereLat === null || this.hereLng === null) {
                                    return false;
                                }
                                if (this.openVisitLocationId && Number(this.openVisitLocationId) === Number(group.location_id)) {
                                    return false;
                                }
                                return this.metersBetween(this.hereLat, this.hereLng, group.location_pin_latitude, group.location_pin_longitude) <= group.radius_meters;
                            },
                            hasStartWorkInRange() {
                                return this.todayGroups.some((group) => this.inLocationRange(group));
                            },
                            gpsReady: null,
                            markGps(ok) {
                                this.gpsReady = ok;
                            },
                            refreshHere() {
                                try {
                                    if (!this.gpsOn && !this.gpsVisits) {
                                        this.markGps(null);
                                        return;
                                    }
                                    if (!navigator.geolocation) {
                                        this.markGps(false);
                                        return;
                                    }
                                    if (navigator.permissions && typeof navigator.permissions.query === 'function') {
                                        try {
                                            const pending = navigator.permissions.query({ name: 'geolocation' });
                                            if (pending && typeof pending.then === 'function') {
                                                pending.then((status) => {
                                                    if (status.state === 'denied') {
                                                        this.markGps(false);
                                                    }
                                                    status.onchange = () => this.refreshHere();
                                                }).catch(() => {});
                                            }
                                        } catch (e) {}
                                    }
                                    navigator.geolocation.getCurrentPosition(
                                        (pos) => {
                                            this.hereLat = pos.coords.latitude;
                                            this.hereLng = pos.coords.longitude;
                                            this.markGps(true);
                                        },
                                        () => this.markGps(false),
                                        { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
                                    );
                                } catch (e) {
                                    this.markGps(false);
                                }
                            }
                        }"
                        x-init="refreshHere(); window.addEventListener('pageshow', () => refreshHere())"
                    >
                        @include('partials.wp-portal-now')
                        @include('partials.wp-worker-library-tiles', [
                            'showDocuments' => ($workerDocumentUnreadCount ?? 0) > 0,
                            'showAnnouncements' => ($workerAnnouncementUnreadCount ?? 0) > 0,
                            'documentCount' => $workerDocuments->count(),
                            'announcementCount' => $workerAnnouncements->count(),
                            'documentUnreadCount' => $workerDocumentUnreadCount ?? 0,
                            'announcementUnreadCount' => $workerAnnouncementUnreadCount ?? 0,
                        ])

                        @if ($openShift !== null && ($gpsVisits ?? false))
                            @php
                                $hereLocationId = $openVisitLocationId !== null ? (int) $openVisitLocationId : null;
                                $visitedLocationIds = ($openShift->relationLoaded('visits') ? $openShift->visits : collect())
                                    ->filter(fn ($visit) => $visit->ended_at !== null && $visit->location_id !== null)
                                    ->pluck('location_id')
                                    ->map(fn ($id) => (int) $id)
                                    ->all();
                                $nextLocationId = null;
                                foreach ($todayDestinations as $candidate) {
                                    $candidateId = (int) $candidate['location_id'];
                                    if ($hereLocationId !== null && $candidateId === $hereLocationId) {
                                        continue;
                                    }
                                    if (in_array($candidateId, $visitedLocationIds, true)) {
                                        continue;
                                    }
                                    $nextLocationId = $candidateId;
                                    break;
                                }
                            @endphp
                            <div class="wp-card wp-card-pad wp-stack wp-today-route" data-manual-capture="time-today">
                                <h2 class="wp-section-title">{{ ($checkmateMode ?? false) ? __('time.portal.today.title_checkmate') : __('time.portal.today.title') }}</h2>
                                @if (! ($checkmateMode ?? false))
                                    @if ($todayDestinations !== [])
                                        <div
                                            class="wp-today-gps-off"
                                            x-show="gpsReady === false"
                                            x-cloak
                                            role="status"
                                        >
                                            <x-wp-icon name="alert-triangle" />
                                            <p>{{ __('time.portal.today.gps_off') }}</p>
                                        </div>
                                    @endif
                                @forelse ($todayDestinations as $group)
                                    @php
                                        $groupId = (int) $group['location_id'];
                                        $role = 'later';
                                        if ($hereLocationId !== null && $groupId === $hereLocationId) {
                                            $role = 'here';
                                        } elseif (in_array($groupId, $visitedLocationIds, true)) {
                                            $role = 'done';
                                        } elseif ($nextLocationId !== null && $groupId === $nextLocationId) {
                                            $role = 'next';
                                        }
                                    @endphp
                                    <div class="wp-today-destination wp-today-destination--{{ $role }}" wire:key="today-loc-{{ $group['location_id'] }}">
                                        <div class="wp-today-destination__head">
                                            <div class="wp-today-destination__copy">
                                                <span class="wp-today-destination__name">{{ $group['location_name'] }}</span>
                                                @if ($role === 'here')
                                                    <p class="wp-today-destination__hint">{{ __('time.portal.today.here') }}</p>
                                                @elseif ($role === 'done')
                                                    <p class="wp-today-destination__hint">{{ __('time.portal.today.been') }}</p>
                                                @elseif ($role === 'next' && $group['address_line'] !== '')
                                                    <p class="wp-today-destination__address">{{ $group['address_line'] }}</p>
                                                @endif
                                            </div>
                                            @if ($role === 'next' && $group['location_maps_url'])
                                                <a
                                                    class="btn btn--ghost btn--sm wp-today-destination__nav"
                                                    href="{{ $group['location_maps_url'] }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                >
                                                    {{ __('time.portal.today.navigate') }}
                                                </a>
                                            @elseif ($group['location_maps_url'] && $role !== 'done' && $role !== 'here')
                                                <a
                                                    class="wp-today-destination__nav"
                                                    href="{{ $group['location_maps_url'] }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    aria-label="{{ __('time.portal.today.navigate') }}"
                                                >
                                                    @include('partials.wp-gps-pin-icon', ['class' => 'wp-today-destination__pin'])
                                                </a>
                                            @endif
                                        </div>
                                        <template x-if="inLocationRange(@js($group))">
                                            <button type="button" class="btn btn--surface btn--block wp-btn--prio-pulse" @click="withFreshGps('startWorkVisit', 0, {{ (int) $group['location_id'] }})">
                                                {{ __('time.portal.today.start_work') }}
                                            </button>
                                        </template>
                                    </div>
                                @empty
                                    <p class="wp-muted">{{ __('time.portal.today.empty') }}</p>
                                @endforelse
                                @endif
                                @unless ($openShift->openVisit)
                                    <div x-show="!hasStartWorkInRange()">
                                        @if ($nearbyClockUnits === [])
                                            <button type="button" class="btn btn--surface btn--block" @click="withFreshGps('refreshNearbyClockUnits')" data-manual-capture-trigger="portal-find-nearby">
                                                {{ ($checkmateMode ?? false) ? __('time.portal.clock.find_nearby_customer') : __('time.portal.clock.find_nearby') }}
                                            </button>
                                            @if ($nearbyClockUnitsLoaded)
                                                <p class="wp-muted">{{ ($checkmateMode ?? false) ? __('time.portal.clock.no_nearby_customer') : __('time.portal.clock.no_nearby_units') }}</p>
                                            @endif
                                        @else
                                            @foreach ($nearbyClockUnits as $nearby)
                                                @php
                                                    $nearbyPlace = trim($nearby['location_name'].((string) ($nearby['unit_name'] ?? '') !== '' ? ' · '.$nearby['unit_name'] : ''), ' · ');
                                                    $nearbyUnitId = (int) ($nearby['unit_id'] ?? 0);
                                                @endphp
                                                <button
                                                    type="button"
                                                    class="btn btn--surface btn--block wp-btn--prio-pulse"
                                                    @click="withFreshGps('startWorkVisit', {{ $nearbyUnitId }}{{ $nearbyUnitId > 0 ? '' : ', '.(int) $nearby['location_id'] }})"
                                                >
                                                    {{ __('time.portal.clock.start_work_at', ['place' => $nearbyPlace, 'distance' => $nearby['distance_meters']]) }}
                                                </button>
                                            @endforeach
                                        @endif
                                    </div>
                                @endunless
                            </div>
                        @endif
                    </div>
                    @endif

                    @if (! ($checkmateMode ?? false) && $tasks->isNotEmpty())
                        @if ($taskHint !== null)
                            <div class="wp-flash">{{ $taskHint }}</div>
                        @endif

                        <div class="wp-card wp-card-pad wp-stack" x-data="{ moreTasks: false }">
                        <h2 class="wp-section-title">{{ __('portal.worker.open_tasks_open', ['count' => $tasks->count()]) }}</h2>
                        <div class="wp-list">
                            @foreach ($tasks as $task)
                                @php
                                    $isRound = $task->issue?->isInspectionRound() ?? false;
                                    $roundProgress = $isRound ? app(\App\Actions\Tasks\RoundTaskCompletionAction::class)->progress($task) : null;
                                    $nextStopUnitId = $isRound ? ($roundProgress['next_unit_id'] ?? null) : null;
                                    $taskLocationId = $isRound
                                        ? ($task->issue?->roundStops
                                            ?->firstWhere('unit_id', $nextStopUnitId)
                                            ?->unit
                                            ?->location_id)
                                        : ($task->issue?->location_id ?? $task->issue?->unit?->location_id);
                                    $onSite = ($gpsVisits ?? false) && ($openVisitLocationId ?? null) !== null && $taskLocationId !== null && (int) $taskLocationId === (int) $openVisitLocationId;
                                @endphp
                                <div
                                    class="wp-card wp-card-pad wp-stack"
                                    wire:key="time-task-{{ $task->id }}"
                                    @unless ($loop->first)
                                        x-show="moreTasks"
                                        x-cloak
                                    @endunless
                                >
                                    @if ($isRound)
                                        @if ($task->issue?->isApproved())
                                            <p class="wp-text-body">{{ $task->displayDescription() }}</p>
                                        @endif
                                        <div class="wp-cluster">
                                            <span class="wp-badge {{ $task->priority->badgeClass() }}">
                                                <x-wp-icon :name="$task->priority->icon()" class="wp-icon wp-icon--sm" />
                                                {{ $task->priority->label() }}
                                            </span>
                                            <span class="wp-pill wp-pill--{{ $task->status->pillModifier() }}">{{ __($task->status->labelKey()) }}</span>
                                        </div>
                                        @if ($roundProgress['next_unit_name'] ?? null)
                                            <p class="wp-muted">{{ __('portal.round.next_stop', ['name' => $roundProgress['next_unit_name']]) }}</p>
                                        @endif
                                        @if ($onSite && $nextStopUnitId)
                                            <button type="button" class="btn btn--primary btn--block" wire:click="openClockPointUnitCheck({{ (int) $nextStopUnitId }})">
                                                {{ __('time.portal.today.do_check') }}
                                            </button>
                                        @endif
                                    @else
                                        <div class="wp-cluster">
                                            <span class="wp-badge {{ $task->priority->badgeClass() }}">
                                                <x-wp-icon :name="$task->priority->icon()" class="wp-icon wp-icon--sm" />
                                                {{ $task->priority->label() }}
                                            </span>
                                            <span class="wp-pill wp-pill--{{ $task->status->pillModifier() }}">{{ __($task->status->labelKey()) }}</span>
                                            @if ($task->issue?->location)
                                                <span class="wp-muted">{{ $task->issue->location->localizedName() }}@if ($task->issue->unit) &middot; {{ $task->issue->unit->localizedName() }}@endif</span>
                                            @endif
                                        </div>
                                        @if ($task->issue?->isApproved())
                                            <p class="wp-text-body">{{ $task->displayDescription() }}</p>
                                        @endif

                                        @include('partials.wp-portal-issue-photos', [
                                            'issue' => $task->issue,
                                            'wireKeyPrefix' => 'tp-'.$task->id,
                                            'forWorker' => true,
                                        ])

                                        @if ($completingTaskId === $task->id)
                                            <form
                                                class="wp-stack"
                                                x-init="queueMicrotask(() => window.wpRefreshAllPhotoUploadAreas?.())"
                                                @submit.prevent="await window.wpAwaitPhotoUploads($el); $wire.submitCompleteTask()"
                                            >
                                                @include('partials.wp-portal-esg-measurement', ['task' => $task])
                                                <div class="wp-field">
                                                    <label class="wp-label" for="note-{{ $task->id }}">{{ __('portal.worker.note') }}</label>
                                                    <textarea id="note-{{ $task->id }}" class="wp-textarea" rows="3"
                                                              wire:model="completingNote"
                                                              placeholder="{{ __('portal.worker.note_placeholder') }}"></textarea>
                                                    @error('completingNote') <p class="wp-error">{{ $message }}</p> @enderror
                                                </div>
                                                <div class="wp-field">
                                                    <label class="wp-label">{{ __('portal.worker.photos') }}</label>
                                                    @include('partials.wp-issue-photo-upload', ['model' => 'completingPhotos', 'preferCamera' => true, 'storeLocal' => false])
                                                    @error('completingPhotos') <p class="wp-error">{{ $message }}</p> @enderror
                                                    @error('completingPhotos.*') <p class="wp-error">{{ $message }}</p> @enderror
                                                </div>
                                                <div class="wp-stack-tight">
                                                    <button type="submit" class="btn btn--primary btn--block">
                                                        {{ __('portal.worker.confirm_complete') }}
                                                    </button>
                                                    <button type="button" class="btn btn--ghost btn--block btn--sm" wire:click="cancelCompleteTask">{{ __('common.button.cancel') }}</button>
                                                </div>
                                            </form>
                                        @elseif ($onSite)
                                            <div class="wp-stack-tight">
                                                @if ($task->canStart())
                                                    <button type="button" class="btn btn--warning btn--block" wire:click="startTask({{ $task->id }})">
                                                        {{ __('portal.worker.start_task') }}
                                                    </button>
                                                @endif
                                                @if ($task->canComplete())
                                                    <button type="button" class="btn btn--primary btn--block" wire:click="beginCompleteTask({{ $task->id }})">
                                                        {{ __('portal.worker.complete_task') }}
                                                    </button>
                                                @endif
                                            </div>
                                        @elseif (($gpsVisits ?? false) && ($openVisitLocationId ?? null) !== null)
                                            <p class="wp-muted wp-text-sm">{{ __('portal.worker.errors.not_this_location') }}</p>
                                        @endif
                                    @endif
                                </div>
                            @endforeach
                        </div>
                        @if ($tasks->count() > 1)
                            <button type="button" class="btn btn--ghost btn--sm" @click="moreTasks = !moreTasks">
                                {{ __('portal.worker.more_tasks') }}
                            </button>
                        @endif
                        </div>
                    @endif

                    @if ($hasTimeModule)
                        <div class="wp-tiles">
                            @unless ($checkmateMode ?? false)
                                @if ($timeRosterEnabled ?? true)
                                <button type="button" class="wp-tile" wire:click="openSchedule">
                                    <span class="wp-cluster">
                                        <x-wp-icon name="calendar" class="wp-tile-icon" />
                                        <span class="wp-tile-title">{{ __('time.portal.schedule.tile') }}</span>
                                        @if (($scheduleUnreadCount ?? 0) > 0)
                                            <span class="wp-pill wp-pill--new">{{ $scheduleUnreadCount }}</span>
                                        @endif
                                    </span>
                                    <span class="wp-tile-sub">{{ __('time.portal.schedule.tile_sub') }}</span>
                                </button>
                                @if ($teamScheduleEnabled ?? false)
                                    <button type="button" class="wp-tile" wire:click="openTeamSchedule">
                                        <span class="wp-cluster">
                                            <x-wp-icon name="team" class="wp-tile-icon" />
                                            <span class="wp-tile-title">{{ __('time.portal.team_schedule.tile') }}</span>
                                        </span>
                                        <span class="wp-tile-sub">{{ __('time.portal.team_schedule.tile_sub') }}</span>
                                    </button>
                                @endif
                                @endif
                            @endunless
                            <button type="button" class="wp-tile" wire:click="openHours" data-manual-capture-trigger="portal-open-hours">
                                <span class="wp-cluster">
                                    <x-wp-icon name="clock" class="wp-tile-icon" />
                                    <span class="wp-tile-title">{{ ($overviewEnabled ?? false) ? __('time.portal.overview.title') : __('time.portal.hours.tile') }}</span>
                                </span>
                                <span class="wp-tile-sub">{{ ($overviewEnabled ?? false) ? __('time.portal.overview.tile_sub') : __('time.portal.hours.tile_sub') }}</span>
                            </button>
                            @if ($checkmateMode ?? false)
                                <button type="button" class="wp-tile" wire:click="openCustomerForm">
                                    <span class="wp-cluster">
                                        <x-wp-icon name="team" class="wp-tile-icon" />
                                        <span class="wp-tile-title">{{ __('time.portal.customer.tile') }}</span>
                                    </span>
                                    <span class="wp-tile-sub">{{ __('time.portal.customer.tile_sub') }}</span>
                                </button>
                            @endif
                            @unless ($checkmateMode ?? false)
                                @if ($timeRosterEnabled ?? true)
                                <button type="button" class="wp-tile" wire:click="openAbsence">
                                    <span class="wp-cluster">
                                        <x-wp-icon name="calendar-off" class="wp-tile-icon" />
                                        <span class="wp-tile-title">{{ __('time.portal.absence.tile') }}</span>
                                    </span>
                                    <span class="wp-tile-sub">{{ __('time.portal.absence.tile_sub') }}</span>
                                </button>
                                @endif
                            @endunless
                        </div>
                    @endif

                    @if ($allowsClockPointAlbum ?? false)
                        <div class="wp-tiles">
                            <button type="button" class="wp-tile" wire:click="openAlbum">
                                <span class="wp-cluster">
                                    <x-wp-icon name="album" class="wp-tile-icon" />
                                    <span class="wp-tile-title">{{ __('portal.album.tile') }}</span>
                                </span>
                                <span class="wp-tile-sub">{{ __('portal.album.tile_sub_clock_point', ['unit' => $clockPointAlbumUnit?->localizedName() ?? '']) }}</span>
                            </button>
                        </div>
                    @endif

                    @include('partials.wp-worker-library-tiles', [
                        'showDocuments' => ($workerDocuments ?? collect())->isNotEmpty() && ($workerDocumentUnreadCount ?? 0) === 0,
                        'showAnnouncements' => ($workerAnnouncements ?? collect())->isNotEmpty() && ($workerAnnouncementUnreadCount ?? 0) === 0,
                        'documentCount' => $workerDocuments->count(),
                        'announcementCount' => $workerAnnouncements->count(),
                        'documentUnreadCount' => 0,
                        'announcementUnreadCount' => 0,
                    ])

                    @if ($messagesAvailable ?? false)
                        <div class="wp-tiles">
                            <button type="button" class="wp-tile" wire:click="openMessages">
                                <span class="wp-cluster">
                                    <x-wp-icon name="chat-bubble" class="wp-tile-icon" />
                                    <span class="wp-tile-title">{{ __('portal.tiles.messages') }}</span>
                                    @if (($messagesUnreadCount ?? 0) > 0)
                                        <span class="wp-pill wp-pill--new">{{ $messagesUnreadCount }}</span>
                                    @endif
                                </span>
                                <span class="wp-tile-sub">{{ __('portal.messages.tile_sub') }}</span>
                            </button>
                        </div>
                    @endif

                    @if ($verifiedWorker?->is_teamleader)
                        <div class="wp-tiles">
                            <button type="button" class="wp-tile" wire:click="openTeamleader" data-manual-capture-trigger="portal-open-teamleader">
                                <span class="wp-cluster">
                                    <x-wp-icon name="star" class="wp-tile-icon" />
                                    <span class="wp-tile-title">{{ __('portal.teamleader.tile') }}</span>
                                </span>
                                <span class="wp-tile-sub">{{ __('portal.teamleader.tile_sub') }}</span>
                            </button>
                        </div>
                    @endif

                    @if ($evacuationList)
                        <div class="wp-tiles">
                            <button type="button" class="wp-tile" wire:click="openRoster">
                                <span class="wp-cluster">
                                    <x-wp-icon name="fire" class="wp-tile-icon" />
                                    <span class="wp-tile-title">{{ __('time.roster.tile') }}</span>
                                </span>
                                <span class="wp-tile-sub">{{ __('time.roster.tile_sub') }}</span>
                            </button>
                        </div>
                    @endif
                    @if (($clockRemindersOffered ?? false) && ($pushPublicKey ?? '') !== '')
                        <div class="wp-stack">
                            <label class="wp-switch">
                                <input type="checkbox" wire:click="setClockReminders($event.target.checked)" @checked($clockRemindersOn)>
                                <span class="wp-switch__track" aria-hidden="true"></span>
                                <span>{{ __('time.portal.clock_reminders.label') }}</span>
                            </label>
                            <p class="wp-hint">{{ __('time.portal.clock_reminders.hint', ['minutes' => $clockReminderMinutes]) }}</p>
                        </div>
                    @endif
                    @if (($pushPublicKey ?? '') !== '')
                        <div class="wp-portal-push-quiet">
                            <button type="button" class="btn btn--primary btn--block" data-wp-push-enable>
                                {{ __('time.portal.push.enable') }}
                            </button>
                        </div>
                    @endif
                @endif
            </div>

            @if ($rosterAckOpen)
                <x-wp-modal closeMethod="closeRoster" aria-labelledby="time-roster-ack-title">
                    <form wire:submit="acknowledgeRoster" class="wp-card wp-card-pad wp-stack wp-modal-card">
                        <div class="wp-modal-head">
                            <h2 id="time-roster-ack-title" class="wp-h2">{{ __('time.roster.ack_title') }}</h2>
                            <x-wp-modal-close wire:click="closeRoster" />
                        </div>
                        <p class="wp-muted">{{ __('time.roster.ack_intro') }}</p>
                        <label class="wp-check">
                            <input type="checkbox" wire:model="rosterAcknowledged">
                            <span>{{ __('time.roster.ack_label') }}</span>
                        </label>
                        @error('rosterAcknowledged') <p class="wp-error">{{ $message }}</p> @enderror
                        <div class="wp-cluster">
                            <button type="button" class="btn btn--surface" wire:click="closeRoster">{{ __('common.button.cancel') }}</button>
                            <button type="submit" class="btn btn--primary">{{ __('time.roster.ack_submit') }}</button>
                        </div>
                    </form>
                </x-wp-modal>
            @endif
        @endif
    @endif

    @if ($offerHomescreenShortcut ?? false)
        <div class="wp-pwa-open-screen" hidden role="dialog" aria-modal="true" aria-labelledby="wp-pwa-installing-title">
            <div class="wp-card wp-card-pad wp-stack wp-pwa-open-screen__card">
                <img src="{{ asset('images/pwa/winprox-192.png') }}" alt="" width="72" height="72">
                <h2 id="wp-pwa-installing-title" class="wp-h2">{{ __('time.portal.homescreen.installing_title') }}</h2>
                <p class="wp-muted">{{ __('time.portal.homescreen.installing_text') }}</p>
            </div>
        </div>
    @endif

    @if (($offerHomescreenShortcut ?? false) && $homescreenHelpOpen)
        <x-wp-modal closeMethod="closeHomescreenHelp" aria-labelledby="homescreen-help-title">
            <div class="wp-card wp-card-pad wp-stack wp-modal-card">
                <div class="wp-modal-head">
                    <h2 id="homescreen-help-title" class="wp-h2">{{ __('time.portal.homescreen.help_title') }}</h2>
                    <x-wp-modal-close wire:click="closeHomescreenHelp" />
                </div>
                <p>{{ __('time.portal.homescreen.help_intro') }}</p>
                <div class="wp-homescreen-help__ios">
                    <p><strong>{{ __('time.portal.homescreen.help_ios_label') }}</strong></p>
                    <ol class="wp-homescreen-steps">
                        <li>{{ __('time.portal.homescreen.help_ios_1') }}</li>
                        <li>{{ __('time.portal.homescreen.help_ios_2') }}</li>
                        <li>{{ __('time.portal.homescreen.help_ios_3') }}</li>
                        <li>{{ __('time.portal.homescreen.help_ios_4') }}</li>
                    </ol>
                </div>
                <div class="wp-homescreen-help__android">
                    <p><strong>{{ __('time.portal.homescreen.help_android_label') }}</strong></p>
                    <p>{{ __('time.portal.homescreen.help_android') }}</p>
                </div>
                <p><strong>{{ __('time.portal.homescreen.help_done_title') }}</strong></p>
                <p>{{ __('time.portal.homescreen.help_done') }}</p>
                <p class="wp-muted">{{ __('time.portal.homescreen.help_clock') }}</p>
                <p class="wp-muted">{{ __('time.portal.homescreen.help_store') }}</p>
                <div class="wp-cluster">
                    <button type="button" class="btn btn--primary" wire:click="closeHomescreenHelp">{{ __('common.button.close') }}</button>
                </div>
            </div>
        </x-wp-modal>
    @endif
</div>
