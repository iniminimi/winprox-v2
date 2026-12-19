<?php

namespace App\Livewire\Public;

use App\Actions\Customers\CreateCustomerWithLocationAction;
use App\Actions\Customers\SuggestCustomerNameMatchesAction;
use App\Actions\Notifications\ListWorkerNotificationsAction;
use App\Actions\Notifications\MarkWorkerNotificationsReadAction;
use App\Actions\PhotoAlbum\ResolveWorkerClockPointAlbumUnitAction;
use App\Actions\Portal\ConfirmWorkerIconAction;
use App\Actions\Portal\FindWorkerPhoneReleaseNoticeAction;
use App\Actions\Portal\SyncWorkerOpenTaskBaselineAction;
use App\Actions\Portal\TeamleaderReleaseWorkerClockDeviceAction;
use App\Actions\Tasks\CompleteTaskAction;
use App\Actions\Tasks\RoundTaskCompletionAction;
use App\Actions\Tasks\SkipRoundStopAction;
use App\Actions\Tasks\StartTaskAction;
use App\Actions\Team\MarkTeamLibraryOpenedAction;
use App\Actions\Time\AcknowledgeTimeRosterViewAction;
use App\Actions\Time\AssertClockPointTaskVisitAction;
use App\Actions\Time\AssertClockPointUnitVisitAction;
use App\Actions\Time\AssertWorkerClockDeviceAction;
use App\Actions\Time\CancelAbsenceRequestAction;
use App\Actions\Time\ClockInAction;
use App\Actions\Time\ClockOutAction;
use App\Actions\Time\CollectAbsenceClockInAttentionAction;
use App\Actions\Time\ConfirmWorkerClockPinAction;
use App\Actions\Time\EndWorkBreakAction;
use App\Actions\Time\EndWorkVisitAction;
use App\Actions\Time\FindOpenWorkShiftForWorkerAction;
use App\Actions\Time\ListOpenTimeRosterAction;
use App\Actions\Time\ListPublishedLocationRosterAction;
use App\Actions\Time\ListPublishedWorkerRosterAction;
use App\Actions\Time\ListTeamRosterSheetPdfOptionsAction;
use App\Actions\Time\ListWorkDestinationsForWorkerAction;
use App\Actions\Time\ListWorkerAbsenceRequestsAction;
use App\Actions\Time\ListWorkerHoursAction;
use App\Actions\Time\LogBlockedClockPointQrAttemptAction;
use App\Actions\Time\RequestAbsenceAction;
use App\Actions\Time\ResolveClockPointPortalTokenAction;
use App\Actions\Time\ResolveRosterMonthAction;
use App\Actions\Time\ResolveWorkerPortalRosterAlertsAction;
use App\Actions\Time\SetWorkerClockPinAction;
use App\Actions\Time\SetWorkerClockRemindersAction;
use App\Actions\Time\StartWorkBreakAction;
use App\Actions\Time\StartWorkVisitAction;
use App\Actions\Time\SuggestNearbyClockUnitsAction;
use App\Actions\Time\TransferOpenWorkShiftToClockPointAction;
use App\Actions\Time\ShowWorkerOverviewAction;
use App\Actions\Time\WorkerLeaveBalanceAction;
use App\Actions\Time\WorkerRecupBalanceAction;
use App\Actions\Units\RecordUnitCheckAndApplyTasksAction;
use App\Actions\Units\ResolveOpenUnitTaskForCheckAction;
use App\Data\Time\LeaveBalance;
use App\Data\Time\RequestAbsenceData;
use App\Data\Units\RecordUnitCheckData;
use App\Enums\ClockDeviceRefusalReason;
use App\Enums\ClockSource;
use App\Enums\PortalRosterClockAlert;
use App\Enums\ShiftTypeKind;
use App\Enums\TaskStatus;
use App\Enums\TeamLibraryKind;
use App\Enums\UnitCheckResult;
use App\Enums\UnitCheckSource;
use App\Enums\WorkerNotificationType;
use App\Http\Requests\Esg\RecordEsgMeasurementRequest;
use App\Http\Requests\Public\CompletePortalTaskRequest;
use App\Http\Requests\Time\AcknowledgeTimeRosterViewRequest;
use App\Http\Requests\Time\ListWorkerHoursRequest;
use App\Http\Requests\Time\RequestAbsenceRequest;
use App\Http\Requests\Time\SetWorkerClockRemindersRequest;
use App\Http\Requests\Time\WorkerClockPinRequest;
use App\Http\Requests\Units\RecordUnitCheckRequest;
use App\Livewire\Components\HelpChat;
use App\Livewire\Concerns\ManagesPortalMessages;
use App\Livewire\Concerns\ManagesPortalUnitAlbum;
use App\Livewire\Concerns\PortalTeamleaderManageWorkers;
use App\Livewire\Concerns\PortalTeamleaderRelease;
use App\Livewire\Concerns\StoresPortalFlashMessage;
use App\Livewire\Concerns\SwitchesPortalUiTheme;
use App\Models\AbsenceRequest;
use App\Models\ClockPoint;
use App\Models\Customer;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\ShiftType;
use App\Models\Task;
use App\Models\TeamAnnouncement;
use App\Models\TeamDocument;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\Worker;
use App\Models\WorkerDevice;
use App\Models\WorkShift;
use App\Support\Checkmate\CheckmateMode;
use App\Support\Portal\ClockPointScanGrant;
use App\Support\Portal\PortalEntryToken;
use App\Support\Portal\TimePortalData;
use App\Support\Portal\WorkerDeviceSession;
use App\Support\Portal\WorkerIcon;
use App\Support\Portal\WorkerIconGuard;
use App\Support\Portal\WorkerVerification;
use App\Support\Push\WorkerPushScreen;
use App\Support\Qr\InvalidQrResponse;
use App\Support\ResolveAppLocale;
use App\Support\Tenancy;
use App\Support\Time\ClockPointPortalTokenResolution;
use App\Support\Time\TimeModuleAccess;
use App\Support\Time\WorkDurationFormatter;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Time-portaal (Clock Point QR): in-/uitklokken, pauze, eigen uren.
 * Taken en inspectiestops afhandelen alleen met GPS-werkbezoek op die locatie.
 */
#[Layout('components.layouts.public', ['showAssistant' => true])]
#[Title('WinProx')]
class TimePortal extends Component
{
    use ManagesPortalMessages;
    use ManagesPortalUnitAlbum;
    use PortalTeamleaderManageWorkers;
    use PortalTeamleaderRelease;
    use StoresPortalFlashMessage;
    use SwitchesPortalUiTheme;
    use WithFileUploads;

    public string $token;

    public int $clockPointId;

    public int $tenantId;

    public string $clockPointName = '';

    public string $locale = 'nl';

    public ?string $inactiveReasonKey = null;

    public string $first_name = '';

    public string $last_name = '';

    public string $sign_in_icon_slug = '';

    public bool $showRegisterForm = false;

    public string $selected_icon_slug = '';

    public string $pin_code = '';

    public bool $ownDeviceReleaseOffered = false;

    public string $pin_code_confirm = '';

    public ?string $clockGpsLatitude = null;

    public ?string $clockGpsLongitude = null;

    /** @var list<array{unit_id: ?int, location_id: int, unit_name: string, location_name: string, distance_meters: int}> */
    public array $nearbyClockUnits = [];

    public bool $nearbyClockUnitsLoaded = false;

    public ?int $completingTaskId = null;

    public string $completingNote = '';

    /** @var array<int, TemporaryUploadedFile> */
    public array $completingPhotos = [];

    public ?string $completingEsgValueNumeric = null;

    public ?bool $completingEsgValueBoolean = null;

    public string $completingEsgValueString = '';

    public string $completingEsgValueJson = '';

    /** @var list<string> */
    public array $completingEsgValueMultiChoice = [];

    public ?string $completingRecordedAt = null;

    public ?int $checkingUnitId = null;

    public string $checkResult = '';

    public ?float $checkLatitude = null;

    public ?float $checkLongitude = null;

    public ?string $checkCheckedAt = null;

    /** @var list<string> */
    public array $checkChecklistItems = [];

    public string $checkDescription = '';

    /** @var array<int, TemporaryUploadedFile> */
    public array $checkPhotos = [];

    public ?int $skipRoundTaskId = null;

    public string $skipReason = '';

    #[Locked]
    public bool $rosterAckOpen = false;

    #[Locked]
    public bool $rosterListOpen = false;

    #[Locked]
    public bool $hoursListOpen = false;

    /** Opbouw van het urensaldo, binnen Mijn overzicht. */
    #[Locked]
    public bool $hoursBreakdownOpen = false;

    #[Locked]
    public bool $scheduleListOpen = false;

    #[Locked]
    public bool $teamScheduleOpen = false;

    /** Gekozen locatie voor de PDF van het teamrooster (gecontroleerd in de Action). */
    public int $teamPdfLocationId = 0;

    #[Locked]
    public bool $absenceListOpen = false;

    #[Locked]
    public bool $teamleaderOpen = false;

    #[Locked]
    public bool $teamDocumentsOpen = false;

    #[Locked]
    public bool $teamAnnouncementsOpen = false;

    /** Albumfoto's voor het lokaal waar deze Clock Point hangt. */
    public bool $albumOpen = false;

    /** @var list<int> */
    #[Locked]
    public array $freshAnnouncementIds = [];

    public string $absenceKind = 'leave';

    public ?int $absenceShiftTypeId = null;

    public bool $absenceHalfDay = false;

    public string $absenceDateFrom = '';

    public string $absenceDateTo = '';

    public string $absenceDescription = '';

    /** @var array<int, mixed> */
    public array $absencePhotos = [];

    public string $scheduleMonth = '';

    /** Week-start (maandag, Y-m-d) van het getoonde teamrooster. */
    public string $teamScheduleWeek = '';

    /** @var list<string> Y-m-d dagen met een ongelezen rooster-wijziging */
    public array $scheduleChangedDates = [];

    public ?string $schedulePublishedFrom = null;

    public string $hoursMonth = '';

    public bool $rosterAcknowledged = false;

    /** Baseline alleen bij openen/login synchen — niet bij elke wire:poll. */
    public bool $taskBaselineSyncedThisVisit = false;

    public bool $homescreenHelpOpen = false;

    /** Scherm dat een push-tik wil openen. Blijft staan tot de uitvoerder aangemeld is. */
    public string $openScreen = '';

    // Checkmate: "nieuwe klant onderweg" — klant (bestaand kiezen of nieuw)
    // + werkadres in één flow; GPS-pin komt van de gsm.
    public bool $customerFormOpen = false;

    /** '0' of leeg = nieuwe klant aanmaken; anders bestaande customer_id. */
    public string $customerId = '0';

    public string $customerName = '';

    public string $customerContactName = '';

    public string $customerEmail = '';

    public string $customerPhone = '';

    public string $customerLocationName = '';

    public string $customerStreet = '';

    public string $customerHouseNumber = '';

    public string $customerPostalCode = '';

    public string $customerCity = '';

    public string $customerDdt = '';

    /** @var list<array{id: int, name: string}> */
    public array $customerNameMatches = [];

    /**
     * Vaste portaallink die het adres van een roterende scherm-QR in de browser
     * vervangt: herladen of terugkeren opent dan niet de verlopen QR.
     */
    protected ?string $canonicalPortalUrl = null;

    public function mount(string $token): void
    {
        $resolution = app(ResolveClockPointPortalTokenAction::class)->handle($token);

        if ($resolution->status === ClockPointPortalTokenResolution::STATUS_NOT_FOUND) {
            InvalidQrResponse::abort();
        }

        $clockPoint = $resolution->clockPoint;
        if ($clockPoint === null) {
            InvalidQrResponse::abort();
        }

        if ($resolution->status === ClockPointPortalTokenResolution::STATUS_BLOCKED) {
            // Een geïnstalleerde app kan nog het verlopen scherm-adres openen.
            // Alleen de aanmeldroute gaat door naar de vaste link, zonder scan.
            if ($resolution->historyToken === null && request()->routeIs('public.time-portal.cp')) {
                $homeToken = (string) $clockPoint->qr_token;
                if ($homeToken !== '' && $homeToken !== $token) {
                    throw new HttpResponseException(new RedirectResponse(
                        route('public.time-portal.cp', ['token' => $homeToken]),
                    ));
                }
            }

            Tenancy::actAs($clockPoint->tenant_id);
            app(LogBlockedClockPointQrAttemptAction::class)->handle(
                $clockPoint,
                $token,
                $resolution->historyToken,
            );

            if ($resolution->historyToken !== null) {
                // Oude sticker na vernieuwing — die blijft dood; de worker
                // scant de actuele sticker ter plaatse.
                InvalidQrResponse::abort(['messageKey' => 'qr.invalid.message_sticker']);
            }

            // Verlopen scherm-QR (oude foto/screenshot): wel een uitweg naar
            // het portaal op de vaste link — dezelfde toegang als /cp geeft.
            $homeToken = (string) $clockPoint->qr_token;
            InvalidQrResponse::abort([
                'messageKey' => 'qr.invalid.message_display',
                'portalHomeUrl' => $homeToken !== ''
                    ? route('public.time-portal.cp', ['token' => $homeToken])
                    : null,
            ]);
        }

        $this->token = $token;
        $this->clockPointId = $clockPoint->id;
        $this->tenantId = $clockPoint->tenant_id;
        $this->clockPointName = $clockPoint->name;

        Tenancy::actAs($this->tenantId);

        $this->inactiveReasonKey = TimePortalData::clockPointInactiveReasonKey($clockPoint);

        $this->syncLocaleFromRequest();
        $open = (string) request()->query('open', '');
        $this->openScreen = WorkerPushScreen::isOpen($open) ? $open : '';

        // De entry-token kan een roterende scherm-QR zijn die na ~30s verloopt
        // terwijl het portaal openstaat. Deze marker houdt die sessie bruikbaar.
        PortalEntryToken::grant($token, $clockPoint->id);

        if ($this->inactiveReasonKey === null && $this->entryGrantsPunchScan()) {
            ClockPointScanGrant::grant($this->clockPointId);
        }

        $homeToken = (string) $clockPoint->qr_token;
        if ($resolution->status === ClockPointPortalTokenResolution::STATUS_CURRENT
            && request()->routeIs('public.time-portal')
            && $homeToken !== ''
            && $homeToken !== $token) {
            $this->canonicalPortalUrl = route('public.time-portal.cp', ['token' => $homeToken]);
        }
    }

    public function booted(): void
    {
        // Identiteit elke request opnieuw afleiden van de portal-token (het
        // enige bewijs van toegang). Livewire public props zijn
        // client-muteerbaar en mogen nooit zelf de tenant-scope bepalen.
        $resolution = app(ResolveClockPointPortalTokenAction::class)->handle($this->token);
        $clockPoint = $resolution->clockPoint;

        if ($clockPoint === null || ! $resolution->isUsable()) {
            // Roterende scherm-QR's verlopen terwijl de pagina openstaat
            // (wire:poll om de 30s). Een eerder geldige entry houdt dan over.
            $entryPointId = PortalEntryToken::clockPointId($this->token);
            $clockPoint = $entryPointId !== null
                ? ClockPoint::withoutGlobalScope('tenant')->find($entryPointId)
                : null;

            if ($clockPoint === null) {
                InvalidQrResponse::abort();
            }
        }

        $this->clockPointId = $clockPoint->id;
        $this->tenantId = $clockPoint->tenant_id;

        Tenancy::actAs($this->tenantId);
        app()->setLocale($this->locale);
        $this->enforceClockDeviceForVerifiedSession();
    }

    public function switchLocale(string $locale): void
    {
        if (! in_array($locale, ResolveAppLocale::portalLocales(), true)) {
            return;
        }

        session(['locale' => $locale]);
        Cookie::queue(ResolveAppLocale::COOKIE_NAME, $locale, ResolveAppLocale::COOKIE_MINUTES);
        $this->locale = $locale;
        app()->setLocale($this->locale);
        $this->refreshPortalFlash();
        $this->dispatch('portal-locale-changed')->to(HelpChat::class);
    }

    public function identifyWorker(): void
    {
        if ($this->activeClockPoint() === null) {
            return;
        }

        $this->validate([
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
        ], [
            'first_name.required' => __('portal.worker.errors.name_required'),
            'last_name.required' => __('portal.worker.errors.name_required'),
        ]);

        $identity = WorkerDeviceSession::resolveIdentityForTenant(
            $this->tenantId,
            $this->first_name,
            $this->last_name,
            $this->activeClockPoint()?->location_id !== null ? (int) $this->activeClockPoint()->location_id : null,
        );

        if ($identity['status'] === 'ambiguous') {
            $this->addError('identify', __('portal.worker.errors.identify_ambiguous'));

            return;
        }

        if ($identity['status'] === 'not_found') {
            $this->addError('identify', __('portal.worker.errors.identify_unknown'));

            return;
        }

        if ($identity['status'] === 'claimable') {
            $worker = $identity['worker'] ?? null;
            if ($this->tenantRequiresPin() && $worker instanceof Worker) {
                WorkerDeviceSession::bindRememberedWorkerForTenant($worker);
                $this->showRegisterForm = false;
                $this->sign_in_icon_slug = '';
                $this->pin_code = '';
                $this->pin_code_confirm = '';
                $this->ownDeviceReleaseOffered = false;
                $this->resetErrorBag(['identify', 'sign_in_icon_slug', 'selected_icon_slug', 'pin_code', 'pin_code_confirm']);

                return;
            }

            $this->showRegisterForm = true;
            $this->selected_icon_slug = '';
            $this->resetErrorBag(['identify', 'sign_in_icon_slug', 'selected_icon_slug']);

            return;
        }

        $worker = $identity['worker'] ?? null;
        if ($worker === null) {
            $this->addError('identify', __('portal.worker.errors.identify_unknown'));

            return;
        }

        WorkerDeviceSession::bindRememberedWorkerForTenant($worker);
        $this->showRegisterForm = false;
        $this->sign_in_icon_slug = '';
        $this->pin_code = '';
        $this->pin_code_confirm = '';
        $this->ownDeviceReleaseOffered = false;
        $this->resetErrorBag(['identify', 'sign_in_icon_slug', 'selected_icon_slug', 'pin_code', 'pin_code_confirm']);
    }

    public function showRegister(): void
    {
        if ($this->activeClockPoint() === null || TimePortalData::openRegistrationTeam($this->tenantId) === null) {
            return;
        }

        $this->showRegisterForm = true;
        $this->selected_icon_slug = '';
        $this->resetErrorBag(['selected_icon_slug', 'identify']);
    }

    public function cancelRegistration(): void
    {
        $this->showRegisterForm = false;
        $this->selected_icon_slug = '';
        $this->resetErrorBag(['selected_icon_slug', 'identify']);
    }

    public function completeOnboarding(): void
    {
        if ($this->activeClockPoint() === null) {
            return;
        }

        $validated = $this->validate([
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'selected_icon_slug' => ['required', 'string', Rule::in(WorkerIcon::SLUGS)],
        ], [
            'first_name.required' => __('portal.worker.errors.name_required'),
            'last_name.required' => __('portal.worker.errors.name_required'),
            'selected_icon_slug.required' => __('portal.worker.errors.icon_required'),
            'selected_icon_slug.in' => __('portal.worker.errors.icon_required'),
        ]);

        $team = $this->resolveOnboardingTeam($validated['first_name'], $validated['last_name']);
        if ($team === null) {
            $this->addError('identify', __('portal.worker.errors.identify_unknown'));

            return;
        }

        $result = WorkerDeviceSession::registerWorkerForTeam(
            $team,
            $validated['first_name'],
            $validated['last_name'],
            $validated['selected_icon_slug'],
        );

        $worker = $result['worker'];
        WorkerDeviceSession::bindRememberedWorkerForTenant($worker);

        if ($this->tenantRequiresPin()) {
            $this->reset(['selected_icon_slug', 'showRegisterForm', 'sign_in_icon_slug']);
            $this->clearPortalFlash();
            $this->taskBaselineSyncedThisVisit = false;

            return;
        }

        if (! $this->markPortalVerified($worker)) {
            return;
        }

        $this->reset(['first_name', 'last_name', 'selected_icon_slug', 'showRegisterForm', 'sign_in_icon_slug']);
        $this->portalFlash('portal.team.onboarding_done');
        $this->taskBaselineSyncedThisVisit = false;
        app(SyncWorkerOpenTaskBaselineAction::class)->handle($worker);
        $this->taskBaselineSyncedThisVisit = true;
    }

    public function signOut(): void
    {
        $verified = $this->verifiedWorker();
        $team = $verified?->team;
        if ($team !== null) {
            WorkerVerification::clearForTeam((int) $team->id);
        }

        $this->forgetPortalSignInState();
    }

    public function dismissPasskeyOffer(): void
    {
        $worker = $this->verifiedWorker();
        if ($worker !== null) {
            session()->put('wp_passkey_offer_dismissed_'.(int) $worker->id, true);
        }
    }

    public function openHomescreenHelp(): void
    {
        if (! $this->clockPointOffersHomescreenShortcut()) {
            return;
        }

        $this->homescreenHelpOpen = true;
    }

    public function closeHomescreenHelp(): void
    {
        $this->homescreenHelpOpen = false;
    }

    private function forgetPortalSignInState(): void
    {
        $this->taskBaselineSyncedThisVisit = false;
        $this->reset(['first_name', 'last_name', 'sign_in_icon_slug', 'selected_icon_slug', 'showRegisterForm', 'pin_code', 'pin_code_confirm', 'ownDeviceReleaseOffered', 'rosterAckOpen', 'rosterListOpen', 'hoursListOpen', 'hoursBreakdownOpen', 'hoursMonth', 'rosterAcknowledged', 'scheduleListOpen', 'scheduleMonth', 'scheduleChangedDates', 'schedulePublishedFrom', 'teamScheduleOpen', 'teamScheduleWeek', 'teamPdfLocationId', 'absenceListOpen', 'absenceKind', 'absenceShiftTypeId', 'absenceDateFrom', 'absenceDateTo', 'absenceHalfDay', 'absenceDescription', 'completingTaskId', 'checkingUnitId', 'skipRoundTaskId', 'flashMessage', 'flashMessageKey', 'flashMessageReplace', 'homescreenHelpOpen', 'teamleaderOpen', 'teamDocumentsOpen', 'teamAnnouncementsOpen', 'openScreen', 'messagesOpen', 'messagesWith', 'messagesContactsOpen', 'messageDescription']);
        $this->resetErrorBag(['identify', 'sign_in_icon_slug', 'selected_icon_slug', 'pin_code', 'pin_code_confirm', 'rosterAcknowledged']);
    }

    public function openRoster(): void
    {
        if ($this->authorizedWorker() === null || $this->activeClockPoint() === null) {
            return;
        }

        try {
            TimeModuleAccess::assertEnabledForTenantId($this->tenantId);
        } catch (InvalidArgumentException) {
            return;
        }

        if (! TimePortalData::tenantAllowsEvacuationList($this->tenantId)) {
            return;
        }

        $this->hoursListOpen = false;
        $this->scheduleListOpen = false;
        $this->teamScheduleOpen = false;
        $this->absenceListOpen = false;
        $this->teamleaderOpen = false;
        $this->closeWorkerLibrary();
        $this->rosterAckOpen = true;
        $this->rosterListOpen = false;
        $this->rosterAcknowledged = false;
        $this->resetErrorBag(['rosterAcknowledged']);
    }

    public function openHours(): void
    {
        if ($this->authorizedWorker() === null || $this->activeClockPoint() === null) {
            return;
        }

        try {
            TimeModuleAccess::assertEnabledForTenantId($this->tenantId);
        } catch (InvalidArgumentException) {
            return;
        }

        $this->closeRoster();
        $this->scheduleListOpen = false;
        $this->teamScheduleOpen = false;
        $this->absenceListOpen = false;
        $this->teamleaderOpen = false;
        $this->closeWorkerLibrary();
        $this->hoursMonth = now()->format('Y-m');
        $this->hoursBreakdownOpen = false;
        $this->hoursListOpen = true;
    }

    public function closeHours(): void
    {
        $this->hoursListOpen = false;
        $this->hoursBreakdownOpen = false;
    }

    public function openHoursBreakdown(): void
    {
        if ($this->hoursListOpen) {
            $this->hoursBreakdownOpen = true;
        }
    }

    public function closeHoursBreakdown(): void
    {
        $this->hoursBreakdownOpen = false;
    }

    public function openAlbum(): void
    {
        if (! $this->workerMayUsePhotoAlbum()) {
            return;
        }

        $this->closeRoster();
        $this->hoursListOpen = false;
        $this->scheduleListOpen = false;
        $this->teamScheduleOpen = false;
        $this->absenceListOpen = false;
        $this->teamleaderOpen = false;
        $this->customerFormOpen = false;
        $this->checkingUnitId = null;
        $this->closeWorkerLibrary();
        $this->clearPortalFlash();
        $this->prepareAlbumPhotoForm();
        $this->albumOpen = true;
    }

    public function closeAlbum(): void
    {
        $this->albumOpen = false;
        $this->albumPhotos = [];
        $this->resetErrorBag(['albumPhotos']);
    }

    public function openSchedule(
        ListWorkerNotificationsAction $listNotifications,
        MarkWorkerNotificationsReadAction $markRead,
        ResolveRosterMonthAction $resolveMonth,
        ListPublishedWorkerRosterAction $listSchedule,
    ): void {
        $worker = $this->authorizedWorker();
        if ($worker === null || $this->activeClockPoint() === null) {
            return;
        }

        try {
            TimeModuleAccess::assertEnabledForTenantId($this->tenantId);
        } catch (InvalidArgumentException) {
            return;
        }

        if (! $this->rosterOn()) {
            return;
        }

        $this->closeRoster();
        $this->hoursListOpen = false;
        $this->teamScheduleOpen = false;
        $this->absenceListOpen = false;
        $this->teamleaderOpen = false;
        $this->closeWorkerLibrary();

        $unread = $listNotifications->handle(
            $worker,
            $this->tenantId,
            [WorkerNotificationType::RosterPublished, WorkerNotificationType::RosterChanged, WorkerNotificationType::RosterCorrected],
            true,
        );
        // Spring naar de meldingsmaand enkel als daar published diensten
        // staan; een lege meldingsmaand leek op een verdwenen rooster en een
        // lege huidige maand verstopt het net gemelde rooster.
        $this->scheduleMonth = now()->startOfMonth()->toDateString();
        $cursor = ($unread[0] ?? null)?->target->cursor;
        if ($cursor !== null) {
            [$candidate] = $resolveMonth->handle($cursor);
            if ($candidate->format('Y-m') !== now()->format('Y-m')
                && $listSchedule->handle($worker, $this->tenantId, $candidate->toDateString(), $this->locale)->entries !== []) {
                $this->scheduleMonth = $candidate->toDateString();
            }
        }

        // De badge naast "Mijn rooster" telt deze meldingen — markeer de
        // betrokken dagen zodat de teller zichtbaar iets betekent.
        $this->scheduleChangedDates = collect($unread)
            ->reject(fn ($item) => $item->type === WorkerNotificationType::RosterPublished)
            ->map(fn ($item) => $item->target->cursor)
            ->unique()
            ->values()
            ->all();
        $this->schedulePublishedFrom = collect($unread)
            ->first(fn ($item) => $item->type === WorkerNotificationType::RosterPublished)
            ?->target->cursor;

        $markRead->handle($worker, $this->tenantId, [WorkerNotificationType::RosterPublished, WorkerNotificationType::RosterChanged, WorkerNotificationType::RosterCorrected]);
        $this->scheduleListOpen = true;
    }

    public function closeSchedule(): void
    {
        $this->scheduleListOpen = false;
        $this->scheduleChangedDates = [];
        $this->schedulePublishedFrom = null;
    }

    public function openTeamSchedule(): void
    {
        if ($this->authorizedWorker() === null || $this->activeClockPoint() === null) {
            return;
        }

        try {
            TimeModuleAccess::assertEnabledForTenantId($this->tenantId);
        } catch (InvalidArgumentException) {
            return;
        }

        if (! $this->rosterOn() || ! $this->teamScheduleEnabled()) {
            return;
        }

        $this->closeRoster();
        $this->hoursListOpen = false;
        $this->scheduleListOpen = false;
        $this->absenceListOpen = false;
        $this->teamleaderOpen = false;
        $this->closeWorkerLibrary();
        $this->teamScheduleWeek = now()->startOfWeek(Carbon::MONDAY)->toDateString();
        $this->teamScheduleOpen = true;
    }

    public function closeTeamSchedule(): void
    {
        $this->teamScheduleOpen = false;
    }

    public function previousTeamScheduleWeek(): void
    {
        $base = $this->teamScheduleWeek !== '' ? $this->teamScheduleWeek : now()->toDateString();
        $candidate = Carbon::parse($base)->subWeek()->startOfWeek(Carbon::MONDAY);
        $currentWeekStart = now()->startOfWeek(Carbon::MONDAY);
        if ($candidate->lt($currentWeekStart)) {
            return;
        }
        $this->teamScheduleWeek = $candidate->toDateString();
    }

    public function nextTeamScheduleWeek(): void
    {
        $base = $this->teamScheduleWeek !== '' ? $this->teamScheduleWeek : now()->toDateString();
        $this->teamScheduleWeek = Carbon::parse($base)->addWeek()->startOfWeek(Carbon::MONDAY)->toDateString();
    }

    public function thisTeamScheduleWeek(): void
    {
        $this->teamScheduleWeek = now()->startOfWeek(Carbon::MONDAY)->toDateString();
    }

    /**
     * Locatiescope voor het teamrooster: toegewezen locaties van de uitvoerder,
     * met de locatie van dit Clock Point als fallback voor vlinders.
     *
     * @return list<int>
     */
    private function teamScheduleLocationIds(Worker $worker): array
    {
        $ids = $worker->locations()->pluck('locations.id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            $pointLocation = (int) ($this->activeClockPoint()?->location_id ?? 0);
            if ($pointLocation > 0) {
                $ids = [$pointLocation];
            }
        }

        return $ids;
    }

    /**
     * Ondertekende link naar de PDF van het maandblad: de locatie komt uit
     * de toegelaten locaties van deze uitvoerder.
     */
    private function teamSheetPdfUrl(int $locationId, string $month): string
    {
        return URL::temporarySignedRoute('portal.team-sheet.pdf', now()->addHours(2), [
            'tenant' => $this->tenantId,
            'location' => $locationId,
            'month' => $month,
            'locale' => in_array($this->locale, (array) config('locales.portal', []), true) ? $this->locale : (string) config('locales.default', 'nl'),
        ]);
    }

    private function teamScheduleEnabled(): bool
    {
        if ($this->checkmateModeActive() || ! $this->rosterOn()) {
            return false;
        }

        return (bool) (Tenant::query()->find($this->tenantId)?->time_team_roster ?? false);
    }

    private function rosterOn(): bool
    {
        return TimeModuleAccess::rosterEnabledForTenantId($this->tenantId);
    }

    public function openAbsence(): void
    {
        if ($this->authorizedWorker() === null || $this->activeClockPoint() === null) {
            return;
        }

        try {
            TimeModuleAccess::assertEnabledForTenantId($this->tenantId);
        } catch (InvalidArgumentException) {
            return;
        }

        if (! $this->rosterOn()) {
            return;
        }

        $this->closeRoster();
        $this->hoursListOpen = false;
        $this->scheduleListOpen = false;
        $this->teamScheduleOpen = false;
        $this->teamleaderOpen = false;
        $this->closeWorkerLibrary();
        $today = now()->toDateString();
        $this->absenceKind = ShiftTypeKind::Leave->value;
        $this->absenceShiftTypeId = $this->defaultRequestableAbsenceTypeId();
        $this->absenceDateFrom = $today;
        $this->absenceDateTo = $today;
        $this->absenceDescription = '';
        $this->absenceHalfDay = false;
        $this->absencePhotos = [];
        $this->resetErrorBag(['absenceKind', 'absenceShiftTypeId', 'absenceDateFrom', 'absenceDateTo', 'absenceDescription', 'absenceHalfDay', 'absencePhotos']);
        $this->absenceListOpen = true;
        $this->dispatch('wp-prepare-photo-inputs');
    }

    public function updatedAbsenceShiftTypeId(): void
    {
        $this->absenceHalfDay = false;
        $type = $this->requestableAbsenceType((int) ($this->absenceShiftTypeId ?? 0));
        $this->absenceKind = $type?->kind->value ?? ShiftTypeKind::Leave->value;
        if ($type?->kind->limitsAbsenceToSingleDay() && $this->absenceDateFrom !== '') {
            $this->absenceDateTo = $this->absenceDateFrom;
        }
        $this->resetErrorBag(['absenceShiftTypeId', 'absenceHalfDay', 'absenceKind', 'absenceDateFrom', 'absenceDateTo']);
    }

    public function closeAbsence(): void
    {
        $this->absenceListOpen = false;
        $this->absencePhotos = [];
        $this->dispatch('wp-clear-photo-previews');
    }

    public function removeAbsencePhoto(int $index): void
    {
        if (isset($this->absencePhotos[$index])) {
            array_splice($this->absencePhotos, $index, 1);
        }
    }

    public function openTeamleader(): void
    {
        if ($this->portalTeamleaderWorker() === null || $this->activeClockPoint() === null) {
            return;
        }

        $this->closeRoster();
        $this->hoursListOpen = false;
        $this->scheduleListOpen = false;
        $this->teamScheduleOpen = false;
        $this->absenceListOpen = false;
        $this->customerFormOpen = false;
        $this->closeWorkerLibrary();
        $this->teamleaderOpen = true;
    }

    public function closeTeamleader(): void
    {
        $this->teamleaderOpen = false;
    }

    public function submitAbsence(RequestAbsenceAction $requestAbsence): void
    {
        $worker = $this->authorizedWorker();
        if ($worker === null || $this->activeClockPoint() === null || ! $this->rosterOn()) {
            return;
        }

        $this->validate(
            [
                'absenceShiftTypeId' => ['required', 'integer'],
                'absenceDateFrom' => RequestAbsenceRequest::rulesFor()['date_from'],
                'absenceDateTo' => ['required', 'date_format:Y-m-d', 'after_or_equal:absenceDateFrom'],
                'absenceDescription' => RequestAbsenceRequest::rulesFor()['description'],
                'absencePhotos' => ['nullable', 'array', 'max:'.RequestAbsenceAction::MAX_PHOTOS],
                'absencePhotos.*' => ['image', 'max:10240'],
            ],
            [
                'absenceDateFrom.after_or_equal' => __('time.absence.errors.date_in_past'),
                'absenceDateTo.after_or_equal' => __('time.absence.errors.range_inverted'),
                'absenceShiftTypeId.required' => __('time.absence.errors.shift_type_required'),
                'absencePhotos.max' => __('time.absence.errors.photos_max'),
                'absencePhotos.*.image' => __('time.absence.errors.photos_image'),
                'absencePhotos.*.max' => __('time.absence.errors.photos_size'),
            ],
            [
                'absenceShiftTypeId' => __('time.portal.absence.shift_type'),
                'absenceDateFrom' => __('time.portal.absence.date_from'),
                'absenceDateTo' => __('time.portal.absence.date_to'),
                'absenceDescription' => __('time.portal.absence.description'),
                'absencePhotos' => __('time.portal.absence.photos_add'),
            ],
        );

        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant === null) {
            return;
        }

        $type = $this->requestableAbsenceType((int) $this->absenceShiftTypeId);
        if ($type === null) {
            $this->addError('absenceShiftTypeId', __('time.absence.errors.shift_type_required'));

            return;
        }

        $this->absenceKind = $type->kind->value;

        try {
            $requestAbsence->handle(
                $tenant,
                $worker,
                new RequestAbsenceData(
                    $type->kind,
                    $this->absenceDateFrom,
                    $this->absenceDateTo,
                    $this->absenceDescription !== '' ? $this->absenceDescription : null,
                    $this->absenceHalfDay,
                    (int) $type->id,
                    array_values($this->absencePhotos),
                ),
            );
        } catch (InvalidArgumentException $e) {
            $field = match ($e->getMessage()) {
                'no_shift_type', 'invalid_kind' => 'absenceShiftTypeId',
                'photos_max' => 'absencePhotos',
                default => 'absenceDateFrom',
            };
            $this->addError($field, __('time.absence.errors.'.$e->getMessage()));

            return;
        }

        $this->absenceDescription = '';
        $this->absenceHalfDay = false;
        $this->absencePhotos = [];
        $this->absenceShiftTypeId = $this->defaultRequestableAbsenceTypeId();
        $this->dispatch('wp-clear-photo-previews');
        $this->portalFlash('time.portal.absence.submitted');
    }

    public function cancelAbsence(int $id, CancelAbsenceRequestAction $cancel): void
    {
        $worker = $this->authorizedWorker();
        if ($worker === null || $this->activeClockPoint() === null) {
            return;
        }

        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant === null) {
            return;
        }

        $request = AbsenceRequest::query()
            ->where('tenant_id', $this->tenantId)
            ->where('worker_id', $worker->id)
            ->find($id);

        if ($request === null) {
            return;
        }

        try {
            $cancel->handle($tenant, $worker, $request);
        } catch (InvalidArgumentException $e) {
            $this->portalFlash('time.absence.errors.'.$e->getMessage());

            return;
        }

        $this->portalFlash('time.portal.absence.cancelled');
    }

    public function previousScheduleMonth(ResolveRosterMonthAction $resolveMonth): void
    {
        if (! $this->scheduleListOpen) {
            return;
        }

        [$start] = $resolveMonth->handle($this->scheduleMonth !== '' ? $this->scheduleMonth : now()->toDateString());
        $this->scheduleMonth = $start->subMonthNoOverflow()->startOfMonth()->toDateString();
    }

    public function nextScheduleMonth(ResolveRosterMonthAction $resolveMonth): void
    {
        if (! $this->scheduleListOpen) {
            return;
        }

        [$start] = $resolveMonth->handle($this->scheduleMonth !== '' ? $this->scheduleMonth : now()->toDateString());
        $this->scheduleMonth = $start->addMonthNoOverflow()->startOfMonth()->toDateString();
    }

    public function previousHoursMonth(): void
    {
        if (! $this->hoursListOpen) {
            return;
        }

        $start = $this->hoursMonthStart();
        if ($start === null) {
            return;
        }

        $this->hoursMonth = $start->subMonth()->format('Y-m');
    }

    public function nextHoursMonth(): void
    {
        if (! $this->hoursListOpen) {
            return;
        }

        $start = $this->hoursMonthStart();
        if ($start === null) {
            return;
        }

        $next = $start->addMonth()->startOfMonth();
        if ($next->gt(now()->startOfMonth())) {
            return;
        }

        $this->hoursMonth = $next->format('Y-m');
    }

    public function closeRoster(): void
    {
        $this->rosterAckOpen = false;
        $this->rosterListOpen = false;
        $this->rosterAcknowledged = false;
        $this->resetErrorBag(['rosterAcknowledged']);
    }

    public function acknowledgeRoster(AcknowledgeTimeRosterViewAction $acknowledge): void
    {
        $worker = $this->authorizedWorker();
        if ($worker === null || ! $this->rosterAckOpen) {
            return;
        }

        $this->validate(
            ['rosterAcknowledged' => AcknowledgeTimeRosterViewRequest::rulesFor()['acknowledged']],
            ['rosterAcknowledged.accepted' => AcknowledgeTimeRosterViewRequest::messagesFor()['acknowledged.accepted']],
        );

        try {
            $acknowledge->handle($worker, $this->tenantId);
        } catch (InvalidArgumentException) {
            return;
        }

        $this->rosterAckOpen = false;
        $this->rosterListOpen = true;
    }

    public function setClockReminders(bool $enabled, SetWorkerClockRemindersAction $set): void
    {
        $worker = $this->authorizedWorker();
        if ($worker === null) {
            return;
        }

        $validated = Validator::make(
            ['clock_reminders' => $enabled],
            SetWorkerClockRemindersRequest::rulesFor(),
        )->validate();

        try {
            $set->handle($worker, $this->tenantId, (bool) $validated['clock_reminders']);
        } catch (InvalidArgumentException) {
            return;
        }
    }

    public function signInWithIcon(): void
    {
        if ($this->activeClockPoint() === null) {
            return;
        }

        $deviceWorker = $this->rememberedWorkerForTenant();
        if ($deviceWorker === null) {
            return;
        }

        $team = $deviceWorker->team;
        if ($team === null) {
            return;
        }

        if (WorkerIconGuard::isBlocked($team)) {
            $this->sign_in_icon_slug = '';
            $this->addError('sign_in_icon_slug', __('portal.worker.errors.blocked'));

            return;
        }

        $this->validate(
            ['sign_in_icon_slug' => ['required', 'string', Rule::in(WorkerIcon::SLUGS)]],
            ['sign_in_icon_slug.required' => __('portal.worker.errors.icon_required'), 'sign_in_icon_slug.in' => __('portal.worker.errors.icon_required')],
        );

        $worker = WorkerVerification::confirmIconForWorker($team, $deviceWorker, $this->sign_in_icon_slug);

        if ($worker === null) {
            WorkerIconGuard::recordFailedAttempt($team);
            $this->sign_in_icon_slug = '';
            $this->addFailedSignInError($team);

            return;
        }

        if (! $this->bindClockDeviceAfterVerify($worker)) {
            // Teamleader met vastzittende gsm (bv. browserdata gewist) mag de
            // eigen koppeling vrijgeven — icoon blijft staan als bevestiging.
            if ($worker->is_teamleader && $worker->clock_device_id !== null) {
                $this->ownDeviceReleaseOffered = true;
            } else {
                $this->sign_in_icon_slug = '';
            }

            return;
        }

        $this->sign_in_icon_slug = '';
        $this->taskBaselineSyncedThisVisit = false;
        app(SyncWorkerOpenTaskBaselineAction::class)->handle($worker);
        $this->taskBaselineSyncedThisVisit = true;
    }

    public function completePinSetup(SetWorkerClockPinAction $setPin): void
    {
        if ($this->activeClockPoint() === null || ! $this->tenantRequiresPin()) {
            return;
        }

        $deviceWorker = $this->rememberedWorkerForTenant();
        if ($deviceWorker === null) {
            return;
        }

        $this->validate(WorkerClockPinRequest::setupRulesFor(), WorkerClockPinRequest::messagesFor());

        try {
            $setPin->handle($deviceWorker, $this->pin_code, $this->tenantId);
        } catch (InvalidArgumentException) {
            $this->addError('pin_code', __('portal.worker.errors.pin_invalid'));

            return;
        }

        if (! $this->markPortalVerified($deviceWorker->fresh())) {
            $this->pin_code = '';
            $this->pin_code_confirm = '';

            return;
        }

        $this->pin_code = '';
        $this->pin_code_confirm = '';
        $this->portalFlash('portal.worker.pin_set');
        $this->taskBaselineSyncedThisVisit = false;
        app(SyncWorkerOpenTaskBaselineAction::class)->handle($deviceWorker);
        $this->taskBaselineSyncedThisVisit = true;
    }

    public function signInWithPin(ConfirmWorkerClockPinAction $confirmPin): void
    {
        if ($this->activeClockPoint() === null || ! $this->tenantRequiresPin()) {
            return;
        }

        $deviceWorker = $this->rememberedWorkerForTenant();
        if ($deviceWorker === null) {
            return;
        }

        $team = $deviceWorker->team;
        if ($team === null) {
            return;
        }

        if (WorkerIconGuard::isBlocked($team)) {
            $this->pin_code = '';
            $this->addError('pin_code', __('portal.worker.errors.blocked'));

            return;
        }

        $this->validate(WorkerClockPinRequest::verifyRulesFor(), WorkerClockPinRequest::messagesFor());

        $worker = $confirmPin->handle($deviceWorker, $this->pin_code, $this->tenantId);
        if ($worker === null) {
            WorkerIconGuard::recordFailedAttempt($team);
            $this->pin_code = '';
            if (WorkerIconGuard::isBlocked($team)) {
                $this->addError('pin_code', __('portal.worker.errors.blocked'));
            } else {
                $this->addError('pin_code', __('portal.worker.errors.pin_wrong'));
            }

            return;
        }

        if (! $this->markPortalVerified($worker)) {
            // Zie signInWithIcon: eigen gsm vrijgeven is voorbehouden aan de
            // teamleader; de correcte pin blijft staan als bevestiging.
            if ($worker->is_teamleader && $worker->clock_device_id !== null) {
                $this->ownDeviceReleaseOffered = true;
            } else {
                $this->pin_code = '';
            }

            return;
        }

        $this->pin_code = '';
        $this->taskBaselineSyncedThisVisit = false;
        app(SyncWorkerOpenTaskBaselineAction::class)->handle($worker);
        $this->taskBaselineSyncedThisVisit = true;
    }

    /**
     * Gewiste browserdata of nieuwe gsm: de teamleader is geïdentificeerd en heeft
     * icoon/pin juist bevestigd, maar dit toestel is niet gekoppeld. Na een tweede
     * bevestiging wordt de oude koppeling vrijgegeven en dit toestel gebonden.
     */
    public function releaseOwnClockDevice(TeamleaderReleaseWorkerClockDeviceAction $releaseDevice): void
    {
        $worker = $this->rememberedWorkerForTenant();
        $team = $worker?->team;

        if (! $this->ownDeviceReleaseOffered
            || $worker === null
            || $team === null
            || ! $worker->is_teamleader
            || $worker->clock_device_id === null) {
            return;
        }

        $pinMode = $this->tenantRequiresPin();
        $field = $pinMode ? 'pin_code' : 'sign_in_icon_slug';

        if (WorkerIconGuard::isBlocked($team)) {
            $this->ownDeviceReleaseOffered = false;
            $this->addError($field, __('portal.worker.errors.blocked'));

            return;
        }

        if ($pinMode) {
            $this->validate(WorkerClockPinRequest::verifyRulesFor(), WorkerClockPinRequest::messagesFor());
            $confirmed = app(ConfirmWorkerClockPinAction::class)->handle($worker, $this->pin_code, $this->tenantId);
        } else {
            $this->validate(
                ['sign_in_icon_slug' => ['required', 'string', Rule::in(WorkerIcon::SLUGS)]],
                ['sign_in_icon_slug.required' => __('portal.worker.errors.icon_required'), 'sign_in_icon_slug.in' => __('portal.worker.errors.icon_required')],
            );
            $confirmed = app(ConfirmWorkerIconAction::class)->handle($team, $worker, $this->sign_in_icon_slug);
        }

        if ($confirmed === null) {
            WorkerIconGuard::recordFailedAttempt($team);
            $this->ownDeviceReleaseOffered = false;
            $this->sign_in_icon_slug = '';
            $this->pin_code = '';
            $this->addError($field, WorkerIconGuard::isBlocked($team)
                ? __('portal.worker.errors.blocked')
                : __($pinMode ? 'portal.worker.errors.pin_wrong' : 'portal.worker.errors.icon_wrong'));

            return;
        }

        try {
            $releaseDevice->handle($team, $confirmed, $confirmed);
        } catch (InvalidArgumentException) {
            $this->ownDeviceReleaseOffered = false;
            $this->addError($field, __('portal.teamleader.errors.cannot_release'));

            return;
        }

        if (! $this->markPortalVerified($confirmed->fresh())) {
            $this->ownDeviceReleaseOffered = false;
            $this->sign_in_icon_slug = '';
            $this->pin_code = '';

            return;
        }

        $this->ownDeviceReleaseOffered = false;
        $this->sign_in_icon_slug = '';
        $this->pin_code = '';
        $this->portalFlash('portal.teamleader.device_self_released');
        $this->taskBaselineSyncedThisVisit = false;
        app(SyncWorkerOpenTaskBaselineAction::class)->handle($confirmed);
        $this->taskBaselineSyncedThisVisit = true;
    }

    public function clockIn(FindOpenWorkShiftForWorkerAction $findShift): void
    {
        $worker = $this->authorizedWorker();
        $clockPoint = $this->activeClockPoint();
        if ($worker === null || $clockPoint === null) {
            return;
        }

        $openShift = $findShift->handle($worker);
        if ($openShift !== null && $openShift->isPresentAtSamePlace($clockPoint)) {
            $this->portalFlash('time.portal.errors.already_clocked_in');

            return;
        }

        if (! $this->requirePunchScanGrant()) {
            return;
        }

        $this->punchInOrTransfer($worker, $clockPoint, $openShift);
    }

    /**
     * Voer de prik van deze scan uit: verplaatsen bij een open dienst elders,
     * anders een nieuwe open dienst starten. Consumeert de scan-grant.
     */
    private function punchInOrTransfer(Worker $worker, ClockPoint $clockPoint, ?WorkShift $openShift): void
    {
        if ($openShift !== null) {
            try {
                [$device, $token] = $this->clockDeviceContext($worker);
                app(TransferOpenWorkShiftToClockPointAction::class)->handle($worker, $clockPoint, $device, null, true, $token);
                ClockPointScanGrant::consume((int) $clockPoint->id);
                $this->portalFlash('time.portal.transferred');
            } catch (InvalidArgumentException $e) {
                $this->flashPunchError($e);
            }

            return;
        }

        try {
            [$device, $token] = $this->clockDeviceContext($worker);
            [$lat, $lng] = $this->consumeClockGps();
            app(ClockInAction::class)->handle(
                $worker,
                $clockPoint,
                $device,
                null,
                ClockSource::ClockPointQr,
                true,
                $token,
                $lat,
                $lng,
            );
            ClockPointScanGrant::consume((int) $clockPoint->id);
            $this->portalFlash('time.portal.clock.clocked_in_at_tenant', [
                'tenant' => (string) (Tenant::query()->whereKey($this->tenantId)->value('name') ?? ''),
                'time' => now()->format('H:i'),
            ]);
        } catch (InvalidArgumentException $e) {
            $this->flashPunchError($e);
        }
    }

    private function flashPunchError(InvalidArgumentException $e): void
    {
        if ($this->flashClockDeviceError($e)) {
            return;
        }
        if ($e->getMessage() === 'shift_already_open') {
            $this->portalFlash('time.portal.errors.already_clocked_in');

            return;
        }
        if ($e->getMessage() === 'clock_gps_required') {
            $this->portalFlash('time.portal.errors.clock_gps_required');
        }
    }

    public function reportMissingClockGps(): void
    {
        $this->portalFlash('time.portal.errors.clock_gps_required');
    }

    public function transferToThisClockPoint(TransferOpenWorkShiftToClockPointAction $transfer, FindOpenWorkShiftForWorkerAction $findShift): void
    {
        $worker = $this->authorizedWorker();
        $clockPoint = $this->activeClockPoint();
        if ($worker === null || $clockPoint === null) {
            return;
        }

        if (! $this->requirePunchScanGrant()) {
            return;
        }

        $openShift = $findShift->handle($worker);
        if ($openShift === null) {
            $this->portalFlash('time.portal.errors.not_clocked_in');

            return;
        }

        if ($openShift->isPresentAtSamePlace($clockPoint)) {
            $this->portalFlash('time.portal.errors.already_clocked_in');

            return;
        }

        try {
            [$device, $token] = $this->clockDeviceContext($worker);
            $transfer->handle($worker, $clockPoint, $device, null, true, $token);
            ClockPointScanGrant::consume((int) $clockPoint->id);
            $this->portalFlash('time.portal.transferred');
        } catch (InvalidArgumentException $e) {
            if ($this->flashClockDeviceError($e)) {
                return;
            }
            if ($e->getMessage() === 'shift_already_open') {
                $this->portalFlash('time.portal.errors.already_clocked_in');
            }
        }
    }

    public function clockOut(ClockOutAction $clockOut): void
    {
        $worker = $this->authorizedWorker();
        $clockPoint = $this->activeClockPoint();
        if ($worker === null || $clockPoint === null) {
            return;
        }

        if (! $this->requirePunchScanGrant()) {
            return;
        }

        try {
            [$device, $token] = $this->clockDeviceContext($worker);
            $clockOut->handle($worker, $clockPoint, null, ClockSource::ClockPointQr, true, $device, $token);
            ClockPointScanGrant::consume((int) $clockPoint->id);
            $this->portalFlash('time.portal.clock.clocked_out_at', [
                'time' => now()->format('H:i'),
            ]);
        } catch (InvalidArgumentException $e) {
            if ($this->flashClockDeviceError($e)) {
                return;
            }
            if ($e->getMessage() === 'shift_not_open') {
                $this->portalFlash('time.portal.errors.not_clocked_in');
            }
        }
    }

    public function refreshNearbyClockUnits(mixed $latitude, mixed $longitude, SuggestNearbyClockUnitsAction $suggest): void
    {
        $worker = $this->authorizedWorker();
        if ($worker === null) {
            return;
        }

        $lat = $this->parseVisitGps($latitude);
        $lng = $this->parseVisitGps($longitude);
        if ($lat === null || $lng === null) {
            $this->portalFlash('time.portal.errors.visit_gps_required');

            return;
        }

        try {
            $this->nearbyClockUnits = array_map(
                fn ($row) => $row->toArray(),
                $suggest->handle($worker, $lat, $lng),
            );
            $this->nearbyClockUnitsLoaded = true;
        } catch (InvalidArgumentException $e) {
            $this->flashVisitError($e);
        }
    }

    public function startWorkVisit(int $unitId, mixed $latitude, mixed $longitude, StartWorkVisitAction $startVisit, ?int $locationId = null): void
    {
        $worker = $this->authorizedWorker();
        if ($worker === null) {
            return;
        }

        $lat = $this->parseVisitGps($latitude);
        $lng = $this->parseVisitGps($longitude);
        if ($lat === null || $lng === null) {
            $this->portalFlash('time.portal.errors.visit_gps_required');

            return;
        }

        // locationId blijft de laatste parameter. PHP ziet `= null` niet zolang
        // er daarna nog een verplichte Action staat, en Livewire geeft dan 500
        // als Safari of de nabije-unitknop het id weglaat.
        $place = null;
        if ($unitId > 0) {
            $place = Unit::query()
                ->where('tenant_id', $this->tenantId)
                ->whereKey($unitId)
                ->first();
        } elseif ($locationId !== null && $locationId > 0) {
            $place = Location::query()
                ->where('tenant_id', $this->tenantId)
                ->whereKey($locationId)
                ->first();
        }

        if ($place === null) {
            $this->portalFlash('time.portal.errors.visit_unit_out_of_range');

            return;
        }

        try {
            $startVisit->handle($worker, $place, $lat, $lng);
            $this->nearbyClockUnits = [];
            $this->nearbyClockUnitsLoaded = false;
            $this->portalFlash('time.portal.visit_started');
        } catch (InvalidArgumentException $e) {
            $this->flashVisitError($e);
        }
    }

    public function endWorkVisit(mixed $latitude, mixed $longitude, EndWorkVisitAction $endVisit): void
    {
        $worker = $this->authorizedWorker();
        if ($worker === null) {
            return;
        }

        $lat = $this->parseVisitGps($latitude);
        $lng = $this->parseVisitGps($longitude);
        if ($lat === null || $lng === null) {
            $this->portalFlash('time.portal.errors.visit_gps_required');

            return;
        }

        try {
            $endVisit->handle($worker, required: true, latitude: $lat, longitude: $lng);
            $this->portalFlash('time.portal.visit_ended');
        } catch (InvalidArgumentException $e) {
            $this->flashVisitError($e);
        }
    }

    public function openCustomerForm(): void
    {
        if ($this->authorizedWorker() === null || ! $this->checkmateModeActive()) {
            return;
        }

        $this->resetCustomerForm();
        $this->teamleaderOpen = false;
        $this->closeWorkerLibrary();
        $this->customerFormOpen = true;
    }

    public function openTeamDocuments(): void
    {
        $worker = $this->authorizedWorker();
        if ($worker === null) {
            return;
        }

        $this->closeRoster();
        $this->hoursListOpen = false;
        $this->scheduleListOpen = false;
        $this->teamScheduleOpen = false;
        $this->absenceListOpen = false;
        $this->teamleaderOpen = false;
        $this->customerFormOpen = false;
        $this->teamAnnouncementsOpen = false;
        $this->teamDocumentsOpen = true;
    }

    public function closeTeamDocuments(): void
    {
        $this->teamDocumentsOpen = false;
    }

    public function openTeamAnnouncements(MarkTeamLibraryOpenedAction $markOpened): void
    {
        $worker = $this->authorizedWorker();
        if ($worker === null) {
            return;
        }

        $this->freshAnnouncementIds = $markOpened->handle($worker, $this->tenantId, TeamLibraryKind::Announcements);
        $this->closeRoster();
        $this->hoursListOpen = false;
        $this->scheduleListOpen = false;
        $this->teamScheduleOpen = false;
        $this->absenceListOpen = false;
        $this->teamleaderOpen = false;
        $this->customerFormOpen = false;
        $this->teamDocumentsOpen = false;
        $this->teamAnnouncementsOpen = true;
    }

    public function closeTeamAnnouncements(): void
    {
        $this->teamAnnouncementsOpen = false;
        $this->freshAnnouncementIds = [];
    }

    private function closeWorkerLibrary(): void
    {
        $this->teamDocumentsOpen = false;
        $this->teamAnnouncementsOpen = false;
        $this->freshAnnouncementIds = [];
    }

    private function applyOpenScreen(bool $rosterEnabled): void
    {
        if ($this->openScreen === '' || $this->verifiedWorker() === null) {
            return;
        }

        $screen = $this->openScreen;
        $this->openScreen = '';

        match ($screen) {
            WorkerPushScreen::SCHEDULE => $rosterEnabled ? $this->openSchedule(
                app(ListWorkerNotificationsAction::class),
                app(MarkWorkerNotificationsReadAction::class),
                app(ResolveRosterMonthAction::class),
                app(ListPublishedWorkerRosterAction::class),
            ) : null,
            WorkerPushScreen::DOCUMENTS => $this->openTeamDocuments(),
            WorkerPushScreen::ANNOUNCEMENTS => $this->openTeamAnnouncements(app(MarkTeamLibraryOpenedAction::class)),
            WorkerPushScreen::ABSENCE => $rosterEnabled ? $this->openAbsence() : null,
            WorkerPushScreen::MESSAGES => $this->openMessages(),
            default => null,
        };
    }

    public function closeCustomerForm(): void
    {
        $this->customerFormOpen = false;
        $this->resetCustomerForm();
    }

    public function updatedCustomerName(SuggestCustomerNameMatchesAction $suggest): void
    {
        // updated*-hooks vuren op elke property-sync — zelfde gate als het
        // openen van het klantformulier, anders is dit een naam-oracle.
        if ($this->authorizedWorker() === null || ! $this->customerFormOpen) {
            $this->customerNameMatches = [];

            return;
        }

        $this->customerNameMatches = (int) $this->customerId > 0
            ? []
            : $suggest->handle($this->tenantId, $this->customerName)
                ->map(fn (Customer $customer) => [
                    'id' => (int) $customer->id,
                    'name' => (string) $customer->name,
                ])
                ->all();
    }

    public function updatedCustomerId(): void
    {
        $this->customerNameMatches = [];
    }

    public function submitCustomerLocation(
        mixed $latitude,
        mixed $longitude,
        CreateCustomerWithLocationAction $create,
    ): void {
        $worker = $this->authorizedWorker();
        if ($worker === null || ! $this->checkmateModeActive()) {
            return;
        }

        $lat = $this->parseVisitGps($latitude);
        $lng = $this->parseVisitGps($longitude);
        if ($lat === null || $lng === null) {
            $this->portalFlash('time.portal.errors.visit_gps_required');

            return;
        }

        $newCustomer = (int) $this->customerId <= 0;

        $validated = Validator::make(
            [
                'customer_id' => $newCustomer ? null : (int) $this->customerId,
                'customer_name' => $newCustomer ? $this->customerName : null,
                'contact_name' => $newCustomer ? $this->customerContactName : null,
                'email' => $newCustomer ? $this->customerEmail : null,
                'phone' => $newCustomer ? $this->customerPhone : null,
                'location_name' => $this->customerLocationName,
                'street' => $this->customerStreet,
                'house_number' => $this->customerHouseNumber,
                'postal_code' => $this->customerPostalCode,
                'city' => $this->customerCity,
                'contractual_relationship_reference' => $this->customerDdt,
            ],
            [
                'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
                'customer_name' => [$newCustomer ? 'required' : 'nullable', 'string', 'max:255'],
                'contact_name' => ['nullable', 'string', 'max:255'],
                'email' => ['nullable', 'email', 'max:255'],
                'phone' => ['nullable', 'string', 'max:64'],
                'location_name' => ['nullable', 'string', 'max:255'],
                'street' => ['nullable', 'string', 'max:255'],
                'house_number' => ['nullable', 'string', 'max:32'],
                'postal_code' => ['nullable', 'string', 'max:16'],
                'city' => ['nullable', 'string', 'max:255'],
                'contractual_relationship_reference' => ['nullable', 'regex:/^[A-HJ-NP-Z0-9]{13}$/'],
            ],
            [
                'customer_name.required' => __('customers.errors.name_required'),
                'customer_id.exists' => __('customers.errors.not_found'),
                'email.email' => __('customers.errors.email_invalid'),
                'contractual_relationship_reference.regex' => __('locations.errors.ddt_invalid'),
            ],
        )->validate();

        try {
            $result = $create->handle($worker, [...$validated, 'latitude' => $lat, 'longitude' => $lng]);
        } catch (InvalidArgumentException $e) {
            if ($e->getMessage() === 'customer_not_found') {
                $this->addError('customerId', __('customers.errors.not_found'));

                return;
            }

            if ($this->flashVisitError($e)) {
                return;
            }

            throw $e;
        }

        $this->closeCustomerForm();
        $this->portalFlash('time.portal.customer_saved');
    }

    private function checkmateModeActive(): bool
    {
        $tenant = Tenant::query()->find($this->tenantId);

        return CheckmateMode::isActive($tenant);
    }

    private function resetCustomerForm(): void
    {
        $this->customerId = '0';
        $this->customerName = '';
        $this->customerContactName = '';
        $this->customerEmail = '';
        $this->customerPhone = '';
        $this->customerLocationName = '';
        $this->customerStreet = '';
        $this->customerHouseNumber = '';
        $this->customerPostalCode = '';
        $this->customerCity = '';
        $this->customerDdt = '';
        $this->customerNameMatches = [];
        $this->resetErrorBag();
    }

    public function openClockPointUnitCheck(int $unitId, AssertClockPointUnitVisitAction $assertVisit): void
    {
        $worker = $this->authorizedWorker();
        $unit = $worker !== null ? $this->findClockPointUnit($worker, $unitId) : null;
        if ($unit === null) {
            return;
        }

        try {
            $assertVisit->handle($worker, $unit);
        } catch (InvalidArgumentException $e) {
            $this->flashVisitError($e);

            return;
        }

        $this->checkingUnitId = $unit->id;
        $this->resetClockPointUnitCheckForm();
        $visit = app(FindOpenWorkShiftForWorkerAction::class)->handle($worker)?->openVisit;
        $this->checkLatitude = $visit?->start_latitude;
        $this->checkLongitude = $visit?->start_longitude;
        $this->checkCheckedAt = now()->toIso8601String();
        $this->cancelCompleteTask();
        $this->dispatch('wp-prepare-photo-inputs');
    }

    public function closeClockPointUnitCheck(): void
    {
        $this->checkingUnitId = null;
        $this->resetClockPointUnitCheckForm();
        $this->closeSkipRoundStop();
        $this->dispatch('wp-clear-photo-previews');
    }

    public function removeCheckPhoto(int $index): void
    {
        if (isset($this->checkPhotos[$index])) {
            array_splice($this->checkPhotos, $index, 1);
        }
    }

    public function submitClockPointUnitCheck(
        string $resultValue,
        RecordUnitCheckAndApplyTasksAction $recordCheckAndApply,
        ResolveOpenUnitTaskForCheckAction $resolveOpenTask,
        AssertClockPointUnitVisitAction $assertVisit,
    ): void {
        $worker = $this->authorizedWorker();
        $unit = $worker !== null && $this->checkingUnitId !== null
            ? $this->findClockPointUnit($worker, $this->checkingUnitId)
            : null;
        if ($unit === null) {
            return;
        }

        try {
            $assertVisit->handle($worker, $unit);
        } catch (InvalidArgumentException $e) {
            $this->flashVisitError($e);

            return;
        }

        $this->checkResult = $resultValue;

        if (! $unit->allowsUnitChecks()) {
            $this->addError('checkResult', __('portal.worker.errors.no_permission'));

            return;
        }

        if ($this->checkCheckedAt === null || $this->checkCheckedAt === '') {
            $this->checkCheckedAt = now()->toIso8601String();
        }

        $this->validate(
            RecordUnitCheckRequest::portalRuleSet(),
            RecordUnitCheckRequest::portalValidationMessages(),
        );

        $checkedAtValidator = Validator::make(
            ['checkCheckedAt' => $this->checkCheckedAt],
            ['checkCheckedAt' => ['required', 'date']],
        );
        RecordUnitCheckRequest::assertPortalCheckedAt((string) $this->checkCheckedAt, $checkedAtValidator);
        if ($checkedAtValidator->fails()) {
            foreach ($checkedAtValidator->errors()->getMessages() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return;
        }

        $unit->loadMissing(['unitCheckList.items']);
        $result = UnitCheckResult::from($this->checkResult);
        $requiredLabels = $unit->unitCheckList?->is_active
            ? $unit->unitCheckList->items->pluck('label')->all()
            : [];
        $selectedLabels = array_values(array_unique(array_filter(
            array_map(static fn ($item) => is_string($item) ? trim($item) : '', $this->checkChecklistItems),
            static fn (string $label) => $label !== '',
        )));

        if ($result === UnitCheckResult::Ok && $requiredLabels !== []) {
            $missing = array_values(array_diff($requiredLabels, $selectedLabels));
            if ($missing !== []) {
                $this->addError('checkChecklistItems', __('portal.unit_check.errors.checklist_incomplete'));

                return;
            }
            $selectedLabels = $requiredLabels;
        } elseif ($requiredLabels !== []) {
            $selectedLabels = array_values(array_intersect($requiredLabels, $selectedLabels));
        } else {
            $selectedLabels = [];
        }

        $waitingRound = $result === UnitCheckResult::Ok
            ? $resolveOpenTask->findRoundWaitingOnEarlierStop($unit, $worker)
            : null;

        $recordCheckAndApply->handle(
            unit: $unit,
            data: new RecordUnitCheckData(
                result: $result,
                checkedAt: CarbonImmutable::parse((string) $this->checkCheckedAt),
                source: UnitCheckSource::Portal,
                latitude: $this->checkLatitude,
                longitude: $this->checkLongitude,
                checklistItems: $selectedLabels === [] ? null : $selectedLabels,
                description: trim($this->checkDescription),
                photos: $this->checkPhotos,
            ),
            tenantId: $this->tenantId,
            worker: $worker,
        );

        $this->closeClockPointUnitCheck();
        if ($waitingRound !== null) {
            $progress = app(RoundTaskCompletionAction::class)->progress($waitingRound);
            $this->portalFlash('portal.round.out_of_order', [
                'name' => $progress['next_unit_name'] ?? '—',
            ]);
        } elseif ($result === UnitCheckResult::NotOk) {
            $this->portalFlash('portal.unit_check.recorded_not_ok');
        } else {
            $this->portalFlash('portal.unit_check.recorded_ok');
        }
    }

    public function openSkipRoundStop(int $taskId): void
    {
        $worker = $this->authorizedWorker();
        $unit = $worker !== null && $this->checkingUnitId !== null
            ? $this->findClockPointUnit($worker, $this->checkingUnitId)
            : null;
        $task = $worker !== null ? $this->findClockPointRoundTask($worker, $taskId) : null;
        if ($unit === null || $task === null) {
            return;
        }

        $this->skipRoundTaskId = $task->id;
        $this->skipReason = '';
        $this->resetErrorBag(['skipReason']);
    }

    public function closeSkipRoundStop(): void
    {
        $this->skipRoundTaskId = null;
        $this->skipReason = '';
        $this->resetErrorBag(['skipReason']);
    }

    public function submitSkipRoundStop(SkipRoundStopAction $skipRoundStop, AssertClockPointUnitVisitAction $assertVisit): void
    {
        $worker = $this->authorizedWorker();
        $unit = $worker !== null && $this->checkingUnitId !== null
            ? $this->findClockPointUnit($worker, $this->checkingUnitId)
            : null;
        $task = $worker !== null && $this->skipRoundTaskId !== null
            ? $this->findClockPointRoundTask($worker, $this->skipRoundTaskId)
            : null;
        if ($unit === null || $task === null) {
            return;
        }

        try {
            $assertVisit->handle($worker, $unit);
        } catch (InvalidArgumentException $e) {
            $this->flashVisitError($e);

            return;
        }

        $skipRoundStop->handle($task, (int) $unit->id, $this->skipReason, $worker);
        $this->closeClockPointUnitCheck();
        $this->portalFlash('portal.round.skip_recorded');
    }

    public function startTask(int $taskId, StartTaskAction $startTask, AssertClockPointTaskVisitAction $assertVisit): void
    {
        $worker = $this->authorizedWorker();
        $task = $worker !== null ? $this->findClockPointTask($worker, $taskId) : null;
        if ($task === null) {
            return;
        }

        try {
            $assertVisit->handle($worker, $task);
        } catch (InvalidArgumentException $e) {
            $this->flashVisitError($e);

            return;
        }

        $startTask->handle($task, $worker);
        $this->cancelCompleteTask();
        $this->portalFlash('portal.worker.task_started');
    }

    public function beginCompleteTask(int $taskId, AssertClockPointTaskVisitAction $assertVisit): void
    {
        $worker = $this->authorizedWorker();
        $task = $worker !== null ? $this->findClockPointTask($worker, $taskId) : null;
        if ($task === null || ! $task->canComplete()) {
            return;
        }

        try {
            $assertVisit->handle($worker, $task);
        } catch (InvalidArgumentException $e) {
            $this->flashVisitError($e);

            return;
        }

        $this->completingTaskId = $task->id;
        $this->completingNote = '';
        $this->completingPhotos = [];
        $this->resetClockPointEsgFields();
        $this->completingRecordedAt = now()->toIso8601String();
        $this->dispatch('wp-prepare-photo-inputs');
    }

    public function cancelCompleteTask(): void
    {
        $this->completingTaskId = null;
        $this->completingNote = '';
        $this->completingPhotos = [];
        $this->resetClockPointEsgFields();
        $this->dispatch('wp-clear-photo-previews');
    }

    public function removeCompletingPhoto(int $index): void
    {
        if (isset($this->completingPhotos[$index])) {
            array_splice($this->completingPhotos, $index, 1);
        }
    }

    public function submitCompleteTask(
        CompleteTaskAction $completeTask,
        AssertClockPointTaskVisitAction $assertVisit,
    ): void {
        $worker = $this->authorizedWorker();
        if ($worker === null || $this->completingTaskId === null) {
            return;
        }

        $this->validate(
            CompletePortalTaskRequest::ruleSet(),
            CompletePortalTaskRequest::validationMessages(),
        );

        $task = $this->findClockPointTask($worker, $this->completingTaskId);
        if ($task === null) {
            return;
        }

        try {
            $assertVisit->handle($worker, $task);
        } catch (InvalidArgumentException $e) {
            $this->flashVisitError($e);

            return;
        }

        $task->loadMissing(['issue.esgIndicator']);
        $esgIndicator = $task->issue?->esgIndicator;
        $esgType = $esgIndicator?->type;

        $this->validate(
            CompletePortalTaskRequest::ruleSet($esgType),
            CompletePortalTaskRequest::validationMessages($esgType),
        );

        if ($esgType !== null) {
            if ($this->completingRecordedAt === null || $this->completingRecordedAt === '') {
                $this->completingRecordedAt = now()->toIso8601String();
            }
            $recordedAtValidator = Validator::make(
                ['completingRecordedAt' => $this->completingRecordedAt],
                ['completingRecordedAt' => ['required', 'date']],
            );
            RecordEsgMeasurementRequest::assertPortalRecordedAt((string) $this->completingRecordedAt, $recordedAtValidator);
            if ($recordedAtValidator->fails()) {
                foreach ($recordedAtValidator->errors()->getMessages() as $field => $messages) {
                    foreach ($messages as $message) {
                        $this->addError($field, $message);
                    }
                }

                return;
            }
        }

        $esgMeasurement = null;
        $clientTimestamp = null;
        if ($esgIndicator !== null && filled($this->completingRecordedAt)) {
            $esgMeasurement = RecordEsgMeasurementRequest::portalToData(
                $task->id,
                $esgIndicator,
                (string) $this->completingRecordedAt,
                [
                    'completingEsgValueNumeric' => $this->completingEsgValueNumeric,
                    'completingEsgValueBoolean' => $this->completingEsgValueBoolean,
                    'completingEsgValueString' => $this->completingEsgValueString,
                    'completingEsgValueJson' => $this->completingEsgValueJson,
                    'completingEsgValueMultiChoice' => $this->completingEsgValueMultiChoice,
                ],
            );
            $clientTimestamp = Carbon::parse((string) $this->completingRecordedAt);
        }

        try {
            $completeTask->handle(
                $task,
                $worker,
                $this->completingNote,
                $this->completingPhotos,
                $clientTimestamp,
                $esgMeasurement,
            );
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return;
        }

        $this->cancelCompleteTask();
        $this->portalFlash('portal.worker.task_completed');
    }

    public function startBreak(StartWorkBreakAction $startBreak, FindOpenWorkShiftForWorkerAction $findShift): void
    {
        $worker = $this->authorizedWorker();
        if ($worker === null) {
            return;
        }

        $shift = $findShift->handle($worker);
        if ($shift === null) {
            $this->portalFlash('time.portal.errors.not_clocked_in');

            return;
        }

        try {
            [$device, $token] = $this->clockDeviceContext($worker);
            $startBreak->handle($worker, $shift, true, $device, $token);
            $this->portalFlash('time.portal.break_started');
        } catch (InvalidArgumentException $e) {
            if ($this->flashClockDeviceError($e)) {
                return;
            }
            if ($e->getMessage() === 'break_already_open') {
                $this->portalFlash('time.portal.errors.break_already_open');
            }
            if ($e->getMessage() === 'break_already_taken') {
                $this->portalFlash('time.portal.errors.break_already_taken');
            }
        }
    }

    public function endBreak(EndWorkBreakAction $endBreak, FindOpenWorkShiftForWorkerAction $findShift): void
    {
        $worker = $this->authorizedWorker();
        if ($worker === null) {
            return;
        }

        $shift = $findShift->handle($worker);
        if ($shift === null) {
            $this->portalFlash('time.portal.errors.not_clocked_in');

            return;
        }

        try {
            [$device, $token] = $this->clockDeviceContext($worker);
            $endBreak->handle($worker, $shift, true, $device, $token);
            $this->portalFlash('time.portal.break_ended');
        } catch (InvalidArgumentException $e) {
            if ($this->flashClockDeviceError($e)) {
                return;
            }
            if ($e->getMessage() === 'break_not_open') {
                $this->portalFlash('time.portal.errors.break_not_open');
            }
        }
    }

    public function render(FindOpenWorkShiftForWorkerAction $findShift, SyncWorkerOpenTaskBaselineAction $syncBaseline, ListOpenTimeRosterAction $listRoster, ListWorkerHoursAction $listHours, ListPublishedWorkerRosterAction $listSchedule, ListPublishedLocationRosterAction $listTeamSchedule, ListTeamRosterSheetPdfOptionsAction $listTeamPdfOptions, ListWorkerNotificationsAction $listNotifications, ListWorkDestinationsForWorkerAction $listDestinations, ResolveWorkerPortalRosterAlertsAction $rosterAlerts, ListWorkerAbsenceRequestsAction $listAbsenceRequests, CollectAbsenceClockInAttentionAction $absenceClockIns)
    {
        app()->setLocale($this->locale);
        $this->refreshPortalFlash();

        $verifiedWorker = $this->verifiedWorker();
        $canAct = $verifiedWorker !== null;
        $team = $verifiedWorker?->team;

        if ($canAct && $verifiedWorker !== null && ! $this->taskBaselineSyncedThisVisit) {
            $syncBaseline->handle($verifiedWorker);
            $this->taskBaselineSyncedThisVisit = true;
        }

        $hasAnyWorkers = Worker::query()
            ->where('tenant_id', $this->tenantId)
            ->where('is_active', true)
            ->exists();

        $hasSignInWorkers = Worker::query()
            ->where('tenant_id', $this->tenantId)
            ->where('is_active', true)
            ->whereNotNull('field_icon_slug')
            ->where('field_icon_slug', '!=', '')
            ->exists();

        $openRegistrationTeam = TimePortalData::openRegistrationTeam($this->tenantId);
        $allowOpenRegistration = $openRegistrationTeam !== null;
        $registerOnly = $this->activeClockPoint() !== null
            && ! $canAct
            && ! $hasAnyWorkers
            && $allowOpenRegistration;

        $deviceWorker = null;
        if (! $canAct && ($hasSignInWorkers || $this->showRegisterForm || $this->tenantRequiresPin())) {
            $deviceWorker = $this->rememberedWorkerForTenant();
        }

        $iconBlocked = false;
        if (! $canAct && $deviceWorker?->team !== null) {
            $iconBlocked = WorkerIconGuard::isBlocked($deviceWorker->team);
        }

        $requirePin = $this->tenantRequiresPin();
        $showRegisterForm = $this->showRegisterForm && ! $registerOnly;
        $showIdentify = $this->activeClockPoint() !== null && ! $canAct && $hasAnyWorkers
            && $deviceWorker === null && ! $showRegisterForm && ! $registerOnly && ! $iconBlocked;
        $showPinSetup = $requirePin && $this->activeClockPoint() !== null && ! $canAct
            && $deviceWorker !== null && ! $deviceWorker->hasClockPin()
            && ! $showRegisterForm && ! $registerOnly && ! $iconBlocked;
        $phoneReleaseNotice = $showPinSetup && $deviceWorker !== null
            ? app(FindWorkerPhoneReleaseNoticeAction::class)->handle($deviceWorker)
            : null;
        $showPinVerify = $requirePin && $this->activeClockPoint() !== null && ! $canAct
            && $deviceWorker !== null && $deviceWorker->hasClockPin()
            && ! $showRegisterForm && ! $registerOnly && ! $iconBlocked;
        $showVerify = ! $requirePin && $this->activeClockPoint() !== null && ! $canAct && $hasSignInWorkers
            && $deviceWorker !== null && ! $showRegisterForm && ! $registerOnly && ! $iconBlocked;
        $showNoWorkers = $this->activeClockPoint() !== null && ! $canAct && ! $hasAnyWorkers
            && ! $registerOnly && ! $showRegisterForm && ! $iconBlocked;

        $tenantPasskeys = TimePortalData::tenantAllowsPasskeys($this->tenantId);
        $deviceWorkerHasPasskey = $tenantPasskeys && ($deviceWorker?->passkeyCredentials()->exists() ?? false);
        $showPasskeyEnroll = $tenantPasskeys
            && $canAct
            && $verifiedWorker !== null
            && ! $verifiedWorker->passkeyCredentials()->exists()
            && ! session()->has('wp_passkey_offer_dismissed_'.(int) $verifiedWorker->id);

        $openShift = null;
        $absenceClockInKind = null;
        if ($canAct && $verifiedWorker !== null && TimeModuleAccess::tenantHasModule(Tenant::query()->find($this->tenantId))) {
            $openShift = $findShift->handle($verifiedWorker);
            if ($openShift !== null) {
                $absenceClockInKind = $absenceClockIns->handle((int) $this->tenantId, collect([$openShift]))
                    ->first()
                    ?->absenceKind;
            }
        }
        $portalTenant = Tenant::query()->find($this->tenantId);
        $hasTimeModule = TimeModuleAccess::tenantHasModule($portalTenant);
        $timeRosterEnabled = TimeModuleAccess::rosterEnabled($portalTenant);
        if (! $timeRosterEnabled) {
            $this->scheduleListOpen = false;
            $this->teamScheduleOpen = false;
            $this->absenceListOpen = false;
        }
        $this->applyOpenScreen($timeRosterEnabled);
        $checkmateMode = CheckmateMode::isActive(Tenant::query()->find($this->tenantId));
        $lastClosedShift = ($canAct && $verifiedWorker !== null && $hasTimeModule && $openShift === null)
            ? TimePortalData::lastClosedShiftToday($verifiedWorker)
            : null;
        $evacuationList = ! $checkmateMode && TimePortalData::tenantAllowsEvacuationList($this->tenantId);
        $clockRemindersOffered = $canAct && $verifiedWorker !== null && ($portalTenant?->clockRemindersEnabled() ?? false);
        $gpsVisits = TimePortalData::tenantAllowsGpsWorkVisits($this->tenantId);
        $tasks = $canAct && $verifiedWorker !== null && ! $checkmateMode
            ? TimePortalData::openTasksForWorker($verifiedWorker)
            : collect();
        $checkingUnit = null;
        $clockPointUnitCheckList = null;
        $clockPointUnitCheckListItems = collect();
        $clockPointRoundTask = null;
        $clockPointRoundProgress = null;
        $clockPointIsNextStop = false;
        if ($canAct && $verifiedWorker !== null && ! $checkmateMode && $this->checkingUnitId !== null) {
            $checkingUnit = $this->findClockPointUnit($verifiedWorker, $this->checkingUnitId);
            if ($checkingUnit !== null) {
                $checkingUnit->loadMissing(['unitCheckList.items', 'unitCheckList.translations']);
                if ($checkingUnit->unitCheckList?->is_active) {
                    $clockPointUnitCheckList = $checkingUnit->unitCheckList;
                    $clockPointUnitCheckListItems = $clockPointUnitCheckList->items;
                }
                $clockPointRoundTask = app(ResolveOpenUnitTaskForCheckAction::class)
                    ->handle($checkingUnit, $verifiedWorker, prefer: 'round')
                    ?? app(ResolveOpenUnitTaskForCheckAction::class)
                        ->findRoundWaitingOnEarlierStop($checkingUnit, $verifiedWorker);
                if ($clockPointRoundTask !== null) {
                    $clockPointRoundProgress = app(RoundTaskCompletionAction::class)->progress($clockPointRoundTask);
                    $clockPointIsNextStop = app(RoundTaskCompletionAction::class)
                        ->isNextOpenStop($clockPointRoundTask, (int) $checkingUnit->id);
                }
            } else {
                $this->checkingUnitId = null;
            }
        }
        $teamWorkers = ($team !== null && $verifiedWorker !== null && $verifiedWorker->is_teamleader)
            ? Worker::query()
                ->where('internal_team_id', $team->id)
                ->where('is_active', true)
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->get()
            : collect();

        if (! $canAct || ! $hasTimeModule || $checkmateMode) {
            $this->rosterAckOpen = false;
            $this->rosterListOpen = false;
            if (! $canAct || ! $hasTimeModule) {
                $this->hoursListOpen = false;
            }
            $this->scheduleListOpen = false;
            $this->teamScheduleOpen = false;
            $this->absenceListOpen = false;
        }

        if (! $canAct || ! ($verifiedWorker?->is_teamleader)) {
            $this->teamleaderOpen = false;
        }

        $allowsClockPointAlbum = $canAct && $this->workerMayUsePhotoAlbum();
        if (! $allowsClockPointAlbum) {
            $this->albumOpen = false;
        }
        $clockPointAlbumUnit = $allowsClockPointAlbum ? $this->portalAlbumUnit() : null;

        if (! $canAct || $verifiedWorker === null) {
            $this->closeWorkerLibrary();
        }

        if (! $evacuationList) {
            $this->rosterAckOpen = false;
            $this->rosterListOpen = false;
        }

        $roster = null;
        if ($canAct && $this->rosterListOpen && $verifiedWorker !== null && $evacuationList) {
            $roster = $listRoster->handle($this->tenantId);
        }

        $hours = null;
        $hoursMonthLabel = '';
        $hoursIsCurrentMonth = true;
        // Zonder uurrooster is er geen urensaldo: dan blijft het Mijn uren (ook op Checkmate).
        $overviewEnabled = $timeRosterEnabled && ! $checkmateMode;
        $overview = null;
        if ($canAct && $this->hoursListOpen && $verifiedWorker !== null && $hasTimeModule) {
            $from = $this->hoursMonthStart() ?? now()->startOfMonth();
            $this->hoursMonth = $from->format('Y-m');
            $hours = $listHours->handle($verifiedWorker, $this->tenantId, $from, $from->copy()->endOfMonth());
            $hoursMonthLabel = $from->copy()->locale($this->locale)->translatedFormat('F Y');
            $hoursIsCurrentMonth = $from->isSameMonth(now());
            if ($overviewEnabled && $portalTenant !== null) {
                $overview = app(ShowWorkerOverviewAction::class)->handle($portalTenant, $verifiedWorker);
            }
        }
        if ($overview === null || $overview->overtime['today'] === null) {
            $this->hoursBreakdownOpen = false;
        }

        $schedule = null;
        $scheduleMonthLabel = '';
        $scheduleUnreadCount = 0;
        $schedulePublishedLabel = null;
        $scheduleChangedDaysLabel = '';
        if ($canAct && $verifiedWorker !== null && $timeRosterEnabled && ! $checkmateMode) {
            $scheduleUnreadCount = count($listNotifications->handle(
                $verifiedWorker,
                $this->tenantId,
                [WorkerNotificationType::RosterPublished, WorkerNotificationType::RosterChanged, WorkerNotificationType::RosterCorrected],
                true,
            ));
            if ($this->scheduleListOpen) {
                $cursor = $this->scheduleMonth !== '' ? $this->scheduleMonth : now()->toDateString();
                $schedule = $listSchedule->handle($verifiedWorker, $this->tenantId, $cursor, $this->locale);
                $this->scheduleMonth = $schedule->monthStart;
                $scheduleMonthLabel = $schedule->monthLabel;
                if ($this->schedulePublishedFrom !== null) {
                    $schedulePublishedLabel = Carbon::parse($this->schedulePublishedFrom)
                        ->locale($this->locale)
                        ->translatedFormat('l j F');
                }
                $scheduleChangedDaysLabel = collect($this->scheduleChangedDates)
                    ->map(function (string $date) {
                        $day = Carbon::parse($date)->locale($this->locale);

                        return $day->isoFormat('dd').' '.$day->format('d/m');
                    })
                    ->implode(', ');
            }
        }

        $absenceRequests = collect();
        $leaveBalances = [];
        $recupHours = '';
        $requestableAbsenceTypes = collect();
        if ($canAct && $this->absenceListOpen && $verifiedWorker !== null && $timeRosterEnabled && ! $checkmateMode) {
            $absenceRequests = $listAbsenceRequests->handle($verifiedWorker, $this->tenantId);
            $requestableAbsenceTypes = $this->requestableAbsenceTypes();
            if ($this->absenceShiftTypeId === null && $requestableAbsenceTypes->isNotEmpty()) {
                $this->absenceShiftTypeId = $this->defaultRequestableAbsenceTypeId();
                $selected = $requestableAbsenceTypes->firstWhere('id', $this->absenceShiftTypeId);
                if ($selected instanceof ShiftType) {
                    $this->absenceKind = $selected->kind->value;
                }
            }
            $balanceTenant = Tenant::query()->find($this->tenantId);
            if ($balanceTenant !== null) {
                $leaveAction = app(WorkerLeaveBalanceAction::class);
                $workerId = (int) $verifiedWorker->id;
                $year = (int) now()->year;
                foreach ([$year, $year + 1] as $offset => $balanceYear) {
                    $balance = $leaveAction->handle($balanceTenant, [$workerId], $balanceYear)[$workerId];
                    if ($offset === 1 && $balance->entitlementHalves === null) {
                        continue;
                    }
                    $remaining = $balance->remainingHalves();
                    $leaveBalances[] = [
                        'year' => $balanceYear,
                        'remaining' => $remaining === null ? null : LeaveBalance::formatHalves($remaining),
                        'total' => $balance->entitlementHalves === null ? null : LeaveBalance::formatHalves($balance->entitlementHalves),
                    ];
                }
                $recupHours = WorkDurationFormatter::signed(
                    app(WorkerRecupBalanceAction::class)->handle($balanceTenant, $verifiedWorker),
                );
            }
        }

        $teamSchedule = null;
        $teamScheduleWeekLabel = '';
        $teamPdf = [];
        $teamPdfLocations = [];
        $teamScheduleEnabled = $hasTimeModule && ! $checkmateMode && $this->teamScheduleEnabled();
        if ($canAct && $this->teamScheduleOpen && $verifiedWorker !== null && $teamScheduleEnabled) {
            $teamLocationIds = $this->teamScheduleLocationIds($verifiedWorker);
            $cursor = $this->teamScheduleWeek !== '' ? $this->teamScheduleWeek : now()->toDateString();
            $teamSchedule = $listTeamSchedule->handle(
                $verifiedWorker,
                $this->tenantId,
                $teamLocationIds,
                $cursor,
                $this->locale,
            );
            $this->teamScheduleWeek = $teamSchedule->weekStart;
            $teamScheduleWeekLabel = $teamSchedule->weekLabel;

            $pdfOptions = $listTeamPdfOptions->handle(
                $this->tenantId,
                $teamLocationIds,
                $this->teamPdfLocationId ?: null,
                $this->locale,
            );
            $this->teamPdfLocationId = $pdfOptions->locationId;
            $teamPdfLocations = $pdfOptions->locations;
            foreach ($pdfOptions->months as $month) {
                $teamPdf[] = [
                    'label' => $month['label'],
                    'url' => $this->teamSheetPdfUrl($pdfOptions->locationId, $month['month']),
                ];
            }
        }

        $todayClockAlert = null;
        if ($canAct && $verifiedWorker !== null && $timeRosterEnabled && ! $checkmateMode && ! $this->hoursListOpen && ! $this->scheduleListOpen && ! $this->absenceListOpen) {
            $todayClockAlert = ($rosterAlerts->handle(
                $verifiedWorker,
                $this->tenantId,
                [now()->toDateString()],
            )[now()->toDateString()] ?? [])[0] ?? null;
            // Open dienst = aanwezig; "niet ingeklokt" mag dan niet op Nu staan
            // (bv. nacht/overdag doorlopend of punch buiten het dagvenster).
            if ($openShift !== null && $todayClockAlert === PortalRosterClockAlert::Absent) {
                $todayClockAlert = null;
            }
        }

        $todayDestinations = $checkmateMode
            ? []
            : $this->todayDestinationsForView(
                $verifiedWorker,
                $openShift,
                $listDestinations,
            );
        $onSiteGuidance = ($gpsVisits && ! $checkmateMode && $openShift?->openVisit !== null)
            ? TimePortalData::onSiteGuidance($openShift->openVisit, $tasks, $todayDestinations)
            : null;
        $homescreenPoint = $this->activeClockPoint();
        $workerDocuments = ($canAct && $verifiedWorker !== null)
            ? TeamDocument::query()->visibleToWorker($verifiedWorker)->orderByDesc('id')->get()
            : collect();
        $workerAnnouncements = ($canAct && $verifiedWorker !== null)
            ? TeamAnnouncement::query()->visibleToWorker($verifiedWorker)->orderByDesc('id')->get()
            : collect();
        $workerId = (int) ($verifiedWorker?->id ?? 0);
        $unopenedDocumentIds = $workerDocuments->reject(fn (TeamDocument $d) => $d->isOpenedBy($workerId))->pluck('id')->all();
        $unopenedAnnouncementIds = $workerAnnouncements
            ->filter(fn (TeamAnnouncement $a) => ! $a->isOpenedBy($workerId) || in_array((int) $a->id, $this->freshAnnouncementIds, true))
            ->pluck('id')
            ->all();
        $workerDocuments = $workerDocuments->sortBy(fn (TeamDocument $d) => in_array($d->id, $unopenedDocumentIds, true) ? 0 : 1)->values();
        $workerAnnouncements = $workerAnnouncements->sortBy(fn (TeamAnnouncement $a) => in_array($a->id, $unopenedAnnouncementIds, true) ? 0 : 1)->values();
        $workerDocumentUnreadCount = count($unopenedDocumentIds);
        $workerAnnouncementUnreadCount = $workerAnnouncements->reject(fn (TeamAnnouncement $a) => $a->isOpenedBy($workerId))->count();

        return view('livewire.public.time-portal', [
            'canAct' => $canAct,
            'verifiedWorker' => $verifiedWorker,
            'signedInAt' => $team !== null ? WorkerVerification::verifiedAt($team) : null,
            'tenantName' => (string) (Tenant::query()->whereKey($this->tenantId)->value('name') ?? ''),
            'hasSignInWorkers' => $hasSignInWorkers,
            'allowOpenRegistration' => $allowOpenRegistration,
            'registerOnly' => $registerOnly,
            'showRegisterForm' => $showRegisterForm,
            'showIdentify' => $showIdentify,
            'showVerify' => $showVerify,
            'showPinSetup' => $showPinSetup,
            'phoneReleaseNotice' => $phoneReleaseNotice === null ? null : [
                'name' => $phoneReleaseNotice['name'],
                'date' => $phoneReleaseNotice['at']->copy()->timezone(config('app.timezone'))->format('d/m/Y'),
                'time' => $phoneReleaseNotice['at']->copy()->timezone(config('app.timezone'))->format('H:i'),
            ],
            'showPinVerify' => $showPinVerify,
            'showNoWorkers' => $showNoWorkers,
            'iconBlocked' => $iconBlocked,
            'deviceWorker' => $deviceWorker,
            'deviceWorkerHasPasskey' => $deviceWorkerHasPasskey,
            'showPasskeyEnroll' => $showPasskeyEnroll,
            'passkeyTenantId' => $this->tenantId,
            'remainingAttempts' => $deviceWorker?->team !== null
                ? WorkerIconGuard::remainingAttempts($deviceWorker->team)
                : WorkerIconGuard::MAX_FAILED_ATTEMPTS,
            'openShift' => $openShift,
            'portalClockPoint' => $homescreenPoint,
            'absenceClockInKind' => $absenceClockInKind,
            'lastClosedShift' => $lastClosedShift,
            'todayClockAlert' => $todayClockAlert,
            'todayDestinations' => $todayDestinations,
            'onSiteGuidance' => $onSiteGuidance,
            'openVisitUnitId' => $openShift?->openVisit?->unit_id,
            'openVisitLocationId' => $openShift?->openVisit?->location_id,
            'checkingUnit' => $checkingUnit,
            'clockPointUnitCheckList' => $clockPointUnitCheckList,
            'clockPointUnitCheckListItems' => $clockPointUnitCheckListItems,
            'clockPointRoundTask' => $clockPointRoundTask,
            'clockPointRoundProgress' => $clockPointRoundProgress,
            'clockPointIsNextStop' => $clockPointIsNextStop,
            'completingTaskId' => $this->completingTaskId,
            'tasks' => $tasks,
            'hasTimeModule' => $hasTimeModule,
            'timeRosterEnabled' => $timeRosterEnabled,
            'evacuationList' => $evacuationList,
            'clockRemindersOffered' => $clockRemindersOffered,
            'clockRemindersOn' => (bool) ($verifiedWorker?->clock_reminders ?? true),
            'clockReminderMinutes' => $portalTenant?->clockReminderMinutes() ?? 5,
            'gpsOnClock' => $this->tenantRequestsClockGps(),
            'gpsVisits' => $gpsVisits,
            'canPunch' => $this->canPunchNow(),
            'punchGrantSeconds' => ClockPointScanGrant::remainingSeconds((int) $this->clockPointId),
            'scanPunchMethod' => $this->scanPunchMethod(),
            'teamWorkers' => $teamWorkers,
            'workerDocuments' => $workerDocuments,
            'workerAnnouncements' => $workerAnnouncements,
            'workerDocumentUnreadCount' => $workerDocumentUnreadCount,
            'unopenedDocumentIds' => $unopenedDocumentIds,
            'unopenedAnnouncementIds' => $unopenedAnnouncementIds,
            'workerAnnouncementUnreadCount' => $workerAnnouncementUnreadCount,
            'manageWorkersMessage' => $this->manageWorkersMessage,
            'roster' => $roster,
            'hours' => $hours,
            'overview' => $overview,
            'overviewEnabled' => $overviewEnabled,
            'hoursMonthLabel' => $hoursMonthLabel,
            'hoursIsCurrentMonth' => $hoursIsCurrentMonth,
            'schedule' => $schedule,
            'scheduleMonthLabel' => $scheduleMonthLabel,
            'teamSchedule' => $teamSchedule,
            'teamPdf' => $teamPdf,
            'teamPdfLocations' => $teamPdfLocations,
            'teamScheduleWeekLabel' => $teamScheduleWeekLabel,
            'teamScheduleEnabled' => $teamScheduleEnabled,
            'schedulePublishedLabel' => $schedulePublishedLabel,
            'scheduleChangedDaysLabel' => $scheduleChangedDaysLabel,
            'scheduleUnreadCount' => $scheduleUnreadCount,
            'absenceRequests' => $absenceRequests,
            'leaveBalances' => $leaveBalances,
            'recupHours' => $recupHours,
            'requestableAbsenceTypes' => $requestableAbsenceTypes,
            'checkmateMode' => $checkmateMode,
            'allowsClockPointAlbum' => $allowsClockPointAlbum,
            'clockPointAlbumUnit' => $clockPointAlbumUnit,
            'photoAlbum' => ($allowsClockPointAlbum && $this->albumOpen) ? $this->portalPhotoAlbumView() : null,
            'customerOptions' => ($checkmateMode && $this->customerFormOpen)
                ? Customer::query()
                    ->where('tenant_id', $this->tenantId)
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name'])
                : collect(),
            'showClockPointName' => ! TimePortalData::isGenericClockPointName($this->clockPointName),
            'offerHomescreenShortcut' => $homescreenPoint !== null,
            'pushPublicKey' => ($canAct && $verifiedWorker !== null) ? (string) config('push.public_key') : '',
            // Het portaal stuurt het abonnement alleen door als dit toestel het nog niet heeft.
            'pushEndpointHash' => ($canAct && $verifiedWorker !== null)
                ? (string) ($this->deviceForWorker($verifiedWorker)?->push_endpoint_hash ?? '')
                : '',
            // Canoniek tenant-manifest: identiek op elk Clock Point, zodat
            // elke installatie dezelfde app is — ook op oudere Android.
            'homescreenManifestUrl' => $homescreenPoint !== null
                ? route('public.time-portal.tenant.manifest', $this->tenantId)
                : null,
            'isTimePortal' => true,
            'canonicalPortalUrl' => $this->canonicalPortalUrl,
            'isTeamPortal' => false,
            ...($canAct ? $this->portalMessagesView() : ['messagesAvailable' => false, 'messagesUnreadCount' => 0]),
        ]);
    }

    /**
     * Sticker en klokscherm-QR (/time) geven één scan. Aanmeldlink en startscherm (/cp) niet.
     * Livewire-tests zonder die route tellen als scan, dezelfde default als de sticker.
     */
    private function entryGrantsPunchScan(): bool
    {
        return request()->route()?->getName() !== 'public.time-portal.cp';
    }

    private function canPunchNow(): bool
    {
        return $this->checkmateModeActive() || ClockPointScanGrant::isValid($this->clockPointId);
    }

    /**
     * De in-portal QR-scanner markeert zijn navigatie met ?scan_punch={methode};
     * de landingspagina vuurt die prik dan meteen af — de knop droeg de intentie
     * al en de scan is het bewijs. Whitelist voorkomt willekeurige method-calls
     * via een gefabuleerde URL. Op Livewire-updates ontbreekt de query — de
     * auto-prik geldt alleen voor de eerste render na de scan.
     */
    private function scanPunchMethod(): ?string
    {
        $method = request()->query('scan_punch');
        if (! is_string($method)) {
            return null;
        }

        return in_array($method, ['clockIn', 'clockOut', 'transferToThisClockPoint'], true)
            ? $method
            : null;
    }

    private function requirePunchScanGrant(): bool
    {
        if ($this->canPunchNow()) {
            return true;
        }

        $this->portalFlash('time.portal.errors.scan_required');

        return false;
    }

    private function tenantRequiresPin(): bool
    {
        return TimePortalData::tenantRequiresPin($this->tenantId);
    }

    private function tenantRequestsClockGps(): bool
    {
        return TimePortalData::tenantRequestsClockGps($this->tenantId);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function todayDestinationsForView(
        ?Worker $worker,
        mixed $openShift,
        ListWorkDestinationsForWorkerAction $listDestinations,
    ): array {
        if ($worker === null || $openShift === null || ! TimePortalData::tenantAllowsGpsWorkVisits($this->tenantId)) {
            return [];
        }

        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant === null) {
            return [];
        }

        try {
            $groups = $this->groupTodayDestinationsByLocation(array_map(
                fn ($row) => $row->toArray(),
                $listDestinations->handle($tenant, $worker),
            ));
        } catch (InvalidArgumentException) {
            return [];
        }

        $visitLocationId = $openShift?->openVisit?->location_id;
        if ($visitLocationId === null) {
            return $groups;
        }

        foreach ($groups as &$group) {
            $onSite = (int) $group['location_id'] === (int) $visitLocationId;
            $group['on_site'] = $onSite;
            foreach ($group['units'] as &$unit) {
                $unit['on_site'] = $onSite;
            }
            unset($unit);
        }
        unset($group);

        return $groups;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{
     *     location_id: int,
     *     location_name: string,
     *     address_line: string,
     *     location_maps_url: string,
     *     location_can_start: bool,
     *     location_pin_latitude: ?float,
     *     location_pin_longitude: ?float,
     *     radius_meters: int,
     *     units: list<array<string, mixed>>
     * }>
     */
    private function groupTodayDestinationsByLocation(array $rows): array
    {
        $groups = [];

        foreach ($rows as $row) {
            $locationId = (int) $row['location_id'];
            if (! isset($groups[$locationId])) {
                $groups[$locationId] = [
                    'location_id' => $locationId,
                    'location_name' => (string) $row['location_name'],
                    'address_line' => (string) $row['address_line'],
                    'location_maps_url' => (string) ($row['location_maps_url'] ?? $row['maps_url'] ?? ''),
                    'location_can_start' => (bool) ($row['location_can_start'] ?? false),
                    'location_pin_latitude' => $row['location_pin_latitude'] ?? null,
                    'location_pin_longitude' => $row['location_pin_longitude'] ?? null,
                    'radius_meters' => (int) ($row['radius_meters'] ?? 0),
                    'on_site' => false,
                    'units' => [],
                ];
            }

            $group = &$groups[$locationId];
            $locationMapsUrl = trim((string) ($row['location_maps_url'] ?? ''));
            if ($locationMapsUrl !== '') {
                $group['location_maps_url'] = $locationMapsUrl;
            }
            if ($row['location_can_start'] ?? false) {
                $group['location_can_start'] = true;
                $group['location_pin_latitude'] = $row['location_pin_latitude'] ?? $group['location_pin_latitude'];
                $group['location_pin_longitude'] = $row['location_pin_longitude'] ?? $group['location_pin_longitude'];
            }
            if ((int) ($row['radius_meters'] ?? 0) > 0) {
                $group['radius_meters'] = (int) $row['radius_meters'];
            }

            $unitName = trim((string) ($row['unit_name'] ?? ''));
            if ($unitName !== '') {
                $group['units'][] = $row;
            }
            unset($group);
        }

        return array_values($groups);
    }

    private function markPortalVerified(Worker $worker): bool
    {
        if (! $this->bindClockDeviceAfterVerify($worker)) {
            return false;
        }

        $team = $worker->team;
        if ($team !== null) {
            WorkerVerification::markVerified($team, $worker);
        }

        return true;
    }

    /**
     * Koppel deze browser als gsm van de uitvoerder, of weiger als al een ander toestel hangt.
     */
    private function bindClockDeviceAfterVerify(Worker $worker): bool
    {
        $worker->refresh();

        try {
            $bound = app(AssertWorkerClockDeviceAction::class)->handle(
                $worker,
                $this->deviceForWorker($worker),
                $this->tenantId,
                WorkerDeviceSession::deviceTokenFromRequest(),
                true,
            );
        } catch (InvalidArgumentException $e) {
            if ($this->flashClockDeviceError($e)) {
                $team = $worker->team;
                if ($team !== null) {
                    WorkerVerification::clearForTeam((int) $team->id);
                }

                return false;
            }

            throw $e;
        }

        WorkerDeviceSession::persistDeviceToken($bound->device_token, $worker->team);
        WorkerDeviceSession::bindRememberedWorkerForTenant($worker);

        return true;
    }

    /**
     * @return array{0: ?WorkerDevice, 1: string}
     */
    private function clockDeviceContext(Worker $worker): array
    {
        return [$this->deviceForWorker($worker), WorkerDeviceSession::deviceTokenFromRequest()];
    }

    /**
     * @return array{0: ?float, 1: ?float}
     */
    private function consumeClockGps(): array
    {
        $lat = $this->clockGpsLatitude !== null && $this->clockGpsLatitude !== ''
            ? (float) $this->clockGpsLatitude
            : null;
        $lng = $this->clockGpsLongitude !== null && $this->clockGpsLongitude !== ''
            ? (float) $this->clockGpsLongitude
            : null;
        $this->clockGpsLatitude = null;
        $this->clockGpsLongitude = null;

        return [$lat, $lng];
    }

    private function parseVisitGps(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }

    private function flashVisitError(InvalidArgumentException $e): bool
    {
        $key = match ($e->getMessage()) {
            'visit_gps_required', 'visit_gps_invalid' => 'time.portal.errors.visit_gps_required',
            'visit_unit_out_of_range', 'unit_visit_pin_missing', 'unit_inactive' => 'time.portal.errors.visit_unit_out_of_range',
            'visit_already_open' => 'time.portal.errors.visit_already_open',
            'visit_not_open' => 'time.portal.errors.visit_not_open',
            'shift_not_open' => 'time.portal.errors.not_clocked_in',
            'gps_visits_disabled' => 'time.portal.errors.gps_visits_disabled',
            'worker_location_not_allowed' => 'time.portal.errors.visit_unit_out_of_range',
            'visit_requires_customer_location' => 'time.portal.errors.visit_requires_customer_location',
            'clock_point_task_read_only' => 'portal.team.read_only_hint',
            'clock_point_visit_required' => 'portal.team.complete_needs_visit',
            'clock_point_visit_location_mismatch' => 'portal.worker.errors.not_this_location',
            default => null,
        };

        if ($key === null) {
            return $this->flashClockDeviceError($e);
        }

        $this->portalFlash($key);

        return true;
    }

    private function flashClockDeviceError(InvalidArgumentException $e): bool
    {
        if (ClockDeviceRefusalReason::tryFrom($e->getMessage()) === null) {
            return false;
        }

        $this->portalFlash('time.portal.errors.device_mismatch');

        return true;
    }

    private function findClockPointTask(Worker $worker, int $taskId): ?Task
    {
        $task = Task::query()
            ->allowedByWorkMenu($worker->tenant)
            ->visibleToWorker($worker)
            ->where('tenant_id', $worker->tenant_id)
            ->whereIn('status', TaskStatus::openValues())
            ->with(['issue.esgIndicator.translations', 'issue.location', 'issue.unit', 'issue.roundStops'])
            ->find($taskId);

        if ($task === null || $task->issue?->isInspectionRound()) {
            return null;
        }

        return $task;
    }

    private function findClockPointRoundTask(Worker $worker, int $taskId): ?Task
    {
        $task = Task::query()
            ->allowedByWorkMenu($worker->tenant)
            ->visibleToWorker($worker)
            ->where('tenant_id', $worker->tenant_id)
            ->whereIn('status', TaskStatus::openValues())
            ->with(['issue.roundStops.unit.location', 'roundStopSkips'])
            ->find($taskId);

        if ($task === null || ! $task->issue?->isInspectionRound()) {
            return null;
        }

        return $task;
    }

    private function findClockPointUnit(Worker $worker, int $unitId): ?Unit
    {
        return Unit::query()
            ->where('tenant_id', $worker->tenant_id)
            ->where('is_active', true)
            ->with(['location', 'category'])
            ->find($unitId);
    }

    private function resetClockPointUnitCheckForm(): void
    {
        $this->checkResult = '';
        $this->checkLatitude = null;
        $this->checkLongitude = null;
        $this->checkCheckedAt = null;
        $this->checkChecklistItems = [];
        $this->checkDescription = '';
        $this->checkPhotos = [];
        $this->resetErrorBag(['checkResult', 'checkLatitude', 'checkLongitude', 'checkCheckedAt', 'checkChecklistItems', 'checkDescription', 'checkPhotos']);
    }

    private function resetClockPointEsgFields(): void
    {
        $this->completingEsgValueNumeric = null;
        $this->completingEsgValueBoolean = null;
        $this->completingEsgValueString = '';
        $this->completingEsgValueJson = '';
        $this->completingEsgValueMultiChoice = [];
        $this->completingRecordedAt = null;
    }

    private function resolveOnboardingTeam(string $firstName, string $lastName): ?InternalTeam
    {
        $identity = WorkerDeviceSession::resolveIdentityForTenant(
            $this->tenantId,
            $firstName,
            $lastName,
            $this->activeClockPoint()?->location_id !== null ? (int) $this->activeClockPoint()->location_id : null,
        );
        if ($identity['status'] === 'claimable') {
            $worker = $identity['worker'] ?? null;

            return $worker?->team;
        }

        $openTeam = TimePortalData::openRegistrationTeam($this->tenantId);
        if ($openTeam !== null && ($this->showRegisterForm || $identity['status'] === 'not_found')) {
            return $openTeam;
        }

        return null;
    }

    private function activeClockPoint(): ?ClockPoint
    {
        if ($this->inactiveReasonKey !== null) {
            return null;
        }

        return ClockPoint::find($this->clockPointId);
    }

    private function clockPointOffersHomescreenShortcut(): bool
    {
        return $this->activeClockPoint() !== null;
    }

    private function verifiedWorker(): ?Worker
    {
        $verified = $this->sessionVerifiedWorker();
        if ($verified === null) {
            return null;
        }

        if (! $this->workerSessionMatchesBoundDevice($verified)) {
            $team = $verified->team;
            if ($team !== null) {
                WorkerVerification::clearForTeam((int) $team->id);
            }

            return null;
        }

        return $verified;
    }

    private function sessionVerifiedWorker(): ?Worker
    {
        $deviceWorker = $this->rememberedWorkerForTenant();
        if ($deviceWorker === null) {
            return null;
        }

        $team = $deviceWorker->team;
        if ($team === null) {
            return null;
        }

        return WorkerVerification::verifiedWorker($team);
    }

    /**
     * Open sessies zonder gekoppeld toestel (of met een ander toestel) mogen niet actief blijven.
     */
    private function enforceClockDeviceForVerifiedSession(): void
    {
        if ($this->tenantId < 1) {
            return;
        }

        $worker = $this->sessionVerifiedWorker();
        if ($worker === null) {
            return;
        }

        $device = $this->deviceForWorker($worker);
        $boundId = $worker->clock_device_id !== null ? (int) $worker->clock_device_id : null;
        if ($boundId !== null && $device !== null && (int) $device->id === $boundId) {
            return;
        }

        if ($boundId === null) {
            $team = $worker->team;
            if ($team !== null) {
                WorkerVerification::clearForTeam((int) $team->id);
            }

            return;
        }

        $this->bindClockDeviceAfterVerify($worker);
    }

    private function workerSessionMatchesBoundDevice(Worker $worker): bool
    {
        $boundId = $worker->clock_device_id !== null ? (int) $worker->clock_device_id : null;
        $device = $this->deviceForWorker($worker);

        return $boundId !== null && $device !== null && (int) $device->id === $boundId;
    }

    private function rememberedWorkerForTenant(): ?Worker
    {
        return WorkerDeviceSession::rememberedWorkerForTenant($this->tenantId);
    }

    private function authorizedWorker(): ?Worker
    {
        return $this->verifiedWorker();
    }

    protected function portalAlbumUnit(): ?Unit
    {
        if ($this->checkmateModeActive()) {
            return null;
        }

        return app(ResolveWorkerClockPointAlbumUnitAction::class)
            ->handle($this->authorizedWorker(), $this->activeClockPoint());
    }

    protected function portalAlbumWorker(): ?Worker
    {
        return $this->authorizedWorker();
    }

    protected function portalMessagesWorker(): ?Worker
    {
        return $this->authorizedWorker();
    }

    /**
     * @return Collection<int, ShiftType>
     */
    private function requestableAbsenceTypes(): Collection
    {
        return ShiftType::query()
            ->where('tenant_id', $this->tenantId)
            ->whereIn('kind', [
                ShiftTypeKind::Leave->value,
                ShiftTypeKind::Recup->value,
                ShiftTypeKind::Sick->value,
                ShiftTypeKind::Other->value,
            ])
            ->where('is_active', true)
            ->get(['id', 'code', 'label', 'kind'])
            ->sortBy(fn (ShiftType $type) => sprintf(
                '%d-%s',
                $type->kind->requestableListOrder(),
                mb_strtolower($type->label),
            ))
            ->values();
    }

    private function requestableAbsenceType(int $id): ?ShiftType
    {
        if ($id < 1) {
            return null;
        }

        $type = ShiftType::query()
            ->where('tenant_id', $this->tenantId)
            ->whereKey($id)
            ->where('is_active', true)
            ->first();

        if ($type === null || ! $type->kind->isRequestableAbsence()) {
            return null;
        }

        return $type;
    }

    private function defaultRequestableAbsenceTypeId(): ?int
    {
        $types = $this->requestableAbsenceTypes();
        $leave = $types->first(fn (ShiftType $type) => $type->kind === ShiftTypeKind::Leave);

        return (int) ($leave?->id ?? $types->first()?->id ?: 0) ?: null;
    }

    private function hoursMonthStart(): ?Carbon
    {
        $month = $this->hoursMonth !== '' ? $this->hoursMonth : now()->format('Y-m');
        $validator = validator(['month' => $month], ListWorkerHoursRequest::rulesFor());
        if ($validator->fails()) {
            return now()->startOfMonth();
        }

        $parsed = Carbon::createFromFormat('!Y-m', $month);

        return $parsed instanceof Carbon ? $parsed->startOfMonth() : now()->startOfMonth();
    }

    private function deviceForWorker(Worker $worker): ?WorkerDevice
    {
        $token = WorkerDeviceSession::deviceTokenFromRequest();
        if ($token === '') {
            return null;
        }

        return $worker->devices()->where('device_token', $token)->first();
    }

    private function addFailedSignInError(InternalTeam $team): void
    {
        if (WorkerIconGuard::isBlocked($team)) {
            $this->addError('sign_in_icon_slug', __('portal.worker.errors.blocked'));

            return;
        }
        $this->addError('sign_in_icon_slug', __('portal.worker.errors.icon_wrong'));
    }

    private function syncLocaleFromRequest(): void
    {
        $this->locale = ResolveAppLocale::applyPortal(request());
        app()->setLocale($this->locale);
    }

    public function portalReleaseConfirmsWithPin(): bool
    {
        return $this->tenantRequiresPin();
    }

    protected function portalTeamleaderWorker(): ?Worker
    {
        $worker = $this->verifiedWorker();

        return ($worker !== null && $worker->is_teamleader) ? $worker : null;
    }

    protected function portalReleaseTeam(): ?InternalTeam
    {
        return $this->verifiedWorker()?->team;
    }

    protected function portalReleaseFlash(string $key, array $replace = []): void
    {
        $this->portalFlash($key, $replace);
    }

    protected function portalManageWorkersTeam(): ?InternalTeam
    {
        return $this->verifiedWorker()?->team;
    }

    protected function portalManageWorkersFlash(string $key, array $replace = []): void
    {
        $this->portalFlash($key, $replace);
    }
}
