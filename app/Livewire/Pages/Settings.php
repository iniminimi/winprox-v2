<?php

namespace App\Livewire\Pages;

use App\Actions\Auth\DecideTenantPhoneLoginAction;
use App\Actions\Auth\UpdateTenantLoginAlertAction;
use App\Actions\Qr\RenderBrandedQrStickerPreviewAction;
use App\Http\Requests\Auth\UpdateTenantLoginAlertRequest;
use App\Actions\Settings\UpdateTenantEmployeesMayManageLocationsAction;
use App\Actions\Settings\UpdateTenantEmployeesMayViewOtherPresenceAction;
use App\Actions\Settings\UpdateTenantEmployeesMayManageScreensAction;
use App\Actions\Settings\UpdateTenantEmployeesMayCorrectRosterAction;
use App\Actions\Settings\UpdateTenantEmployeesMayCorrectShiftsAction;
use App\Actions\Settings\UpdateTenantEmployeesMayViewSenseAction;
use App\Actions\Settings\UpdateTenantCameraPhotosStaffAction;
use App\Actions\Settings\UpdateTenantPhotoAlbumAction;
use App\Actions\Settings\UpdateTenantTranslationsAction;
use App\Actions\Settings\UpdateUserNotifyOnNewIssueEmailAction;
use App\Actions\Settings\UpdateUserUiThemeAction;
use App\Data\Qr\BrandedQrStickerPreviewData;
use App\Actions\Team\UpdateOrganisationAction;
use App\Actions\Team\UpdateOrganisationLogoAction;
use App\Actions\Team\UpdateOrganisationPortalBackgroundAction;
use App\Actions\Team\UpdateTenantCustomersOnLocationAction;
use App\Actions\Team\UpdateTenantWorkMenuAction;
use App\Actions\Settings\UpdateTenantMessagesSettingsAction;
use App\Http\Requests\Settings\UpdateTenantEmployeesMayManageLocationsRequest;
use App\Http\Requests\Settings\UpdateTenantEmployeesMayViewOtherPresenceRequest;
use App\Http\Requests\Settings\UpdateTenantEmployeesMayManageScreensRequest;
use App\Http\Requests\Settings\UpdateTenantEmployeesMayCorrectRosterRequest;
use App\Http\Requests\Settings\UpdateTenantEmployeesMayCorrectShiftsRequest;
use App\Http\Requests\Settings\UpdateTenantEmployeesMayViewSenseRequest;
use App\Http\Requests\Team\UpdateTenantCustomersOnLocationRequest;
use App\Actions\Time\RequestPresenceComplianceAction;
use App\Actions\Time\UpdatePresenceComplianceSettingsAction;
use App\Actions\Time\UpdateTenantTimeClockSecurityAction;
use App\Enums\PresenceComplianceScope;
use App\Http\Requests\Time\UpdatePresenceComplianceSettingsRequest;
use App\Http\Requests\Time\UpdateTenantTimeClockSecurityRequest;
use App\Actions\Team\RemoveOrganisationPortalBackgroundAction;
use App\Actions\Team\RemoveOrganisationShellBackgroundAction;
use App\Actions\Team\SetOrganisationPortalStockBackgroundAction;
use App\Actions\Team\SetOrganisationShellStockBackgroundAction;
use App\Actions\Team\UpdateOrganisationShellBackgroundAction;
use App\Actions\Team\RemoveTenantQrStickerSheetBackgroundAction;
use App\Actions\Team\UpdateTenantQrPrintablePageSettingsAction;
use App\Actions\Team\UpdateTenantQrStickerSheetSettingsAction;
use App\Actions\Team\UploadTenantQrStickerSheetBackgroundAction;
use App\Data\Team\UpdateTenantQrPrintablePageSettingsData;
use App\Data\Team\UpdateTenantQrStickerSheetSettingsData;
use App\Enums\QrPrintablePageBackgroundPreset;
use App\Enums\QrStickerTenantLogoPlacement;
use App\Enums\UiTheme;
use App\Http\Requests\Team\SetOrganisationPortalStockBackgroundRequest;
use App\Http\Requests\Team\UploadOrganisationLogoRequest;
use App\Http\Requests\Team\UploadOrganisationPortalBackgroundRequest;
use App\Http\Requests\Team\UploadTenantQrStickerSheetBackgroundRequest;
use App\Http\Requests\Team\UpdateTenantQrPrintablePageSettingsRequest;
use App\Http\Requests\Team\UpdateTenantQrStickerSheetSettingsRequest;
use App\Support\Qr\BrandedQrStickerLayoutConfig;
use App\Support\Qr\QrPrintablePageBackground;
use App\Support\Qr\QrStickerSheetTemplate;
use App\Support\TenantPortalBackground;
use App\Http\Requests\Team\UpdateOrganisationRequest;
use App\Http\Requests\Team\UpdateTenantWorkMenuRequest;
use App\Http\Requests\Settings\UpdateTenantMessagesSettingsRequest;
use App\Enums\MessageContactScope;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Support\Admin\AdminHealthService;
use App\Support\Platform\SupportTenantContext;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Layout('components.layouts.app')]
#[Title('WinProx')]
class Settings extends Component
{
    use AuthorizesRequests;
    use WithFileUploads;

    public string $orgName = '';

    public string $orgEmail = '';

    public string $orgPhone = '';

    public string $orgStreet = '';

    public string $orgHouseNumber = '';

    public string $orgPostalCode = '';

    public string $orgCity = '';

    public string $orgCountryCode = '';

    public bool $customThemeActive = false;

    public string $customThemeBg = '#ffffff';

    public string $customThemeBtn = '#059669';

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $orgLogo = null;

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $portalBackground = null;

    public string $portalBackgroundStockPreset = '';

    public string $shellBackgroundStockPreset = '';

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $shellBackground = null;

    public string $qrBrandingHeaderText = '';

    public string $qrBrandingTenantLogo = 'bottom_right';

    public string $qrBrandingTenantAddress = 'bottom_left';

    public string $qrBrandingBackgroundPreset = '';

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $qrBrandingBackground = null;

    public string $uiTheme = '';

    public bool $notifyOnNewIssueEmail = true;

    public bool $photoAlbumEnabled = false;

    public bool $cameraPhotosStaffEnabled = false;

    public bool $translationsEnabled = false;

    public bool $employeesMayManageLocations = false;

    public bool $employeesMayViewOtherLocationsPresence = false;

    public bool $employeesMayViewSense = true;

    public bool $employeesMayManageScreens = true;

    public bool $workMenuCalendarEnabled = true;

    public bool $workMenuReservationsEnabled = true;

    public bool $workMenuInspectionRoundsEnabled = true;

    public bool $workMenuChecklistsEnabled = true;

    public bool $workMenuUnitChecksEnabled = true;

    public bool $workMenuIssuesTasksEnabled = true;

    public bool $workMenuUnitMeasurementsEnabled = true;

    public bool $messagesEnabled = false;

    public string $messagesContactScope = 'location';

    #[Locked]
    public bool $presenceComplianceEnabled = false;

    public bool $timeRequireWorkerPin = false;

    public bool $timeWorkerPasskeys = true;

    public bool $backofficePhoneLogin = false;

    public bool $loginAlertEnabled = false;

    public string $loginAlertStart = '22:00';

    public string $loginAlertEnd = '06:00';

    public bool $timeGpsOnClock = false;

    public bool $timeGpsVisits = false;

    public bool $timeEvacuationList = false;

    public bool $timeBackofficeClock = false;

    public bool $timeTeamRoster = true;

    public bool $employeesMayCorrectRoster = false;

    public bool $employeesMayCorrectShifts = false;

    public bool $timeRosterEnabled = true;

    public bool $timeAllowExternalWorkers = false;

    public bool $timeClockReminders = true;

    public string $timeClockReminderMinutes = '5';

    public string $timeWorkerLockoutRelease = '5';

    public bool $customersOnLocation = false;

    public string $timeGpsVisitRadiusMeters = '250';

    public string $presenceComplianceScope = 'ciao_cleaning';

    public string $enterpriseNumber = '';

    public string $foreignVatNumber = '';

    public bool $canManageOrganisation = false;

    public bool $canUpdateTenantBranding = false;

    public bool $showOrgModal = false;

    public bool $configOverviewLoaded = false;

    public int $configIssueCount = 0;

    public function mount(AdminHealthService $healthService): void
    {
        $tenant = $this->resolveTenant();
        abort_unless($tenant instanceof Tenant, 403);

        $this->authorize('viewAny', Location::class);

        if (! $tenant->checkmateMode()) {
            $this->configIssueCount = $healthService->issueCount();
        }

        $user = auth()->user();
        $this->canManageOrganisation = $user->can('manageOrganisation', $tenant);
        $this->canUpdateTenantBranding = $user->can('updateTenantBranding', $tenant);
        $this->uiTheme = $user->uiThemeEnum()->value;
        $this->notifyOnNewIssueEmail = (bool) $user->notify_on_new_issue_email;
        $this->photoAlbumEnabled = (bool) $tenant->photo_album_enabled;
        $this->cameraPhotosStaffEnabled = $tenant->cameraPhotosStaffEnabled();
        $this->translationsEnabled = $tenant->translationsEnabled();
        $this->employeesMayManageLocations = $tenant->employeesMayManageLocations();
        $this->employeesMayViewOtherLocationsPresence = $tenant->employeesMayViewOtherLocationsPresence();
        $this->employeesMayViewSense = $tenant->employeesMayViewSense();
        $this->employeesMayManageScreens = $tenant->employeesMayManageScreens();
        $this->employeesMayCorrectRoster = (bool) $tenant->time_employee_roster_corrections;
        $this->employeesMayCorrectShifts = (bool) $tenant->time_employee_shift_corrections;

        if ($this->canUpdateTenantBranding) {
            $this->fillOrganisationFromTenant($tenant);
        }

        if ($this->canManageOrganisation) {
            $this->fillWorkMenuFromTenant($tenant);
            $this->customersOnLocation = $tenant->customersOnLocation();
            $this->messagesEnabled = (bool) $tenant->messages_enabled;
            $this->messagesContactScope = $tenant->messagesContactScope()->value;
        }
    }

    public function saveCustomersOnLocation(UpdateTenantCustomersOnLocationAction $update): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('manageOrganisation', $tenant);

        $validated = Validator::make(
            ['customers_on_location' => $this->customersOnLocation],
            UpdateTenantCustomersOnLocationRequest::ruleSet(),
        )->validate();

        try {
            $updated = $update->handle(
                $tenant,
                (int) $tenant->id,
                (bool) $validated['customers_on_location'],
                (int) auth()->id(),
            );
        } catch (\InvalidArgumentException $e) {
            if ($e->getMessage() === 'checkmate_requires_customers_on_location') {
                $this->customersOnLocation = true;
                $this->addError('customersOnLocation', __('settings.customers_on_location.checkmate_locked'));

                return;
            }

            throw $e;
        }

        $this->customersOnLocation = $updated->customersOnLocation();
        $this->dispatch('saved');
        session()->flash('success', __('settings.customers_on_location.saved'));
    }

    public function saveMessagesSettings(UpdateTenantMessagesSettingsAction $update): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('manageOrganisation', $tenant);

        $validated = Validator::make(
            [
                'messages_enabled' => $this->messagesEnabled,
                'messages_contact_scope' => $this->messagesContactScope,
            ],
            UpdateTenantMessagesSettingsRequest::ruleSet(),
        )->validate();

        try {
            $updated = $update->handle(
                $tenant,
                (int) $tenant->id,
                (bool) $validated['messages_enabled'],
                MessageContactScope::from((string) $validated['messages_contact_scope']),
                (int) auth()->id(),
            );
        } catch (\InvalidArgumentException $e) {
            if ($e->getMessage() === 'checkmate_messages_unavailable') {
                $this->messagesEnabled = false;
                $this->addError('messagesEnabled', __('settings.messages.checkmate_locked'));

                return;
            }

            throw $e;
        }

        $this->messagesEnabled = (bool) $updated->messages_enabled;
        $this->messagesContactScope = $updated->messagesContactScope()->value;
        $this->dispatch('saved');
        session()->flash('success', __('settings.messages.saved'));
        // Het menu-item Berichten verschijnt of verdwijnt meteen.
        $this->redirect(route('settings.index'), navigate: false);
    }

    public function saveWorkMenuSettings(): void
    {
        $this->persistWorkMenuSettings();
        $this->redirect(route('settings.index'), navigate: false);
    }

    public function savePresenceCompliance(UpdatePresenceComplianceSettingsAction $update): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('manageOrganisation', $tenant);

        if (! $tenant->presence_compliance_enabled) {
            $this->addError('presenceComplianceEnabled', __('settings.errors.presence_locked'));

            return;
        }

        $validated = Validator::make(
            [
                'presenceComplianceScope' => $this->presenceComplianceScope !== ''
                    ? $this->presenceComplianceScope
                    : null,
                'enterpriseNumber' => trim($this->enterpriseNumber),
                'foreignVatNumber' => $this->foreignVatNumber,
            ],
            [
                'presenceComplianceScope' => UpdatePresenceComplianceSettingsRequest::ruleSet()['presence_compliance_scope'],
                'enterpriseNumber' => UpdatePresenceComplianceSettingsRequest::enterpriseNumberRules(),
                'foreignVatNumber' => UpdatePresenceComplianceSettingsRequest::ruleSet()['foreign_vat_number'],
            ],
            [
                'enterpriseNumber.regex' => __('settings.errors.enterprise_number_invalid'),
                'presenceComplianceScope.Illuminate\Validation\Rules\Enum' => __('settings.errors.presence_scope_invalid'),
            ],
        )->validate();

        try {
            $updated = $update->handle($tenant, [
                'presence_compliance_scope' => $validated['presenceComplianceScope'] ?? null,
                'enterprise_number' => $validated['enterpriseNumber'] ?? null,
                'foreign_vat_number' => $validated['foreignVatNumber'] ?? null,
            ], (int) auth()->id());
        } catch (\InvalidArgumentException $e) {
            if ($e->getMessage() === 'time_module_disabled') {
                $this->addError('presenceComplianceEnabled', __('settings.errors.time_module_required'));

                return;
            }
            if ($e->getMessage() === 'presence_compliance_locked') {
                $this->addError('presenceComplianceEnabled', __('settings.errors.presence_locked'));

                return;
            }
            if ($e->getMessage() === 'presence_scope_unavailable') {
                $this->addError('presenceComplianceScope', __('settings.errors.presence_scope_invalid'));

                return;
            }
            if ($e->getMessage() === 'enterprise_number_invalid') {
                $this->addError('enterpriseNumber', __('settings.errors.enterprise_number_invalid'));

                return;
            }

            throw $e;
        }

        $this->fillOrganisationFromTenant($updated);
        $this->dispatch('saved');
        session()->flash('success', __('settings.presence.saved'));
    }

    public function requestPresenceCompliance(RequestPresenceComplianceAction $requestCompliance): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('manageOrganisation', $tenant);

        $validated = Validator::make(
            [
                'enterpriseNumber' => trim($this->enterpriseNumber),
                'foreignVatNumber' => $this->foreignVatNumber,
            ],
            [
                'enterpriseNumber' => UpdatePresenceComplianceSettingsRequest::enterpriseNumberRules(required: true),
                'foreignVatNumber' => ['nullable', 'string', 'max:255'],
            ],
            [
                'enterpriseNumber.required' => __('settings.errors.enterprise_number_required'),
                'enterpriseNumber.regex' => __('settings.errors.enterprise_number_invalid'),
            ],
        )->validate();

        try {
            $requestCompliance->handle($tenant, [
                'enterprise_number' => $validated['enterpriseNumber'],
                'foreign_vat_number' => $validated['foreignVatNumber'] ?? null,
            ], (int) auth()->id());
        } catch (\InvalidArgumentException $e) {
            if ($e->getMessage() === 'presence_request_pending') {
                $this->addError('enterpriseNumber', __('settings.presence.request_pending'));

                return;
            }
            if ($e->getMessage() === 'enterprise_number_invalid') {
                $this->addError('enterpriseNumber', __('settings.errors.enterprise_number_invalid'));

                return;
            }
            if ($e->getMessage() === 'enterprise_number_required') {
                $this->addError('enterpriseNumber', __('settings.errors.enterprise_number_required'));

                return;
            }

            throw $e;
        }

        $this->dispatch('saved');
        session()->flash('success', __('settings.presence.request_sent'));
    }

    public function saveTimeRoster(UpdateTenantTimeClockSecurityAction $update): void
    {
        $this->saveTimeClockSecurity($update);
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        session()->flash('success', __('settings.time_clock.roster_saved'));
    }

    public function saveTimeClockSecurity(UpdateTenantTimeClockSecurityAction $update): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('manageOrganisation', $tenant);

        $validated = Validator::make(
            [
                'time_require_worker_pin' => $this->timeRequireWorkerPin,
                'time_worker_passkeys' => $this->timeWorkerPasskeys,
                'time_gps_on_clock' => $this->timeGpsOnClock,
                'time_gps_visits' => $this->timeGpsVisits,
                'time_gps_visit_radius_meters' => $this->timeGpsVisitRadiusMeters !== ''
                    ? (int) $this->timeGpsVisitRadiusMeters
                    : null,
                'time_evacuation_list' => $this->timeEvacuationList,
                'time_backoffice_clock' => $this->timeBackofficeClock,
                'time_team_roster' => $this->timeTeamRoster,
                'time_roster_enabled' => $this->timeRosterEnabled,
                'time_allow_external_workers' => $this->timeAllowExternalWorkers,
                'time_clock_reminders' => $this->timeClockReminders,
                'time_clock_reminder_minutes' => $this->timeClockReminderMinutes,
                'worker_lockout_release_minutes' => (int) $this->timeWorkerLockoutRelease,
            ],
            UpdateTenantTimeClockSecurityRequest::ruleSet(),
        )->validate();

        try {
            $updated = $update->handle($tenant, (int) $tenant->id, $validated, (int) auth()->id());
        } catch (\InvalidArgumentException $e) {
            if ($e->getMessage() === 'time_module_disabled') {
                $this->addError('timeRequireWorkerPin', __('settings.errors.time_module_required'));

                return;
            }

            throw $e;
        }

        $this->fillOrganisationFromTenant($updated);
        $this->dispatch('saved');
        session()->flash('success', __('settings.time_clock.saved'));
    }

    private function persistWorkMenuSettings(): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('manageWorkMenu', $tenant);

        $validated = Validator::make(
            [
                'work_menu_calendar_enabled' => $this->workMenuCalendarEnabled,
                'work_menu_reservations_enabled' => $this->workMenuReservationsEnabled,
                'work_menu_inspection_rounds_enabled' => $this->workMenuInspectionRoundsEnabled,
                'work_menu_checklists_enabled' => $this->workMenuChecklistsEnabled,
                'work_menu_unit_checks_enabled' => $this->workMenuUnitChecksEnabled,
                'work_menu_issues_tasks_enabled' => $this->workMenuIssuesTasksEnabled,
                'work_menu_unit_measurements_enabled' => $this->workMenuUnitMeasurementsEnabled,
            ],
            UpdateTenantWorkMenuRequest::ruleSet(),
        )->validate();

        $updated = app(UpdateTenantWorkMenuAction::class)->handle($tenant, $validated, (int) auth()->id());
        $this->fillWorkMenuFromTenant($updated);
        $this->dispatch('saved');
    }

    private function fillWorkMenuFromTenant(Tenant $tenant): void
    {
        // Ruwe kolommen, niet de cascaderende getters: verborgen sub-opties
        // behouden hun opgeslagen waarde zolang de hoofdschakelaar uit staat.
        $this->workMenuCalendarEnabled = (bool) ($tenant->work_menu_calendar_enabled ?? true);
        $this->workMenuReservationsEnabled = (bool) ($tenant->work_menu_reservations_enabled ?? true);
        $this->workMenuInspectionRoundsEnabled = (bool) ($tenant->work_menu_inspection_rounds_enabled ?? true);
        $this->workMenuChecklistsEnabled = (bool) ($tenant->work_menu_checklists_enabled ?? true);
        $this->workMenuUnitChecksEnabled = (bool) ($tenant->work_menu_unit_checks_enabled ?? true);
        $this->workMenuIssuesTasksEnabled = $tenant->workMenuIssuesTasksEnabled();
        $this->workMenuUnitMeasurementsEnabled = (bool) ($tenant->work_menu_unit_measurements_enabled ?? true);
    }

    public function openOrgModal(): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('manageOrganisation', $tenant);

        $this->fillOrganisationFromTenant($tenant->fresh());
        $this->reset('orgLogo');
        $this->resetErrorBag();
        $this->showOrgModal = true;
    }

    public function closeOrgModal(): void
    {
        $this->showOrgModal = false;
        $this->reset('orgLogo');
        $this->reset('portalBackground');
        $this->resetErrorBag();
    }

    public function saveLoginSecurity(UpdateTenantLoginAlertAction $updateAlert): void
    {
        $tenant = $this->resolveTenant();
        $user = auth()->user();
        if (! $tenant instanceof Tenant || ! $user instanceof User) {
            return;
        }

        $this->authorize('manageOrganisation', $tenant);

        $validated = $this->validate(
            UpdateTenantLoginAlertRequest::ruleSet(),
            [
                'loginAlertStart.regex' => __('settings.security.time_invalid'),
                'loginAlertEnd.regex' => __('settings.security.time_invalid'),
            ],
        );

        $updateAlert->handle(
            $tenant->fresh(),
            (bool) ($validated['loginAlertEnabled'] ?? false),
            substr($validated['loginAlertStart'], 0, 5),
            substr($validated['loginAlertEnd'], 0, 5),
            (int) $user->id,
        );

        $this->fillOrganisationFromTenant($tenant->fresh());
    }

    public function saveOrganisationInline(UpdateOrganisationAction $updateOrganisation): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('updateTenantBranding', $tenant);

        $payload = [
            'custom_theme_active' => true,
            'custom_theme_bg' => $this->customThemeBg,
            'custom_theme_btn' => $this->customThemeBtn,
        ];

        $updated = $updateOrganisation->handle($tenant, $payload, (int) auth()->id());
        $this->fillOrganisationFromTenant($updated);
        
        $this->dispatch('saved');
    }

    public function saveOrganisation(UpdateOrganisationAction $updateOrganisation): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('manageOrganisation', $tenant);

        $this->orgCountryCode = strtoupper(trim($this->orgCountryCode));

        $request = new UpdateOrganisationRequest;

        $validated = Validator::make(
            [
                'name' => $this->orgName,
                'email' => $this->orgEmail,
                'phone' => $this->orgPhone,
                'street' => $this->orgStreet,
                'house_number' => $this->orgHouseNumber,
                'postal_code' => $this->orgPostalCode,
                'city' => $this->orgCity,
                'country_code' => $this->orgCountryCode,
            ],
            $request->rules(),
            $request->messages(),
        )->validate();

        $payload = [
            'name' => $validated['name'],
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'street' => $validated['street'] ?? null,
            'house_number' => $validated['house_number'] ?? null,
            'postal_code' => $validated['postal_code'] ?? null,
            'city' => $validated['city'] ?? null,
            'country_code' => $validated['country_code'] ?? null,
        ];

        $updated = $updateOrganisation->handle($tenant, $payload, (int) auth()->id());
        $this->fillOrganisationFromTenant($updated);

        $user = auth()->user();
        if ($user !== null && (int) $user->tenant_id === (int) $updated->id) {
            $user->setRelation('tenant', $updated);
        }

        $this->closeOrgModal();
        $this->dispatch('saved');
    }

    public function updatedOrgLogo(): void
    {
        $this->persistOrganisationLogo(
            app(UpdateOrganisationLogoAction::class),
        );
    }

    private function persistOrganisationLogo(UpdateOrganisationLogoAction $updateLogo): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('manageOrganisation', $tenant);

        if (! $this->orgLogo instanceof UploadedFile) {
            return;
        }

        Validator::make(
            ['orgLogo' => $this->orgLogo],
            UploadOrganisationLogoRequest::rules(),
            UploadOrganisationLogoRequest::messagesFor(),
        )->validate();

        $updated = $updateLogo->handle($tenant, $this->orgLogo, (int) auth()->id());
        $this->reset('orgLogo');
        $this->fillOrganisationFromTenant($updated);

        $user = auth()->user();
        if ($user !== null && (int) $user->tenant_id === (int) $updated->id) {
            $user->setRelation('tenant', $updated);
        }

        $this->dispatch('saved');
    }

    public function saveQrBrandingSettings(
        UpdateTenantQrStickerSheetSettingsAction $updateStickerSettings,
        UpdateTenantQrPrintablePageSettingsAction $updatePrintableSettings,
    ): void {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('updateTenantBranding', $tenant);

        $averyTemplate = QrStickerSheetTemplate::Avery62x89R;

        Validator::make(
            [
                'headerText' => $this->qrBrandingHeaderText,
                'tenantLogo' => $this->qrBrandingTenantLogo,
                'tenantAddress' => $this->qrBrandingTenantAddress,
                'preset' => $this->qrBrandingBackgroundPreset,
            ],
            array_merge(
                UpdateTenantQrStickerSheetSettingsRequest::rulesFor($averyTemplate),
                UpdateTenantQrPrintablePageSettingsRequest::rulesFor(),
            ),
            UpdateTenantQrStickerSheetSettingsRequest::messagesFor($averyTemplate),
        )->validate();

        $updated = $updateStickerSettings->handle(
            $tenant,
            UpdateTenantQrStickerSheetSettingsData::fromValidated($averyTemplate, [
                'headerText' => $this->qrBrandingHeaderText,
                'tenantLogo' => $this->qrBrandingTenantLogo,
                'tenantAddress' => $this->qrBrandingTenantAddress,
            ]),
            (int) auth()->id(),
        );

        $updated = $updatePrintableSettings->handle(
            $updated,
            UpdateTenantQrPrintablePageSettingsData::fromValidated([
                'preset' => $this->qrBrandingBackgroundPreset,
                'headerText' => $this->qrBrandingHeaderText,
                'tenantLogo' => $this->qrBrandingTenantLogo,
                'tenantAddress' => $this->qrBrandingTenantAddress,
            ]),
            (int) auth()->id(),
        );

        $this->fillOrganisationFromTenant($updated);

        $user = auth()->user();
        if ($user !== null && (int) $user->tenant_id === (int) $updated->id) {
            $user->setRelation('tenant', $updated);
        }

        $this->dispatch('saved');
    }

    public function updatedQrBrandingBackgroundPreset(
        UpdateTenantQrPrintablePageSettingsAction $updatePrintableSettings,
    ): void {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('updateTenantBranding', $tenant);

        Validator::make(
            [
                'preset' => $this->qrBrandingBackgroundPreset,
                'headerText' => $this->qrBrandingHeaderText,
                'tenantLogo' => $this->qrBrandingTenantLogo,
                'tenantAddress' => $this->qrBrandingTenantAddress,
            ],
            UpdateTenantQrPrintablePageSettingsRequest::rulesFor(),
        )->validate();

        $updated = $updatePrintableSettings->handle(
            $tenant,
            UpdateTenantQrPrintablePageSettingsData::fromValidated([
                'preset' => $this->qrBrandingBackgroundPreset,
                'headerText' => $this->qrBrandingHeaderText,
                'tenantLogo' => $this->qrBrandingTenantLogo,
                'tenantAddress' => $this->qrBrandingTenantAddress,
            ]),
            (int) auth()->id(),
        );

        $this->fillOrganisationFromTenant($updated);

        $user = auth()->user();
        if ($user !== null && (int) $user->tenant_id === (int) $updated->id) {
            $user->setRelation('tenant', $updated);
        }

        $this->dispatch('saved');
    }

    public function updatedQrBrandingBackground(): void
    {
        $this->persistQrBrandingBackground(
            app(UploadTenantQrStickerSheetBackgroundAction::class),
        );
    }

    private function persistQrBrandingBackground(
        UploadTenantQrStickerSheetBackgroundAction $uploadBackground,
    ): void {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('updateTenantBranding', $tenant);

        if (! $this->qrBrandingBackground instanceof UploadedFile) {
            return;
        }

        Validator::make(
            ['background' => $this->qrBrandingBackground],
            UploadTenantQrStickerSheetBackgroundRequest::rules(),
        )->validate();

        $updated = $uploadBackground->handle(
            $tenant,
            QrStickerSheetTemplate::Avery62x89R,
            $this->qrBrandingBackground,
            (int) auth()->id(),
        );

        $updated = $uploadBackground->handle(
            $updated,
            QrStickerSheetTemplate::printablePageSettings(),
            $this->qrBrandingBackground,
            (int) auth()->id(),
        );

        $this->reset('qrBrandingBackground');
        $this->fillOrganisationFromTenant($updated);

        $user = auth()->user();
        if ($user !== null && (int) $user->tenant_id === (int) $updated->id) {
            $user->setRelation('tenant', $updated);
        }

        $this->dispatch('saved');
    }

    public function removeQrBrandingBackground(RemoveTenantQrStickerSheetBackgroundAction $removeBackground): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('updateTenantBranding', $tenant);

        $updated = $removeBackground->handle(
            $tenant,
            QrStickerSheetTemplate::Avery62x89R,
            (int) auth()->id(),
        );

        $updated = $removeBackground->handle(
            $updated,
            QrStickerSheetTemplate::printablePageSettings(),
            (int) auth()->id(),
        );

        $this->fillOrganisationFromTenant($updated);

        $user = auth()->user();
        if ($user !== null && (int) $user->tenant_id === (int) $updated->id) {
            $user->setRelation('tenant', $updated);
        }

        $this->dispatch('saved');
    }

    public function updatedPortalBackground(): void
    {
        $this->persistOrganisationPortalBackground(
            app(UpdateOrganisationPortalBackgroundAction::class),
        );
    }

    public function updatedShellBackground(): void
    {
        $this->persistOrganisationShellBackground(
            app(UpdateOrganisationShellBackgroundAction::class),
        );
    }

    public function updatedShellBackgroundStockPreset(
        SetOrganisationShellStockBackgroundAction $setStock,
        RemoveOrganisationShellBackgroundAction $removeBackground,
    ): void {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('updateTenantBranding', $tenant);

        if ($this->shellBackgroundStockPreset === '') {
            if (TenantPortalBackground::isStockPath($tenant->shell_background_path)
                || TenantPortalBackground::isPublicAssetPath($tenant->shell_background_path)) {
                $updated = $removeBackground->handle($tenant, (int) auth()->id());
                $this->fillOrganisationFromTenant($updated);
                $this->dispatch('saved');
            }

            return;
        }

        if (! TenantPortalBackground::isPublicAssetPath($this->shellBackgroundStockPreset)) {
            Validator::make(
                ['portalBackgroundStockPreset' => $this->shellBackgroundStockPreset],
                SetOrganisationPortalStockBackgroundRequest::ruleSet(),
            )->validate();
        }

        $updated = $setStock->handle(
            $tenant,
            $this->shellBackgroundStockPreset,
            (int) auth()->id(),
        );
        $this->reset('shellBackground');
        $this->fillOrganisationFromTenant($updated);
        $this->dispatch('saved');
    }

    public function removeOrganisationShellBackground(RemoveOrganisationShellBackgroundAction $removeBackground): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('updateTenantBranding', $tenant);

        $updated = $removeBackground->handle($tenant, (int) auth()->id());
        $this->reset('shellBackground');
        $this->fillOrganisationFromTenant($updated);
        $this->dispatch('saved');
    }

    private function persistOrganisationShellBackground(UpdateOrganisationShellBackgroundAction $updateBackground): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('updateTenantBranding', $tenant);

        if (! $this->shellBackground instanceof UploadedFile) {
            return;
        }

        Validator::make(
            ['portalBackground' => $this->shellBackground],
            UploadOrganisationPortalBackgroundRequest::rules(),
            UploadOrganisationPortalBackgroundRequest::messagesFor(),
        )->validate();

        $updated = $updateBackground->handle($tenant, $this->shellBackground, (int) auth()->id());
        $this->reset('shellBackground');
        $this->fillOrganisationFromTenant($updated);
        $this->dispatch('saved');
    }

    public function updatedPortalBackgroundStockPreset(
        SetOrganisationPortalStockBackgroundAction $setStock,
        RemoveOrganisationPortalBackgroundAction $removeBackground,
    ): void {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('updateTenantBranding', $tenant);

        if ($this->portalBackgroundStockPreset === '') {
            if (TenantPortalBackground::isStockPath($tenant->portal_background_path)) {
                $updated = $removeBackground->handle($tenant, (int) auth()->id());
                $this->fillOrganisationFromTenant($updated);
                $this->dispatch('saved');
            }

            return;
        }

        Validator::make(
            ['portalBackgroundStockPreset' => $this->portalBackgroundStockPreset],
            SetOrganisationPortalStockBackgroundRequest::ruleSet(),
        )->validate();

        $updated = $setStock->handle(
            $tenant,
            $this->portalBackgroundStockPreset,
            (int) auth()->id(),
        );
        $this->reset('portalBackground');
        $this->fillOrganisationFromTenant($updated);
        $this->dispatch('saved');
    }

    private function persistOrganisationPortalBackground(UpdateOrganisationPortalBackgroundAction $updateBackground): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('updateTenantBranding', $tenant);

        if (! $this->portalBackground instanceof UploadedFile) {
            return;
        }

        Validator::make(
            ['portalBackground' => $this->portalBackground],
            UploadOrganisationPortalBackgroundRequest::rules(),
            UploadOrganisationPortalBackgroundRequest::messagesFor(),
        )->validate();

        $updated = $updateBackground->handle($tenant, $this->portalBackground, (int) auth()->id());
        $this->reset('portalBackground');
        $this->fillOrganisationFromTenant($updated);

        $user = auth()->user();
        if ($user !== null && (int) $user->tenant_id === (int) $updated->id) {
            $user->setRelation('tenant', $updated);
        }

        $this->dispatch('saved');
    }

    public function removeOrganisationPortalBackground(RemoveOrganisationPortalBackgroundAction $removeBackground): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('updateTenantBranding', $tenant);

        $updated = $removeBackground->handle($tenant, (int) auth()->id());
        $this->reset('portalBackground');
        $this->fillOrganisationFromTenant($updated);

        $user = auth()->user();
        if ($user !== null && (int) $user->tenant_id === (int) $updated->id) {
            $user->setRelation('tenant', $updated);
        }

        $this->dispatch('saved');
    }

    public function organisationLogoPreviewUrl(): ?string
    {
        if ($this->orgLogo !== null) {
            return $this->livewireUploadPreviewUrl($this->orgLogo);
        }

        return $this->resolveTenant()?->fresh()?->logoPublicUrl();
    }

    public function portalBackgroundPreviewUrl(): ?string
    {
        if ($this->portalBackground !== null) {
            return $this->livewireUploadPreviewUrl($this->portalBackground);
        }

        return $this->resolveTenant()?->fresh()?->portalBackgroundPublicUrl();
    }

    public function shellBackgroundPreviewUrl(): ?string
    {
        if ($this->shellBackground !== null) {
            return $this->livewireUploadPreviewUrl($this->shellBackground);
        }

        return $this->resolveTenant()?->fresh()?->shellBackgroundPublicUrl();
    }

    private function livewireUploadPreviewUrl(UploadedFile $file): ?string
    {
        if (! $file instanceof TemporaryUploadedFile || ! $file->isPreviewable()) {
            return null;
        }

        return $file->temporaryUrl();
    }

    public function updatedUiTheme(string $value, UpdateUserUiThemeAction $updateUserUiTheme): void
    {
        abort_unless($this->resolveTenant() instanceof Tenant, 403);

        $theme = UiTheme::tryFromString($value);
        $user = auth()->user();

        $updateUserUiTheme->handle($user, $theme, (int) $user->id);

        $this->uiTheme = $theme->value;
        $this->dispatch('ui-theme-changed', theme: $theme->value);
    }

    public function updatedNotifyOnNewIssueEmail(bool $value, UpdateUserNotifyOnNewIssueEmailAction $updatePreference): void
    {
        abort_unless($this->resolveTenant() instanceof Tenant, 403);

        $user = auth()->user();
        $updated = $updatePreference->handle($user, $value, (int) $user->id);
        $this->notifyOnNewIssueEmail = (bool) $updated->notify_on_new_issue_email;
    }

    public function updatedEmployeesMayManageLocations(bool $value, UpdateTenantEmployeesMayManageLocationsAction $update): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('manageOrganisation', $tenant);

        $validated = Validator::make(
            ['employees_may_manage_locations' => $value],
            UpdateTenantEmployeesMayManageLocationsRequest::ruleSet(),
        )->validate();

        $updated = $update->handle(
            $tenant,
            (bool) $validated['employees_may_manage_locations'],
            (int) auth()->id(),
        );

        $this->employeesMayManageLocations = $updated->employeesMayManageLocations();
    }

    public function updatedEmployeesMayViewOtherLocationsPresence(bool $value, UpdateTenantEmployeesMayViewOtherPresenceAction $update): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('manageOrganisation', $tenant);

        $validated = Validator::make(
            ['employees_may_view_other_presence' => $value],
            UpdateTenantEmployeesMayViewOtherPresenceRequest::ruleSet(),
        )->validate();

        $updated = $update->handle(
            $tenant,
            (bool) $validated['employees_may_view_other_presence'],
            (int) auth()->id(),
        );

        $this->employeesMayViewOtherLocationsPresence = $updated->employeesMayViewOtherLocationsPresence();
    }

    public function updatedEmployeesMayViewSense(bool $value, UpdateTenantEmployeesMayViewSenseAction $update): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('manageOrganisation', $tenant);

        $validated = Validator::make(
            ['employees_may_view_sense' => $value],
            UpdateTenantEmployeesMayViewSenseRequest::ruleSet(),
        )->validate();

        $updated = $update->handle(
            $tenant,
            (bool) $validated['employees_may_view_sense'],
            (int) auth()->id(),
        );

        $this->employeesMayViewSense = $updated->employeesMayViewSense();
        $this->employeesMayManageScreens = $updated->employeesMayManageScreens();
    }

    public function updatedEmployeesMayCorrectRoster(bool $value, UpdateTenantEmployeesMayCorrectRosterAction $update): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('manageOrganisation', $tenant);

        $validated = Validator::make(
            ['time_employee_roster_corrections' => $value],
            UpdateTenantEmployeesMayCorrectRosterRequest::ruleSet(),
        )->validate();

        $updated = $update->handle(
            $tenant,
            (bool) $validated['time_employee_roster_corrections'],
            (int) auth()->id(),
        );

        $this->employeesMayCorrectRoster = (bool) $updated->time_employee_roster_corrections;
    }

    public function updatedEmployeesMayCorrectShifts(bool $value, UpdateTenantEmployeesMayCorrectShiftsAction $update): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('manageOrganisation', $tenant);

        $validated = Validator::make(
            ['time_employee_shift_corrections' => $value],
            UpdateTenantEmployeesMayCorrectShiftsRequest::ruleSet(),
        )->validate();

        $updated = $update->handle(
            $tenant,
            (bool) $validated['time_employee_shift_corrections'],
            (int) auth()->id(),
        );

        $this->employeesMayCorrectShifts = (bool) $updated->time_employee_shift_corrections;
    }

    public function updatedEmployeesMayManageScreens(bool $value, UpdateTenantEmployeesMayManageScreensAction $update): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('manageOrganisation', $tenant);

        $validated = Validator::make(
            ['employees_may_manage_screens' => $value],
            UpdateTenantEmployeesMayManageScreensRequest::ruleSet(),
        )->validate();

        $updated = $update->handle(
            $tenant,
            (bool) $validated['employees_may_manage_screens'],
            (int) auth()->id(),
        );

        $this->employeesMayViewSense = $updated->employeesMayViewSense();
        $this->employeesMayManageScreens = $updated->employeesMayManageScreens();
    }

    public function updatedPhotoAlbumEnabled(bool $value, UpdateTenantPhotoAlbumAction $update): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('manageOrganisation', $tenant);

        try {
            $updated = $update->handle($tenant, $value, (int) auth()->id());
        } catch (\InvalidArgumentException) {
            $this->photoAlbumEnabled = false;

            return;
        }

        $this->photoAlbumEnabled = (bool) $updated->photo_album_enabled;
    }

    public function updatedCameraPhotosStaffEnabled(bool $value, UpdateTenantCameraPhotosStaffAction $update): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('manageOrganisation', $tenant);

        try {
            $updated = $update->handle($tenant, $value, (int) auth()->id());
        } catch (\InvalidArgumentException) {
            $this->cameraPhotosStaffEnabled = false;

            return;
        }

        $this->cameraPhotosStaffEnabled = $updated->cameraPhotosStaffEnabled();
    }

    public function updatedBackofficePhoneLogin(bool $value, DecideTenantPhoneLoginAction $decide): void
    {
        $tenant = $this->resolveTenant();
        $user = auth()->user();
        if (! $tenant instanceof Tenant || ! $user instanceof User) {
            return;
        }

        $this->authorize('manageOrganisation', $tenant);

        $decide->handle($tenant, $value, (int) $user->id);
        $this->backofficePhoneLogin = (bool) $tenant->fresh()->backoffice_phone_login_enabled;
    }

    public function updatedTranslationsEnabled(bool $value, UpdateTenantTranslationsAction $update): void
    {
        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return;
        }

        $this->authorize('manageOrganisation', $tenant);

        $updated = $update->handle($tenant, $value, (int) auth()->id());
        $this->translationsEnabled = $updated->translationsEnabled();
    }

    public function loadConfigOverview(AdminHealthService $healthService): void
    {
        abort_unless($this->resolveTenant() instanceof Tenant, 403);

        $this->authorize('viewAny', Location::class);

        if ($this->configOverviewLoaded) {
            return;
        }

        $this->configOverviewLoaded = true;
        $this->configIssueCount = $healthService->issueCount();
    }

    public function render(AdminHealthService $healthService)
    {
        $tenant = $this->resolveTenant();

        $configSummary = $this->configOverviewLoaded
            ? $healthService->summary()
            : null;

        return view('livewire.pages.settings', [
            'configSummary' => $configSummary,
            'themeChoices' => UiTheme::choices(),
            'organisationLogoUrl' => $this->organisationLogoPreviewUrl(),
            'portalBackgroundUrl' => $this->portalBackgroundPreviewUrl(),
            'shellBackgroundUrl' => $this->shellBackgroundPreviewUrl(),
            'organisationTenant' => $tenant instanceof Tenant
                ? $tenant->fresh()->load('qrStickerSheetSettings')
                : null,
            'qrStickerTenantLogoChoices' => QrStickerTenantLogoPlacement::choices(),
            'qrBrandingPreviewDataUrl' => $this->resolveQrBrandingPreviewDataUrl(),
            'qrPrintableBackgroundPresets' => QrPrintablePageBackgroundPreset::uiChoices(),
            'hasTimeModule' => $tenant instanceof Tenant && $tenant->hasTimeModule(),
            'availablePresenceScopes' => PresenceComplianceScope::availableCases(),
            'presenceComplianceRequested' => $tenant instanceof Tenant && $tenant->presenceComplianceRequested(),
            'checkmateMode' => $tenant instanceof Tenant && $tenant->checkmateMode(),
            // Zelfde voorwaarde als de menulink API & webhooks; Checkmate heeft die pagina niet.
            'showApiLink' => auth()->user()->can('viewAny', WebhookEndpoint::class)
                && ! ($tenant instanceof Tenant && $tenant->checkmateMode()),
        ]);
    }

    /** Alleen bij render — nooit als public Livewire-state (base64 > 1 MB breekt requests). */
    private function resolveQrBrandingPreviewDataUrl(): ?string
    {
        if (! $this->canUpdateTenantBranding) {
            return null;
        }

        $tenant = $this->resolveTenant();
        if (! $tenant instanceof Tenant) {
            return null;
        }

        $tenant = $tenant->fresh()->load('qrStickerSheetSettings');
        $averySetting = $tenant->qrStickerSheetSetting(QrStickerSheetTemplate::Avery62x89R);
        $printableSetting = $tenant->qrStickerSheetSetting(QrStickerSheetTemplate::printablePageSettings());

        $backgroundPathOverride = $averySetting?->backgroundAbsolutePath()
            ?? $printableSetting?->backgroundAbsolutePath()
            ?? QrPrintablePageBackground::absolutePathForPresetKey($this->qrBrandingBackgroundPreset);

        return app(RenderBrandedQrStickerPreviewAction::class)->handle(
            $tenant,
            BrandedQrStickerPreviewData::fromLivewireForm(
                $this->qrBrandingHeaderText,
                $this->qrBrandingTenantLogo,
                $this->qrBrandingTenantAddress,
            ),
            $averySetting,
            $backgroundPathOverride,
        );
    }

    private function fillOrganisationFromTenant(Tenant $tenant): void
    {
        $this->orgName = trim((string) $tenant->name);
        $this->orgEmail = (string) ($tenant->email ?? '');
        $this->orgPhone = (string) ($tenant->phone ?? '');
        $this->orgStreet = (string) ($tenant->street ?? '');
        $this->orgHouseNumber = (string) ($tenant->house_number ?? '');
        $this->orgPostalCode = (string) ($tenant->postal_code ?? '');
        $this->orgCity = (string) ($tenant->city ?? '');
        $this->orgCountryCode = $tenant->country_code
            ? strtoupper((string) $tenant->country_code)
            : '';
        $this->customThemeActive = (bool) $tenant->custom_theme_active;
        $this->customThemeBg = $tenant->custom_theme_bg ?? '#e7e8ec';
        $this->customThemeBtn = $tenant->custom_theme_btn ?? '#059669';
        $this->presenceComplianceEnabled = (bool) $tenant->presence_compliance_enabled;
        $this->timeRequireWorkerPin = (bool) $tenant->time_require_worker_pin;
        $this->timeWorkerPasskeys = (bool) ($tenant->time_worker_passkeys ?? true);
        $this->backofficePhoneLogin = (bool) $tenant->backoffice_phone_login_enabled;
        $this->loginAlertEnabled = (bool) $tenant->login_alert_enabled;
        $this->loginAlertStart = (string) ($tenant->login_alert_start ?: '22:00');
        $this->loginAlertEnd = (string) ($tenant->login_alert_end ?: '06:00');
        $this->timeGpsOnClock = (bool) $tenant->time_gps_on_clock;
        $this->timeGpsVisits = (bool) $tenant->time_gps_visits;
        $this->timeEvacuationList = (bool) $tenant->time_evacuation_list;
        $this->timeBackofficeClock = (bool) $tenant->time_backoffice_clock;
        $this->timeTeamRoster = (bool) ($tenant->time_team_roster ?? true);
        $this->timeRosterEnabled = (bool) ($tenant->time_roster_enabled ?? true);
        $this->timeAllowExternalWorkers = (bool) $tenant->time_allow_external_workers;
        $this->timeClockReminders = (bool) ($tenant->time_clock_reminders ?? true);
        $this->timeClockReminderMinutes = (string) $tenant->clockReminderMinutes();
        $this->timeWorkerLockoutRelease = (string) $tenant->workerLockoutRelease()->value;
        $this->customersOnLocation = $tenant->customersOnLocation();
        $this->timeGpsVisitRadiusMeters = $tenant->time_gps_visit_radius_meters
            ? (string) $tenant->time_gps_visit_radius_meters
            : (string) config('time.gps_visit_radius_meters', 50);
        $this->presenceComplianceScope = (string) ($tenant->presence_compliance_scope
            ?? PresenceComplianceScope::CiaoCleaning->value);
        $this->enterpriseNumber = (string) ($tenant->enterprise_number ?? '');
        $this->foreignVatNumber = (string) ($tenant->foreign_vat_number ?? '');
        $this->portalBackgroundStockPreset = TenantPortalBackground::stockPresetKeyFromPath(
            $tenant->portal_background_path,
        ) ?? '';
        $this->shellBackgroundStockPreset = TenantPortalBackground::stockPresetKeyFromPath(
            $tenant->shell_background_path,
        ) ?? (TenantPortalBackground::isPublicAssetPath($tenant->shell_background_path)
            ? $tenant->shell_background_path
            : '');
        $tenant->loadMissing('qrStickerSheetSettings');
        $sheetSetting = $tenant->qrStickerSheetSetting(QrStickerSheetTemplate::Avery62x89R);
        $layout = BrandedQrStickerLayoutConfig::fromSetting($sheetSetting);

        $printableSetting = $tenant->qrStickerSheetSetting(QrStickerSheetTemplate::printablePageSettings());
        $printableLayout = BrandedQrStickerLayoutConfig::fromSetting($printableSetting);

        $this->qrBrandingHeaderText = (string) ($sheetSetting?->header_text ?? $printableSetting?->header_text ?? '');
        $this->qrBrandingTenantLogo = $printableLayout->tenantLogoPlacement()->value;
        $this->qrBrandingTenantAddress = $printableLayout->tenantAddressPlacement()->value;
        $this->qrBrandingBackgroundPreset = QrPrintablePageBackgroundPreset::presetKeyFromSetting($printableSetting);

        if ($printableLayout->usesDefaults() && ! $layout->usesDefaults()) {
            $this->qrBrandingTenantLogo = $layout->tenantLogoPlacement()->value;
            $this->qrBrandingTenantAddress = $layout->tenantAddressPlacement()->value;
        }
    }

    private function resolveTenant(): ?Tenant
    {
        $user = auth()->user();
        if ($user->tenant instanceof Tenant) {
            return $user->tenant;
        }

        if ($user->is_superuser && SupportTenantContext::isActive()) {
            return Tenant::query()->find(SupportTenantContext::activeTenantId());
        }

        return null;
    }
}
