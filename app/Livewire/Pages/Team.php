<?php

namespace App\Livewire\Pages;

use App\Actions\Auth\ListUserPasskeysAction;
use App\Actions\Auth\RevokeUserPasskeyAction;
use App\Actions\Communication\ImportInternalTeamTranslationsAction;
use App\Actions\Portal\RevokeWorkerPasskeysAction;
use App\Actions\Team\ClearWorkerWeekdayMinutesAction;
use App\Actions\Team\CreateColleagueAction;
use App\Actions\Team\CreateTeamAction;
use App\Actions\Team\CreateWorkerAction;
use App\Actions\Team\DeleteTeamAction;
use App\Actions\Team\DeleteWorkerAction;
use App\Actions\Team\DeleteWorkerPhotoAction;
use App\Actions\Team\ResetWorkerIconAction;
use App\Actions\Team\SetColleagueActiveAction;
use App\Actions\Team\SetTeamActiveAction;
use App\Actions\Team\SetWorkerActiveAction;
use App\Actions\Team\SetWorkerTeamleaderAction;
use App\Actions\Team\SuggestColleaguePasswordAction;
use App\Actions\Team\SyncTeamCategoriesAction;
use App\Actions\Team\SyncWorkerWeekdayMinutesAction;
use App\Actions\Team\UpdateColleagueAction;
use App\Actions\Team\UpdateTeamAction;
use App\Actions\Team\UpdateWorkerAction;
use App\Actions\Team\UpdateWorkerPhotoAction;
use App\Actions\Time\ClearWorkerClockDeviceAction;
use App\Actions\Time\ClearWorkerClockPinAction;
use App\Actions\Time\EnsureDefaultClockPointAction;
use App\Actions\Time\SetWorkerLeaveEntitlementAction;
use App\Actions\Workers\DeleteWorkerImportBatchAction;
use App\Actions\Workers\ImportWorkersAction;
use App\Actions\Workers\UnlockWorkerAction;
use App\Data\Workers\DeleteWorkerImportBatchData;
use App\Data\Workers\ImportWorkersData;
use App\Http\Requests\Team\StoreColleagueRequest;
use App\Http\Requests\Team\StoreTeamRequest;
use App\Http\Requests\Team\StoreWorkerRequest;
use App\Http\Requests\Team\UpdateColleagueRequest;
use App\Http\Requests\Team\UpdateWorkerRequest;
use App\Http\Requests\Workers\ImportWorkersRequest;
use App\Livewire\Teams\Announcements;
use App\Livewire\Teams\Documents;
use App\Models\Category;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerLeaveEntitlement;
use App\Support\Import\MinimalXlsxWriter;
use App\Support\Tenancy;
use App\Support\Translation\LocaleSupport;
use App\Support\Workers\WorkerImportBatchRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Gebruikers-hub: collega-gebruikers (admin), operationele teams en workers.
 * Dun: validatie via Form Requests, mutaties via Actions; RBAC via role + policy.
 */
#[Layout('components.layouts.app')]
#[Title('WinProx')]
class Team extends Component
{
    use AuthorizesRequests, WithFileUploads;

    // Collega-gebruiker (modal)
    public bool $showColleagueModal = false;

    public ?int $editingColleagueId = null;

    public string $colleagueName = '';

    public string $colleagueEmail = '';

    public string $colleagueLocale = 'nl';

    public string $colleagueRole = User::ROLE_EMPLOYEE;

    public string $colleaguePassword = '';

    public string $colleaguePasswordConfirmation = '';

    public bool $colleagueSendAccountEmail = true;

    public bool $colleagueNotifyOnNewIssueEmail = true;

    /** @var list<array{id: int, label: string, last_used: ?string}> */
    public array $colleaguePasskeys = [];

    /** @var list<int> */
    public array $colleagueLocationIds = [];

    /** Medewerker: alle locaties (standaard) of minstens één gekozen locatie. */
    public bool $colleagueAllLocations = true;

    public ?int $colleaguePunchClockTeamId = null;

    // Team (modal)
    public bool $showTeamModal = false;

    public ?int $editingTeamId = null;

    public string $teamName = '';

    public int $teamSortOrder = 0;

    public bool $teamIsActive = true;

    public bool $teamClocksAllLocations = false;

    public mixed $teamRequiredBreakMinutes = null;

    public int $teamStaleShiftHours = 16;

    public int $teamLongShiftHours = 10;

    public string $teamSessionLifespanType = 'daily';

    public ?int $teamSessionLifespanCustomHours = null;

    public string $teamPreviewLocale = '';

    public string $teamTranslationName = '';

    /** @var list<int> */
    public array $selectedCategoryIds = [];

    // Worker toevoegen (inline per team)
    public ?int $addingWorkerTeamId = null;

    /** @var list<int> */
    public array $expandedTeamIds = [];

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'location')]
    public ?int $locationFilter = null;

    #[Url(as: 'worker')]
    public ?int $highlightWorkerId = null;

    /** documents|announcements: lijst van dit team openen op de uitvoerder in de URL. */
    #[Url(as: 'library')]
    public ?string $openLibrary = null;

    #[Url(as: 'team')]
    public ?int $highlightTeamId = null;

    /** Sidebar: backoffice = colleague users; teams = operational teams. */
    #[Url(as: 'section')]
    public ?string $section = null;

    #[Locked]
    public ?InternalTeam $viewingTeam = null;

    #[Url(as: 'create_worker')]
    public bool $openCreateWorker = false;

    public string $workerFirstName = '';

    public string $workerLastName = '';

    public string $workerEmail = '';

    public string $workerPhone = '';

    public bool $workerIsExternal = false;

    public string $workerCompanyName = '';

    public string $workerSsin = '';

    public string|int|null $workerContractHours = null;

    public string|int|null $workerContractMinutes = null;

    public string $workerLeaveDaysThisYear = '';

    public string $workerLeaveDaysNextYear = '';

    /** @var TemporaryUploadedFile|null */
    public $workerPhoto = null;

    public bool $removeWorkerPhoto = false;

    public ?string $existingWorkerPhotoUrl = null;

    /** @var list<int> */
    public array $selectedWorkerLocationIds = [];

    public bool $workerLocationsPanelOpen = false;

    /** Overal inklokken (ook nieuwe vestigingen); uit = gekozen vestigingen. */
    public bool $workerClocksAllLocations = false;

    public ?int $workerDefaultUnitId = null;

    /** @var array<string, string|int|null> normale minuten per weekdag, sleutel 1–7 */
    public array $workerWeekdayMinutes = [];

    // Worker bewerken/aanmaken (modal)
    public bool $showWorkerModal = false;

    public ?int $editingWorkerId = null;

    // Worker CSV import
    public bool $showWorkerImportModal = false;

    public $workerImportFile = null;

    public array $workerImportErrors = [];

    public ?int $workerImportedCount = null;

    public ?string $workersImportNotice = null;

    public string $workersImportNoticeType = 'success';

    public function mount(?InternalTeam $internalTeam = null): void
    {
        if ($internalTeam?->exists) {
            abort_unless((int) $internalTeam->tenant_id === (int) Tenancy::id(), 404);
            $this->authorize('view', $internalTeam);
            $this->viewingTeam = $internalTeam;
            $this->section = 'teams';
        } elseif ($this->highlightWorkerId !== null) {
            $worker = Worker::query()
                ->where('tenant_id', Tenancy::id())
                ->find($this->highlightWorkerId);

            if ($worker !== null && $worker->internal_team_id !== null) {
                $this->redirect(route('team.show', [
                    'internalTeam' => $worker->internal_team_id,
                    'worker' => $worker->id,
                ]));

                return;
            }
        } elseif ($this->highlightTeamId !== null) {
            $team = InternalTeam::query()
                ->where('tenant_id', Tenancy::id())
                ->find($this->highlightTeamId);

            if ($team !== null) {
                $this->redirect(route('team.show', $team));

                return;
            }
        }

        if (! in_array($this->section, ['backoffice', 'teams'], true)) {
            $this->section = 'teams';
        }

        if ($this->openCreateWorker) {
            $this->openCreateWorker = false;
            $this->section = 'teams';
            $this->openCreateWorkerFromHub();
        }
    }

    public function isBackofficeSection(): bool
    {
        return $this->section === 'backoffice';
    }

    public function openWorkerDocuments(int $workerId): void
    {
        $this->openWorkerLibrary(Documents::class, 'team-documents-show-worker', $workerId);
    }

    public function openWorkerAnnouncements(int $workerId): void
    {
        $this->openWorkerLibrary(Announcements::class, 'team-announcements-show-worker', $workerId);
    }

    private function openWorkerLibrary(string $component, string $event, int $workerId): void
    {
        $team = $this->viewingTeam;
        if ($team === null || $workerId < 1) {
            return;
        }

        $this->authorize('manageContent', $team);

        $onThisTeam = $team->workers()->whereKey($workerId)->exists();
        if (! $onThisTeam) {
            return;
        }

        $this->dispatch($event, workerId: $workerId)->to($component);
    }

    /**
     * Dashboard-snelkoppeling: modal openen met teamkeuze (eerste team vooringevuld).
     */
    public function openCreateWorkerFromHub(): void
    {
        $teams = $this->selectableWorkerTeams();
        if ($teams->isEmpty()) {
            return;
        }

        $first = $teams->first();
        if ($first === null || ! (auth()->user()?->can('update', $first) ?? false)) {
            return;
        }

        $this->openAddWorker((int) $first->id);
    }

    // --- Collega-gebruikers (alleen admin) --------------------------------

    public function openCreateColleague(): void
    {
        try {
            $this->authorize('create', User::class);
        } catch (AuthorizationException $e) {
            $this->addError('colleagueCreate', __('team.errors.not_authorized'));

            return;
        }

        $tenant = Tenant::query()->findOrFail(Tenancy::id());
        if (! $tenant->canAddSeat()) {
            $this->addError('colleagueCreate', __('team.errors.seat_limit'));

            return;
        }

        $this->resetColleagueForm();
        $this->editingColleagueId = null;
        $this->suggestColleaguePassword(app(SuggestColleaguePasswordAction::class));
        $this->showColleagueModal = true;
    }

    public function suggestColleaguePassword(SuggestColleaguePasswordAction $suggest): void
    {
        $this->authorize('create', User::class);

        $password = $suggest->handle();
        $this->colleaguePassword = $password;
        $this->colleaguePasswordConfirmation = $password;
    }

    public function openEditColleague(int $id): void
    {
        $user = User::where('tenant_id', Tenancy::id())->findOrFail($id);
        $this->authorize('update', $user);

        $this->editingColleagueId = $user->id;
        $this->colleagueName = $user->name;
        $this->colleagueEmail = $user->email;
        $this->colleagueLocale = $user->locale ?: config('locales.default', 'nl');
        $this->colleagueRole = $user->role;
        $this->colleaguePassword = '';
        $this->colleaguePasswordConfirmation = '';
        $this->colleagueSendAccountEmail = false;
        $this->colleagueNotifyOnNewIssueEmail = (bool) $user->notify_on_new_issue_email;
        $this->colleaguePasskeys = $this->colleaguePasskeyRows($user);
        $this->colleagueLocationIds = $user->role === User::ROLE_EMPLOYEE
            ? $user->locations()->pluck('locations.id')->map(fn ($id) => (int) $id)->all()
            : [];
        $this->colleagueAllLocations = $user->role !== User::ROLE_EMPLOYEE
            || $user->accessibleLocationIds() === null;
        $this->colleaguePunchClockTeamId = $user->linkedWorker?->internal_team_id;
        $this->resetErrorBag();
        $this->showColleagueModal = true;
    }

    public function revokeColleaguePasskey(
        int $credentialId,
        ListUserPasskeysAction $list,
        RevokeUserPasskeyAction $revoke,
    ): void {
        if ($this->editingColleagueId === null) {
            return;
        }

        $user = User::where('tenant_id', Tenancy::id())->findOrFail($this->editingColleagueId);
        $this->authorize('revokePasskey', $user);
        $credential = $list->handle((int) $user->id, (int) Tenancy::id())->firstWhere('id', $credentialId);
        if ($credential !== null) {
            $revoke->handle($credential, (int) Tenancy::id(), (int) auth()->id());
        }

        $this->colleaguePasskeys = $this->colleaguePasskeyRows($user);
    }

    /**
     * @return list<array{id: int, label: string, last_used: ?string}>
     */
    private function colleaguePasskeyRows(User $user): array
    {
        if (! auth()->user()?->can('revokePasskey', $user)) {
            return [];
        }

        return app(ListUserPasskeysAction::class)
            ->handle((int) $user->id, (int) $user->tenant_id)
            ->map(fn ($credential): array => [
                'id' => (int) $credential->id,
                'label' => (string) $credential->device_label,
                'last_used' => $credential->last_used_at?->timezone('Europe/Brussels')->format('d-m-Y H:i'),
            ])
            ->values()
            ->all();
    }

    public function saveColleague(CreateColleagueAction $createColleague, UpdateColleagueAction $updateColleague): void
    {
        if ($this->colleagueRole === User::ROLE_EMPLOYEE && ! $this->colleagueAllLocations && $this->colleagueLocationIds === []) {
            $this->addError('colleagueLocationIds', __('team.colleagues.modal.locations_required'));

            return;
        }

        if ($this->editingColleagueId !== null) {
            $user = User::where('tenant_id', Tenancy::id())->findOrFail($this->editingColleagueId);
            $this->authorize('update', $user);

            $validated = $this->validateColleagueForUpdate($user->id);

            $updateColleague->handle($user, $validated, (int) auth()->id());
        } else {
            $this->authorize('create', User::class);

            $validated = $this->validateColleagueForCreate();

            try {
                $createColleague->handle($validated, (int) Tenancy::id(), (int) auth()->id());
            } catch (InvalidArgumentException $e) {
                if (in_array($e->getMessage(), ['seat_limit_exceeded', 'user_limit_exceeded'], true)) {
                    $this->addError('colleagueEmail', __('team.errors.seat_limit'));

                    return;
                }

                throw $e;
            }
        }

        $this->showColleagueModal = false;
        $this->resetColleagueForm();
        $this->dispatch('saved');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateColleagueForCreate(): array
    {
        $rules = StoreColleagueRequest::baseRules();
        $messages = StoreColleagueRequest::messageMap();

        $validated = $this->validate(
            [
                'colleagueName' => $rules['name'],
                'colleagueEmail' => $rules['email'],
                'colleagueLocale' => $rules['locale'],
                'colleagueRole' => $rules['role'],
                'colleaguePassword' => $rules['password'],
                'colleaguePasswordConfirmation' => ['required', 'same:colleaguePassword'],
                'colleagueSendAccountEmail' => $rules['send_account_email'],
                'colleagueNotifyOnNewIssueEmail' => $rules['notify_on_new_issue_email'],
            ],
            $this->colleagueValidationMessages($messages),
        );

        return [
            'name' => $validated['colleagueName'],
            'email' => $validated['colleagueEmail'],
            'locale' => $validated['colleagueLocale'],
            'role' => $validated['colleagueRole'],
            'password' => $validated['colleaguePassword'],
            'send_account_email' => (bool) $validated['colleagueSendAccountEmail'],
            'notify_on_new_issue_email' => (bool) $validated['colleagueNotifyOnNewIssueEmail'],
            'location_ids' => $this->colleagueAllLocations ? [] : $this->colleagueLocationIds,
            'all_locations' => $this->colleagueAllLocations,
            'punch_clock_team_id' => $this->colleaguePunchClockTeamId,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validateColleagueForUpdate(int $userId): array
    {
        $rules = UpdateColleagueRequest::baseRules($userId);
        $messages = (new UpdateColleagueRequest)->messages();

        $validated = $this->validate(
            [
                'colleagueName' => $rules['name'],
                'colleagueEmail' => $rules['email'],
                'colleagueLocale' => $rules['locale'],
                'colleagueRole' => $rules['role'],
                'colleaguePassword' => $rules['password'],
                'colleaguePasswordConfirmation' => ['nullable', 'required_with:colleaguePassword', 'same:colleaguePassword'],
                'colleagueNotifyOnNewIssueEmail' => $rules['notify_on_new_issue_email'],
            ],
            $this->colleagueValidationMessages($messages),
        );

        $payload = [
            'name' => $validated['colleagueName'],
            'email' => $validated['colleagueEmail'],
            'locale' => $validated['colleagueLocale'],
            'role' => $validated['colleagueRole'],
            'notify_on_new_issue_email' => (bool) $validated['colleagueNotifyOnNewIssueEmail'],
        ];

        if ($validated['colleaguePassword'] !== '') {
            $payload['password'] = $validated['colleaguePassword'];
        }

        $payload['location_ids'] = $this->colleagueAllLocations ? [] : $this->colleagueLocationIds;
        $payload['all_locations'] = $this->colleagueAllLocations;
        $payload['punch_clock_team_id'] = $this->colleaguePunchClockTeamId;

        return $payload;
    }

    /**
     * @param  array<string, string>  $messages
     * @return array<string, string>
     */
    private function colleagueValidationMessages(array $messages): array
    {
        return [
            'colleagueName.required' => $messages['name.required'] ?? '',
            'colleagueEmail.required' => $messages['email.required'] ?? '',
            'colleagueEmail.email' => $messages['email.email'] ?? '',
            'colleagueEmail.unique' => $messages['email.unique'] ?? '',
            'colleagueLocale.required' => $messages['locale.required'] ?? '',
            'colleagueLocale.in' => $messages['locale.in'] ?? '',
            'colleagueRole.required' => $messages['role.required'] ?? '',
            'colleagueRole.in' => $messages['role.in'] ?? '',
            'colleaguePassword.required' => $messages['password.required'] ?? '',
            'colleaguePassword.min' => $messages['password.min'] ?? '',
            'colleaguePasswordConfirmation.required' => $messages['password_confirmation.required'] ?? '',
            'colleaguePasswordConfirmation.same' => $messages['password_confirmation.same'] ?? '',
        ];
    }

    public function setColleagueActive(int $id, bool $active, SetColleagueActiveAction $setActive): void
    {
        if ($id === auth()->id()) {
            return;
        }

        $user = User::where('tenant_id', Tenancy::id())->findOrFail($id);
        $this->authorize('update', $user);

        try {
            $setActive->handle($user, $active, (int) auth()->id());
        } catch (InvalidArgumentException $e) {
            if ($e->getMessage() === 'seat_limit_exceeded') {
                $this->addError('colleagueCreate', __('team.errors.seat_limit'));
            }
        }
    }

    public function cancelColleague(): void
    {
        $this->showColleagueModal = false;
        $this->resetColleagueForm();
    }

    private function resetColleagueForm(): void
    {
        $this->reset([
            'colleagueName',
            'colleagueEmail',
            'colleagueLocale',
            'colleagueRole',
            'colleaguePassword',
            'colleaguePasswordConfirmation',
            'colleagueSendAccountEmail',
            'colleagueNotifyOnNewIssueEmail',
            'colleagueLocationIds',
            'colleagueAllLocations',
            'colleaguePunchClockTeamId',
            'editingColleagueId',
            'colleaguePasskeys',
        ]);
        $this->colleagueLocale = (string) (auth()->user()?->locale ?: config('locales.default', 'nl'));
        $this->colleagueRole = User::ROLE_EMPLOYEE;
        $this->colleagueSendAccountEmail = true;
        $this->colleagueNotifyOnNewIssueEmail = true;
        $this->resetErrorBag();
    }

    // --- Teams -------------------------------------------------------------

    public function openCreateTeam(): void
    {
        Gate::authorize('create', InternalTeam::class);

        $this->resetTeamForm();
        $this->editingTeamId = null;
        $this->showTeamModal = true;
    }

    public function openEditTeam(int $id): void
    {
        $team = InternalTeam::query()->with('translations')->findOrFail($id);
        Gate::authorize('update', $team);

        $this->editingTeamId = $team->id;
        $this->teamName = $team->name;
        $this->teamSortOrder = $team->sort_order;
        $this->teamIsActive = $team->is_active;
        $this->teamClocksAllLocations = (bool) $team->clocks_all_locations;
        $this->teamRequiredBreakMinutes = $team->required_break_minutes;
        $this->teamStaleShiftHours = $team->staleShiftHours();
        $this->teamLongShiftHours = $team->longShiftHours();

        // Determine session lifespan type
        if ($team->session_lifespan_hours === 14) {
            $this->teamSessionLifespanType = 'daily';
            $this->teamSessionLifespanCustomHours = null;
        } elseif ($team->session_lifespan_hours === 144) {
            $this->teamSessionLifespanType = 'weekly';
            $this->teamSessionLifespanCustomHours = null;
        } elseif ($team->session_lifespan_hours !== null) {
            $this->teamSessionLifespanType = 'custom';
            $this->teamSessionLifespanCustomHours = $team->session_lifespan_hours;
        } else {
            $this->teamSessionLifespanType = 'daily';
            $this->teamSessionLifespanCustomHours = null;
        }

        $this->selectedCategoryIds = $team->categories()->pluck('categories.id')->toArray();
        $this->teamPreviewLocale = $this->defaultTranslationLocaleForTeam($team);
        $this->hydrateTeamTranslationInput($team);

        $this->resetErrorBag();
        $this->showTeamModal = true;
    }

    public function updatedTeamPreviewLocale(): void
    {
        if ($this->editingTeamId === null) {
            $this->teamTranslationName = '';

            return;
        }

        $team = InternalTeam::query()
            ->with('translations')
            ->find($this->editingTeamId);

        $this->hydrateTeamTranslationInput($team);
    }

    public function canSyncOpenedTeamCategories(): bool
    {
        if ($this->editingTeamId === null) {
            return auth()->user()?->can('create', InternalTeam::class) === true;
        }

        $team = InternalTeam::query()->find($this->editingTeamId);

        return $team instanceof InternalTeam
            && auth()->user()?->can('syncCategories', $team) === true;
    }

    public function saveTeam(CreateTeamAction $createTeam, UpdateTeamAction $updateTeam, SyncTeamCategoriesAction $syncCategories): void
    {
        $request = new StoreTeamRequest;
        if ($this->teamRequiredBreakMinutes === '' || $this->teamRequiredBreakMinutes === false) {
            $this->teamRequiredBreakMinutes = null;
        }
        $rules = [
            'teamName' => $request->rules()['name'],
            'teamSortOrder' => $request->rules()['sort_order'],
            'teamRequiredBreakMinutes' => $request->rules()['required_break_minutes'],
        ];
        if ($this->tenantTimeModuleEnabled()) {
            $rules['teamStaleShiftHours'] = $request->rules()['stale_shift_hours'];
            $rules['teamLongShiftHours'] = [
                ...$request->rules()['long_shift_hours'],
                'lt:teamStaleShiftHours',
            ];
        }
        $validated = $this->validate(
            $rules,
            [
                'teamName.required' => __('team.errors.team_name_required'),
                'teamLongShiftHours.lt' => __('team.errors.long_shift_before_stale'),
                'teamStaleShiftHours.max' => __('team.errors.stale_shift_hours_max'),
                'teamLongShiftHours.max' => __('team.errors.long_shift_hours_max'),
            ],
        );

        // Calculate session_lifespan_hours based on type
        $sessionLifespanHours = null;
        if ($this->teamSessionLifespanType === 'daily') {
            $sessionLifespanHours = 14;
        } elseif ($this->teamSessionLifespanType === 'weekly') {
            $sessionLifespanHours = 144;
        } elseif ($this->teamSessionLifespanType === 'custom' && $this->teamSessionLifespanCustomHours !== null) {
            $sessionLifespanHours = $this->teamSessionLifespanCustomHours;
        }

        if ($this->editingTeamId !== null) {
            $team = InternalTeam::findOrFail($this->editingTeamId);
            Gate::authorize('update', $team);

            // Actief-status wijzigen mag alleen een admin (= deactiveren-recht).
            $active = auth()->user()->can('deactivate', $team) ? $this->teamIsActive : $team->is_active;

            $updateTeam->handle($team, [
                'name' => $validated['teamName'],
                'sort_order' => $this->teamSortOrder,
                'is_active' => $active,
                'clocks_all_locations' => $this->teamClocksAllLocations,
                'required_break_minutes' => $validated['teamRequiredBreakMinutes'] ?? null,
                'stale_shift_hours' => $validated['teamStaleShiftHours'] ?? $this->teamStaleShiftHours,
                'long_shift_hours' => $validated['teamLongShiftHours'] ?? $this->teamLongShiftHours,
                'session_lifespan_hours' => $sessionLifespanHours,
            ], (int) auth()->id());

            // Categorieën koppelen mag alleen een beheerder; een medewerker bewaart de rest
            // van het team zonder de bestaande koppeling te wijzigen.
            if (auth()->user()->can('syncCategories', $team)) {
                $syncCategories->handle($team, $this->selectedCategoryIds, (int) auth()->id());
            }
        } else {
            Gate::authorize('create', InternalTeam::class);

            $team = $createTeam->handle([
                'name' => $validated['teamName'],
                'original_language' => auth()->user()?->locale,
                'sort_order' => $this->teamSortOrder,
                'is_active' => $this->teamIsActive,
                'clocks_all_locations' => $this->teamClocksAllLocations,
                'required_break_minutes' => $validated['teamRequiredBreakMinutes'] ?? null,
                'stale_shift_hours' => $validated['teamStaleShiftHours'] ?? $this->teamStaleShiftHours,
                'long_shift_hours' => $validated['teamLongShiftHours'] ?? $this->teamLongShiftHours,
                'session_lifespan_hours' => $sessionLifespanHours,
            ], (int) Tenancy::id(), (int) auth()->id());

            Gate::authorize('syncCategories', $team);
            $syncCategories->handle($team, $this->selectedCategoryIds, (int) auth()->id());
        }

        $this->showTeamModal = false;
        $this->resetTeamForm();
        $this->dispatch('saved');
    }

    public function saveTeamTranslationOverride(ImportInternalTeamTranslationsAction $importTeamTranslations): void
    {
        if ($this->editingTeamId === null) {
            return;
        }

        $team = InternalTeam::query()
            ->with('translations')
            ->findOrFail($this->editingTeamId);

        Gate::authorize('update', $team);

        if (! $team->is_active) {
            $this->addError('teamTranslationName', __('team.errors.translation_requires_active'));

            return;
        }

        $validated = $this->validate([
            'teamTranslationName' => ['required', 'string', 'max:255'],
        ]);

        $locale = LocaleSupport::normalize($this->teamPreviewLocale);
        if ($locale === $team->normalizedOriginalLanguage()) {
            $this->addError('teamTranslationName', __('issues.errors.translation_same_as_source'));

            return;
        }

        $name = trim((string) $validated['teamTranslationName']);
        if ($name === '') {
            $this->addError('teamTranslationName', __('issues.errors.translation_import_invalid'));

            return;
        }

        try {
            $importTeamTranslations->handle([
                [
                    'internal_team_id' => $team->id,
                    'locale' => $locale,
                    'name' => $name,
                ],
            ], (int) auth()->id());
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                if (! is_array($messages)) {
                    continue;
                }

                foreach ($messages as $message) {
                    $this->addError('teamTranslationName', (string) $message);
                }
            }

            return;
        }

        $this->hydrateTeamTranslationInput($team->fresh('translations'));
        session()->flash('success', __('team.teams.flash.translation_saved'));
    }

    public function setTeamActive(int $id, bool $active, SetTeamActiveAction $setActive): void
    {
        $team = InternalTeam::findOrFail($id);
        Gate::authorize('deactivate', $team);

        $setActive->handle($team, $active, (int) auth()->id());
    }

    public function deleteTeam(int $id, DeleteTeamAction $deleteTeam): void
    {
        $team = InternalTeam::findOrFail($id);
        Gate::authorize('delete', $team);

        $deleteTeam->handle($team, (int) auth()->id());

        $this->expandedTeamIds = array_values(array_diff($this->expandedTeamIds, [$id]));

        if ($this->addingWorkerTeamId === $id) {
            $this->cancelWorker();
        }
    }

    public function toggleTeam(int $teamId): void
    {
        $team = InternalTeam::findOrFail($teamId);
        Gate::authorize('update', $team);

        if (in_array($teamId, $this->expandedTeamIds, true)) {
            $this->expandedTeamIds = array_values(array_diff($this->expandedTeamIds, [$teamId]));

            if ($this->addingWorkerTeamId === $teamId) {
                $this->cancelWorker();
            }
        } else {
            $this->expandTeam($teamId);
        }
    }

    public function cancelTeam(): void
    {
        $this->showTeamModal = false;
        $this->resetTeamForm();
    }

    private function resetTeamForm(): void
    {
        $this->reset([
            'teamName',
            'teamSortOrder',
            'teamIsActive',
            'teamClocksAllLocations',
            'teamRequiredBreakMinutes',
            'teamStaleShiftHours',
            'teamLongShiftHours',
            'teamSessionLifespanType',
            'teamSessionLifespanCustomHours',
            'editingTeamId',
            'selectedCategoryIds',
            'teamPreviewLocale',
            'teamTranslationName',
        ]);
        $this->teamIsActive = true;
        $this->teamClocksAllLocations = false;
        $this->teamRequiredBreakMinutes = null;
        $this->teamStaleShiftHours = (int) config('time.stale_shift_hours', 16);
        $this->teamLongShiftHours = (int) config('time.long_shift_hours', 10);
        $this->teamSessionLifespanType = 'daily';
        $this->teamSessionLifespanCustomHours = null;
        $this->selectedCategoryIds = [];
        $this->resetErrorBag();
    }

    private function hydrateTeamTranslationInput(?InternalTeam $team): void
    {
        if ($team === null) {
            $this->teamTranslationName = '';

            return;
        }

        $locale = LocaleSupport::normalize($this->teamPreviewLocale);
        if ($locale === $team->normalizedOriginalLanguage()) {
            $locale = $this->defaultTranslationLocaleForTeam($team);
            $this->teamPreviewLocale = $locale;
        }

        $translation = $team->translations
            ->first(fn ($row) => $row->locale === $locale);

        $this->teamTranslationName = (string) ($translation?->name ?? '');
    }

    private function defaultTranslationLocaleForTeam(InternalTeam $team): string
    {
        $targets = LocaleSupport::targetLocalesForSource($team->normalizedOriginalLanguage());
        $preferred = LocaleSupport::normalize(auth()->user()?->locale ?? app()->getLocale());

        if (in_array($preferred, $targets, true)) {
            return $preferred;
        }

        return $targets[0] ?? $preferred;
    }

    // --- Workers (admin of medewerker) ------------------------------------

    public function openAddWorker(int $teamId): void
    {
        $team = InternalTeam::findOrFail($teamId);
        Gate::authorize('update', $team);

        $this->expandTeam($teamId);
        $this->addingWorkerTeamId = $teamId;

        $tenant = Tenant::query()->findOrFail(Tenancy::id());
        if (! $tenant->canAddSeat()) {
            $this->addError('workerFirstName', __('team.errors.seat_limit'));

            return;
        }

        $this->editingWorkerId = null;
        $this->resetWorkerPhotoState();
        $this->reset(['workerFirstName', 'workerLastName', 'workerEmail', 'workerPhone', 'workerIsExternal', 'workerCompanyName', 'workerSsin', 'workerContractHours', 'workerContractMinutes', 'workerLeaveDaysThisYear', 'workerLeaveDaysNextYear', 'selectedWorkerLocationIds', 'workerDefaultUnitId']);
        $this->resetErrorBag(['workerFirstName', 'workerLastName', 'workerEmail', 'workerPhone', 'workerIsExternal', 'workerCompanyName', 'workerSsin', 'workerContractHours', 'workerContractMinutes', 'workerLeaveDaysThisYear', 'workerLeaveDaysNextYear', 'selectedWorkerLocationIds', 'workerDefaultUnitId', 'workerPhoto', 'addingWorkerTeamId']);
        $this->addingWorkerTeamId = $teamId;
        $this->workerContractHours = intdiv(Worker::DEFAULT_WEEKLY_CONTRACT_MINUTES, 60);
        $this->workerContractMinutes = Worker::DEFAULT_WEEKLY_CONTRACT_MINUTES % 60;
        $this->resetWorkPatternInputs();
        if ($this->workerContractFieldEnabled()) {
            foreach (Worker::defaultWeekPattern(Worker::DEFAULT_WEEKLY_CONTRACT_MINUTES) as $day => $mins) {
                $this->workerWeekdayMinutes[(string) $day] = (string) $mins;
            }
        }
        $this->applyNewWorkerLocationDefaults();
        $this->showWorkerModal = true;
    }

    /**
     * Standaard voor een nieuwe uitvoerder: een medewerker met beperkte
     * vestigingen krijgt zijn vestigingen voorgevinkt; anders overal.
     */
    private function applyNewWorkerLocationDefaults(): void
    {
        $viewer = auth()->user();
        $allowed = $viewer instanceof User ? $viewer->accessibleLocationIds() : null;

        $this->workerClocksAllLocations = $allowed === null;
        $this->selectedWorkerLocationIds = $allowed ?? [];
        $this->workerLocationsPanelOpen = $allowed !== null;
    }

    public function updatedAddingWorkerTeamId(mixed $value): void
    {
        if ($this->showWorkerModal !== true) {
            return;
        }

        if ($value === null || $value === '') {
            $this->addingWorkerTeamId = null;

            return;
        }

        $team = InternalTeam::query()->find((int) $value);
        if ($team === null || ! $team->is_active) {
            $this->addingWorkerTeamId = null;

            return;
        }

        Gate::authorize('update', $team);
        $this->addingWorkerTeamId = (int) $team->id;
        $this->expandTeam((int) $team->id);
        $this->workerDefaultUnitId = null;
        $this->resetErrorBag(['addingWorkerTeamId', 'workerDefaultUnitId']);
    }

    /**
     * @return Collection<int, InternalTeam>
     */
    private function selectableWorkerTeams()
    {
        return InternalTeam::query()
            ->where('is_active', true)
            ->when(auth()->user() instanceof User, fn ($query) => $query->visibleTo(auth()->user()))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * Actieve teams voor de worker-modal; bij bewerken komt het huidige
     * (eventueel inactieve) team van de worker erbij zodat de select niet
     * leeg lijkt.
     *
     * @return Collection<int, InternalTeam>
     */
    private function workerModalTeams()
    {
        $teams = $this->selectableWorkerTeams();

        $currentId = $this->editingWorkerRecord()?->internal_team_id;
        if ($currentId !== null && $teams->where('id', (int) $currentId)->isEmpty()) {
            $current = InternalTeam::query()->find((int) $currentId);
            if ($current !== null) {
                $teams->push($current);
            }
        }

        return $teams;
    }

    public function updatedWorkerIsExternal(bool $value): void
    {
        if (! $value) {
            $this->workerCompanyName = '';
            $this->resetErrorBag(['workerCompanyName']);
        }
    }

    public function saveWorker(
        CreateWorkerAction $createWorker,
        UpdateWorkerAction $updateWorker,
        UpdateWorkerPhotoAction $updateWorkerPhoto,
        DeleteWorkerPhotoAction $deleteWorkerPhoto,
        SyncWorkerWeekdayMinutesAction $syncWeekPattern,
        ClearWorkerWeekdayMinutesAction $clearWeekPattern,
        SetWorkerLeaveEntitlementAction $setLeaveEntitlement,
    ): void {
        $presenceComplianceEnabled = $this->tenantPresenceComplianceEnabled();

        if ($this->leaveEntitlementEnabled()
            && (! $this->assertLeaveDays('workerLeaveDaysThisYear') || ! $this->assertLeaveDays('workerLeaveDaysNextYear'))) {
            return;
        }

        if ($this->editingWorkerId) {
            // Edit mode
            $worker = $this->authorizedWorker((int) $this->editingWorkerId);

            $this->validate(
                [
                    'addingWorkerTeamId' => ['required', 'integer'],
                ],
                [
                    'addingWorkerTeamId.required' => __('team.workers.modal.team_required'),
                ],
            );

            $team = InternalTeam::findOrFail((int) $this->addingWorkerTeamId);
            Gate::authorize('update', $team);

            $request = new UpdateWorkerRequest;
            $this->normalizeContractInputs();
            $validated = $this->validate(
                $this->workerModalValidationRules($request->rules(), $presenceComplianceEnabled),
                $this->workerModalValidationMessages($presenceComplianceEnabled),
            );

            $payload = [
                'first_name' => $validated['workerFirstName'],
                'last_name' => $validated['workerLastName'],
                'email' => $validated['workerEmail'] ?? null,
                'phone' => $validated['workerPhone'] ?? null,
                'is_external' => (bool) ($validated['workerIsExternal'] ?? false),
                'company_name' => $validated['workerCompanyName'] ?? null,
                'internal_team_id' => (int) $team->id,
                'clocks_all_locations' => $this->workerClocksAllLocations,
                'location_ids' => $this->selectedWorkerLocationsForSave(),
                'default_unit_id' => $validated['workerDefaultUnitId'] ?? null,
            ];
            if (! $this->appendContractMinutes($payload)) {
                return;
            }
            if ($presenceComplianceEnabled) {
                $payload['ssin'] = preg_replace('/\D+/', '', (string) ($validated['workerSsin'] ?? '')) ?: null;
            }

            try {
                $worker = $updateWorker->handle($worker, $payload, (int) auth()->id());
            } catch (ValidationException $e) {
                $this->mapWorkerDefaultUnitErrors($e);

                return;
            }

            $this->persistWorkerPhoto($worker, $updateWorkerPhoto, $deleteWorkerPhoto);
            $this->expandTeam((int) $team->id);
        } else {
            // Create mode
            $this->validate(
                [
                    'addingWorkerTeamId' => ['required', 'integer'],
                ],
                [
                    'addingWorkerTeamId.required' => __('team.workers.modal.team_required'),
                ],
            );

            $team = InternalTeam::findOrFail((int) $this->addingWorkerTeamId);
            Gate::authorize('update', $team);

            $request = new StoreWorkerRequest;
            $this->normalizeContractInputs();
            $validated = $this->validate(
                $this->workerModalValidationRules($request->rules(), $presenceComplianceEnabled),
                $this->workerModalValidationMessages($presenceComplianceEnabled),
            );

            try {
                $payload = [
                    'first_name' => $validated['workerFirstName'],
                    'last_name' => $validated['workerLastName'],
                    'email' => $validated['workerEmail'] ?? null,
                    'phone' => $validated['workerPhone'] ?? null,
                    'is_external' => (bool) ($validated['workerIsExternal'] ?? false),
                    'company_name' => $validated['workerCompanyName'] ?? null,
                    'clocks_all_locations' => $this->workerClocksAllLocations,
                    'location_ids' => $this->selectedWorkerLocationsForSave(),
                    'default_unit_id' => $validated['workerDefaultUnitId'] ?? null,
                ];
                if (! $this->appendContractMinutes($payload)) {
                    return;
                }
                if ($presenceComplianceEnabled) {
                    $payload['ssin'] = preg_replace('/\D+/', '', (string) ($validated['workerSsin'] ?? '')) ?: null;
                }

                $worker = $createWorker->handle($team, $payload, (int) auth()->id());
            } catch (InvalidArgumentException $e) {
                if ($e->getMessage() === 'seat_limit_exceeded') {
                    $this->addError('workerFirstName', __('team.errors.seat_limit'));

                    return;
                }

                throw $e;
            } catch (ValidationException $e) {
                $this->mapWorkerDefaultUnitErrors($e);

                return;
            }

            $this->persistWorkerPhoto($worker, $updateWorkerPhoto, $deleteWorkerPhoto);
        }

        // Create-modus met onaangeraakte voorinvulling: de seed in
        // CreateWorkerAction heeft de standaardverdeling al correct gezet.
        $skipWeekPattern = $this->editingWorkerId === null
            && $this->workerWeekdayInputsAreDefault();

        if ($this->workerContractFieldEnabled() && ! $skipWeekPattern) {
            try {
                $this->persistWeekPattern($syncWeekPattern, $clearWeekPattern, $worker->fresh());
            } catch (ValidationException $e) {
                $this->editingWorkerId = (int) $worker->id;
                $message = collect($e->errors())->flatten()->first();
                $this->addError('workerWeekdayMinutes', (string) $message);

                return;
            }
        }

        if ($this->leaveEntitlementEnabled()) {
            try {
                $setLeaveEntitlement->handle(
                    Tenant::query()->findOrFail(Tenancy::id()),
                    $worker->fresh(),
                    (int) now()->year,
                    $this->workerLeaveDaysThisYear,
                    (int) now()->year + 1,
                    $this->workerLeaveDaysNextYear,
                    (int) auth()->id(),
                );
            } catch (ValidationException $e) {
                $this->editingWorkerId = (int) $worker->id;
                foreach ($e->errors() as $field => $messages) {
                    $this->addError((string) $field, (string) ($messages[0] ?? ''));
                }

                return;
            }
        }

        $this->cancelWorkerModal();
        $this->dispatch('saved');
    }

    private function mapWorkerDefaultUnitErrors(ValidationException $e): void
    {
        $locationMessages = $e->errors()['location_ids'] ?? null;
        if (is_array($locationMessages) && $locationMessages !== []) {
            $this->addError('selectedWorkerLocationIds', (string) $locationMessages[0]);
            $this->workerLocationsPanelOpen = true;

            return;
        }

        $messages = $e->errors()['default_unit_id'] ?? null;
        if (is_array($messages) && $messages !== []) {
            $this->addError('workerDefaultUnitId', (string) $messages[0]);

            return;
        }

        throw $e;
    }

    /**
     * @param  array<string, mixed>  $requestRules
     * @return array<string, mixed>
     */
    private function workerModalValidationRules(array $requestRules, bool $presenceComplianceEnabled): array
    {
        $rules = [
            'workerFirstName' => $requestRules['first_name'],
            'workerLastName' => $requestRules['last_name'],
            'workerEmail' => $requestRules['email'],
            'workerPhone' => $requestRules['phone'],
            'workerIsExternal' => $requestRules['is_external'],
            'workerCompanyName' => $requestRules['company_name'],
            'workerPhoto' => $requestRules['photo'],
            'workerDefaultUnitId' => $requestRules['default_unit_id'],
            'workerClocksAllLocations' => $requestRules['clocks_all_locations'],
            'selectedWorkerLocationIds' => $requestRules['location_ids'],
            'selectedWorkerLocationIds.*' => $requestRules['location_ids.*'],
        ];

        if ($presenceComplianceEnabled) {
            $rules['workerSsin'] = $requestRules['ssin'];
        }

        if ($this->workerContractFieldEnabled()) {
            $rules['workerContractHours'] = ['nullable', 'integer', 'min:0', 'max:168'];
            $rules['workerContractMinutes'] = ['nullable', 'integer', 'min:0', 'max:59'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    private function workerModalValidationMessages(bool $presenceComplianceEnabled): array
    {
        $messages = [
            'workerFirstName.required' => __('team.errors.worker_name_required'),
            'workerLastName.required' => __('team.errors.worker_name_required'),
            'workerEmail.email' => __('team.errors.worker_email_invalid'),
            'workerEmail.max' => __('team.errors.worker_email_max'),
            'workerPhone.max' => __('team.errors.worker_phone_max'),
            'workerCompanyName.max' => __('team.errors.worker_company_name_max'),
            'workerPhoto.image' => __('team.errors.worker_photo_invalid'),
            'workerPhoto.mimes' => __('team.errors.worker_photo_invalid'),
            'workerPhoto.max' => __('team.errors.worker_photo_max'),
            'workerDefaultUnitId.integer' => __('team.errors.worker_default_unit_invalid'),
        ];

        if ($presenceComplianceEnabled) {
            $messages['workerSsin.regex'] = __('team.errors.worker_ssin_invalid');
        }

        if ($this->workerContractFieldEnabled()) {
            $messages['workerContractHours.integer'] = __('team.errors.worker_contract_minutes_max');
            $messages['workerContractHours.min'] = __('team.errors.worker_contract_minutes_max');
            $messages['workerContractHours.max'] = __('team.errors.worker_contract_minutes_max');
            $messages['workerContractMinutes.integer'] = __('team.errors.worker_contract_minutes_max');
            $messages['workerContractMinutes.min'] = __('team.errors.worker_contract_minutes_max');
            $messages['workerContractMinutes.max'] = __('team.errors.worker_contract_minutes_max');
        }

        return $messages;
    }

    private function tenantPresenceComplianceEnabled(): bool
    {
        $tenantId = Tenancy::id();
        if ($tenantId === null) {
            return false;
        }

        $tenant = Tenant::query()->find($tenantId);

        return $tenant instanceof Tenant && $tenant->presenceComplianceEnabled();
    }

    private function tenantTimeModuleEnabled(): bool
    {
        $tenantId = Tenancy::id();
        if ($tenantId === null) {
            return false;
        }

        $tenant = Tenant::query()->find($tenantId);

        return $tenant instanceof Tenant && $tenant->hasTimeModule();
    }

    private function leaveEntitlementEnabled(): bool
    {
        $tenant = Tenant::query()->find(Tenancy::id());

        return $tenant instanceof Tenant && $tenant->timeRosterEnabled();
    }

    private function assertLeaveDays(string $property): bool
    {
        $raw = trim(str_replace(',', '.', (string) $this->{$property}));
        $this->{$property} = $raw;
        if ($raw === '') {
            return true;
        }

        $value = is_numeric($raw) ? (float) $raw : null;
        $halves = $value === null ? 0 : (int) round($value * 2);
        if ($value === null || $value < 0 || $value > 366 || abs(($value * 2) - $halves) > 0.001) {
            $this->addError($property, __('team.errors.leave_days_invalid'));

            return false;
        }

        return true;
    }

    private function loadLeaveEntitlement(Worker $worker): void
    {
        $year = (int) now()->year;
        $rows = WorkerLeaveEntitlement::query()
            ->where('worker_id', $worker->id)
            ->whereIn('year', [$year, $year + 1])
            ->get()
            ->keyBy('year');
        $this->workerLeaveDaysThisYear = $this->leaveInput($rows->get($year)?->days);
        $this->workerLeaveDaysNextYear = $this->leaveInput($rows->get($year + 1)?->days);
    }

    private function leaveInput(mixed $days): string
    {
        if ($days === null || $days === '') {
            return '';
        }

        $halves = (int) round(((float) $days) * 2);
        $whole = intdiv($halves, 2);

        return ($halves % 2) === 0 ? (string) $whole : $whole.'.5';
    }

    private function workerContractFieldEnabled(): bool
    {
        $tenantId = Tenancy::id();
        if ($tenantId === null) {
            return false;
        }

        $tenant = Tenant::query()->find($tenantId);

        return $tenant instanceof Tenant && $tenant->hasTimeModule();
    }

    private function persistWeekPattern(
        SyncWorkerWeekdayMinutesAction $sync,
        ClearWorkerWeekdayMinutesAction $clear,
        Worker $worker,
    ): void {
        $minutes = [];
        $blank = false;
        foreach (range(1, 7) as $day) {
            $value = $this->workerWeekdayMinutes[(string) $day] ?? $this->workerWeekdayMinutes[$day] ?? '';
            if ($value === '' || $value === null) {
                $blank = true;

                continue;
            }
            $minutes[$day] = $value;
        }

        if ($minutes === []) {
            $clear->handle((int) $worker->tenant_id, $worker, (int) auth()->id());

            return;
        }

        if ($blank) {
            throw ValidationException::withMessages([
                'minutes' => __('time.schedule.month_norm.errors.pattern_weekdays'),
            ]);
        }

        $sync->handle((int) $worker->tenant_id, $worker, $minutes, (int) auth()->id());
    }

    private function workerWeekdayInputsAreDefault(): bool
    {
        $default = Worker::defaultWeekPattern(Worker::DEFAULT_WEEKLY_CONTRACT_MINUTES);
        foreach (range(1, 7) as $day) {
            $value = $this->workerWeekdayMinutes[(string) $day] ?? $this->workerWeekdayMinutes[$day] ?? '';
            if ($value === '' || (int) $value !== $default[$day]) {
                return false;
            }
        }

        return true;
    }

    private function resetWorkPatternInputs(): void
    {
        $this->workerWeekdayMinutes = [];
        foreach (range(1, 7) as $day) {
            $this->workerWeekdayMinutes[(string) $day] = '';
        }
    }

    private function loadWorkPattern(Worker $worker): void
    {
        $this->resetWorkPatternInputs();
        foreach ($worker->weekdayMinutes as $row) {
            $this->workerWeekdayMinutes[(string) $row->weekday] = (string) $row->minutes;
        }
    }

    private function normalizeContractInputs(): void
    {
        if ($this->workerContractHours === '') {
            $this->workerContractHours = null;
        }
        if ($this->workerContractMinutes === '') {
            $this->workerContractMinutes = null;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function appendContractMinutes(array &$payload): bool
    {
        if (! $this->workerContractFieldEnabled()) {
            return true;
        }

        $hours = $this->workerContractHours;
        $minutes = $this->workerContractMinutes;
        if ($hours === null && $minutes === null) {
            $payload['weekly_contract_minutes'] = null;

            return true;
        }

        $total = ((int) $hours * 60) + (int) $minutes;
        $validator = validator(
            ['weekly_contract_minutes' => $total],
            ['weekly_contract_minutes' => UpdateWorkerRequest::weeklyContractMinuteRules()],
            (new UpdateWorkerRequest)->messages(),
        );
        if ($validator->fails()) {
            $this->addError('workerContractHours', __('team.errors.worker_contract_minutes_max'));

            return false;
        }

        $payload['weekly_contract_minutes'] = $total;

        return true;
    }

    public function clearWorkerPhotoSelection(): void
    {
        $this->workerPhoto = null;
        $this->removeWorkerPhoto = true;
        $this->existingWorkerPhotoUrl = null;
        $this->resetErrorBag(['workerPhoto']);
    }

    public function workerPhotoPreviewUrl(): ?string
    {
        if ($this->workerPhoto instanceof TemporaryUploadedFile) {
            try {
                return $this->workerPhoto->temporaryUrl();
            } catch (\Throwable) {
                // Fall through to existing stored photo.
            }
        }

        return $this->existingWorkerPhotoUrl;
    }

    public function openEditWorker(int $workerId): void
    {
        $worker = $this->authorizedWorker($workerId);
        $this->editingWorkerId = $workerId;
        $this->addingWorkerTeamId = (int) $worker->internal_team_id;
        $this->workerFirstName = $worker->first_name;
        $this->workerLastName = $worker->last_name;
        $this->workerEmail = $worker->email ?? '';
        $this->workerPhone = $worker->phone ?? '';
        $this->workerIsExternal = (bool) $worker->is_external;
        $this->workerCompanyName = $worker->company_name ?? '';
        $this->workerSsin = $worker->ssin ?? '';
        $this->selectedWorkerLocationIds = $worker->assignedLocationIds();
        $this->workerClocksAllLocations = (bool) $worker->clocks_all_locations;
        $this->workerDefaultUnitId = $worker->default_unit_id !== null ? (int) $worker->default_unit_id : null;
        if ($worker->weekly_contract_minutes === null) {
            $this->workerContractHours = null;
            $this->workerContractMinutes = null;
        } else {
            $this->workerContractHours = intdiv((int) $worker->weekly_contract_minutes, 60);
            $this->workerContractMinutes = ((int) $worker->weekly_contract_minutes) % 60;
        }
        $this->loadWorkPattern($worker);
        $this->loadLeaveEntitlement($worker);
        $this->workerLocationsPanelOpen = ! $this->workerClocksAllLocations;
        $this->resetWorkerPhotoState();
        $this->existingWorkerPhotoUrl = $worker->photoPublicUrl();
        $this->showWorkerModal = true;
    }

    public function toggleWorkerLocationsPanel(): void
    {
        $this->workerLocationsPanelOpen = ! $this->workerLocationsPanelOpen;
    }

    public function cancelWorkerModal(): void
    {
        $this->reset([
            'showWorkerModal',
            'editingWorkerId',
            'addingWorkerTeamId',
            'workerFirstName',
            'workerLastName',
            'workerEmail',
            'workerPhone',
            'workerIsExternal',
            'workerCompanyName',
            'workerSsin',
            'selectedWorkerLocationIds',
            'workerLocationsPanelOpen',
            'workerClocksAllLocations',
            'workerDefaultUnitId',
            'workerContractHours',
            'workerContractMinutes',
            'workerLeaveDaysThisYear',
            'workerLeaveDaysNextYear',
            'workerWeekdayMinutes',
            'workerPhoto',
            'removeWorkerPhoto',
            'existingWorkerPhotoUrl',
        ]);
        $this->resetErrorBag(['workerFirstName', 'workerLastName', 'workerEmail', 'workerPhone', 'workerIsExternal', 'workerCompanyName', 'workerSsin', 'workerContractHours', 'workerContractMinutes', 'workerLeaveDaysThisYear', 'workerLeaveDaysNextYear', 'selectedWorkerLocationIds', 'workerDefaultUnitId', 'workerPhoto']);
    }

    /**
     * @return Collection<int, Unit>
     */
    public function availableWorkerDefaultUnits()
    {
        $query = Unit::query()
            ->with('location:id,name')
            ->where('is_active', true)
            ->whereNotNull('roster_code')
            ->where('roster_code', '!=', '')
            ->orderBy('roster_code');

        $teamId = $this->addingWorkerTeamId ?? $this->editingWorkerRecord()?->internal_team_id;
        $team = $teamId !== null ? InternalTeam::query()->find($teamId) : null;
        $clocksAll = $this->workerClocksAllLocations
            || ($team !== null && (bool) $team->clocks_all_locations);

        if (! $clocksAll) {
            $locationIds = array_values(array_map('intval', $this->selectedWorkerLocationIds));
            $hidden = $this->editingWorkerRecord()?->assignedLocationIds() ?? [];
            $query->whereIn('location_id', array_values(array_unique([...$locationIds, ...$hidden])) ?: [0]);
        }

        return $query->get(['id', 'name', 'roster_code', 'location_id']);
    }

    private function resetWorkerPhotoState(): void
    {
        $this->workerPhoto = null;
        $this->removeWorkerPhoto = false;
        $this->existingWorkerPhotoUrl = null;
    }

    private function persistWorkerPhoto(
        Worker $worker,
        UpdateWorkerPhotoAction $updateWorkerPhoto,
        DeleteWorkerPhotoAction $deleteWorkerPhoto,
    ): void {
        if ($this->workerPhoto instanceof TemporaryUploadedFile) {
            $updateWorkerPhoto->handle($worker, $this->workerPhoto, (int) auth()->id());

            return;
        }

        if ($this->removeWorkerPhoto) {
            $deleteWorkerPhoto->handle($worker, (int) auth()->id());
        }
    }

    public function resetWorkerIcon(int $workerId, ResetWorkerIconAction $resetIcon): void
    {
        $worker = $this->authorizedWorker($workerId);
        $resetIcon->handle($worker, (int) auth()->id());
    }

    public function clearWorkerClockDevice(int $workerId, ClearWorkerClockDeviceAction $clearDevice): void
    {
        $worker = $this->authorizedWorker($workerId);
        $this->authorize('clearClockDevice', $worker);
        $clearDevice->handle($worker, (int) Tenancy::id(), (int) auth()->id());
    }

    public function clearWorkerClockPin(int $workerId, ClearWorkerClockPinAction $clearPin): void
    {
        $worker = $this->authorizedWorker($workerId);
        $this->authorize('clearClockPin', $worker);
        $clearPin->handle($worker, (int) Tenancy::id(), (int) auth()->id());
    }

    public function unlockWorker(int $workerId, UnlockWorkerAction $unlock): void
    {
        $worker = $this->authorizedWorker($workerId);
        $this->authorize('unlock', $worker);
        $unlock->handle($worker, (int) Tenancy::id(), (int) auth()->id());
    }

    public function clearWorkerPasskeys(int $workerId, RevokeWorkerPasskeysAction $revokePasskeys): void
    {
        $worker = $this->authorizedWorker($workerId);
        $this->authorize('clearWorkerPasskeys', $worker);
        $revokePasskeys->handle($worker, (int) Tenancy::id(), (int) auth()->id());
    }

    public function setWorkerActive(int $workerId, bool $active, SetWorkerActiveAction $setActive): void
    {
        $worker = $this->authorizedWorker($workerId);

        try {
            $setActive->handle($worker, $active, (int) auth()->id());
        } catch (InvalidArgumentException $e) {
            if ($e->getMessage() === 'seat_limit_exceeded') {
                $this->addError('workerFirstName', __('team.errors.seat_limit'));
            }
        }
    }

    public function setWorkerTeamleader(int $workerId, bool $isTeamleader, SetWorkerTeamleaderAction $setTeamleader): void
    {
        $worker = $this->authorizedWorker($workerId);
        $setTeamleader->handle($worker, $isTeamleader, (int) auth()->id());
    }

    public function deleteWorker(int $workerId, DeleteWorkerAction $deleteWorker): void
    {
        $worker = $this->authorizedWorker($workerId);
        $deleteWorker->handle($worker, (int) auth()->id());

        if ($this->editingWorkerId === $workerId) {
            $this->cancelWorkerModal();
        }
    }

    public function editingWorkerRecord(): ?Worker
    {
        if ($this->editingWorkerId === null) {
            return null;
        }

        $worker = Worker::query()->find($this->editingWorkerId);
        if ($worker === null || Gate::denies('update', $worker->team)) {
            return null;
        }

        return $worker;
    }

    /**
     * Gekozen vestigingen. De Action negeert ze bij overal inklokken, behoudt
     * vestigingen buiten het bereik van een beperkte medewerker en bewaakt
     * de overal-vlag.
     *
     * @return list<int>
     */
    private function selectedWorkerLocationsForSave(): array
    {
        return array_values(array_unique(array_map('intval', $this->selectedWorkerLocationIds)));
    }

    /**
     * Samenvatting in de fiche: "Overal inklokken" of "Vestigingen: A, B"
     * (+N andere buiten het bereik van de kijker).
     *
     * @param  Collection<int, Location>  $visibleLocations
     */
    private function workerLocationSummary(Collection $visibleLocations): string
    {
        if ($this->workerClocksAllLocations) {
            return __('team.workers.modal.locations_summary_all');
        }

        $selected = array_values(array_unique(array_map('intval', $this->selectedWorkerLocationIds)));
        $names = $visibleLocations
            ->filter(fn (Location $location): bool => in_array((int) $location->id, $selected, true))
            ->map(fn (Location $location): string => (string) ($location->name ?: $location->address))
            ->values()
            ->all();
        $hiddenCount = count($selected) - count($names);

        if ($names === [] && $hiddenCount <= 0) {
            return __('team.workers.modal.locations_summary_none');
        }

        if ($hiddenCount > 0) {
            $names[] = __('team.workers.modal.locations_summary_hidden', ['count' => $hiddenCount]);
        }

        return __('team.workers.modal.locations_summary_selected', ['names' => implode(', ', $names)]);
    }

    private function authorizedWorker(int $workerId): Worker
    {
        $worker = Worker::findOrFail($workerId);
        Gate::authorize('update', $worker->team);
        $this->authorize('update', $worker);

        return $worker;
    }

    private function expandTeam(int $teamId): void
    {
        if (! in_array($teamId, $this->expandedTeamIds, true)) {
            $this->expandedTeamIds[] = $teamId;
        }
    }

    // --- Worker CSV / Excel import ----------------------------------------

    public function downloadSampleCsv(): StreamedResponse
    {
        $this->authorize('create', InternalTeam::class);

        $headers = ['team_name', 'first_name', 'last_name', 'email', 'phone', 'company_name', 'location_names'];

        $sampleRow = [
            __('team.workers.import_sample.team_name'),
            __('team.workers.import_sample.first_name'),
            __('team.workers.import_sample.last_name'),
            __('team.workers.import_sample.email'),
            __('team.workers.import_sample.phone'),
            __('team.workers.import_sample.company_name'),
            __('team.workers.import_sample.location_names'),
        ];

        return response()->streamDownload(function () use ($headers, $sampleRow) {
            echo "\xEF\xBB\xBF";
            $file = fopen('php://output', 'w');
            fputcsv($file, $headers);
            fputcsv($file, $sampleRow);
            fclose($file);
        }, 'winprox_workers_sample.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function downloadSampleXlsx(): StreamedResponse
    {
        $this->authorize('create', InternalTeam::class);

        $rows = [
            ['team_name', 'first_name', 'last_name', 'email', 'phone', 'company_name', 'location_names'],
            [
                __('team.workers.import_sample.team_name'),
                __('team.workers.import_sample.first_name'),
                __('team.workers.import_sample.last_name'),
                __('team.workers.import_sample.email'),
                __('team.workers.import_sample.phone'),
                __('team.workers.import_sample.company_name'),
                __('team.workers.import_sample.location_names'),
            ],
        ];

        return response()->streamDownload(function () use ($rows) {
            $tempPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'winprox-workers-sample-'.uniqid('', true).'.xlsx';
            try {
                MinimalXlsxWriter::write($tempPath, $rows);
                readfile($tempPath);
            } finally {
                @unlink($tempPath);
            }
        }, 'winprox_workers_sample.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function openWorkerImportModal(): void
    {
        $this->authorize('create', InternalTeam::class);
        $this->workerImportFile = null;
        $this->workerImportErrors = [];
        $this->workerImportedCount = null;
        $this->workersImportNotice = null;
        $this->showWorkerImportModal = true;
    }

    public function openClockPointQr(EnsureDefaultClockPointAction $ensure): void
    {
        $this->authorize('create', InternalTeam::class);

        $tenant = Tenant::query()->findOrFail(Tenancy::id());
        $clockPoint = $ensure->handle($tenant, __('team.clock_point_qr.default_name'), auth()->id());
        $this->authorize('view', $clockPoint);

        $this->redirect(route('time.clock-points.qr', $clockPoint), navigate: false);
    }

    public function closeWorkerImportModal(): void
    {
        $this->showWorkerImportModal = false;
        $this->workerImportFile = null;
        $this->workerImportErrors = [];
        $this->workerImportedCount = null;
    }

    public function importWorkers(ImportWorkersAction $importWorkers): void
    {
        $this->authorize('create', InternalTeam::class);

        if ($this->workerImportFile === null || ! ($this->workerImportFile instanceof TemporaryUploadedFile)) {
            $this->workerImportErrors = [__('team.errors.import_file_required')];

            return;
        }

        $validator = Validator::make(
            ['file' => $this->workerImportFile],
            ImportWorkersRequest::getReusableRules(),
            ImportWorkersRequest::getReusableMessages()
        );

        if ($validator->fails()) {
            $this->workerImportErrors = $validator->errors()->all();

            return;
        }

        $dto = new ImportWorkersData(
            filePath: $this->workerImportFile->getRealPath(),
            originalName: $this->workerImportFile->getClientOriginalName(),
        );

        $result = $importWorkers->handle($dto, Tenancy::id(), (int) auth()->id());

        if ($result['success']) {
            $this->workerImportedCount = $result['count'];
            $this->workerImportErrors = [];
            $this->workersImportNotice = __('team.workers.flash.imported', ['count' => $result['count']]);
            $this->workersImportNoticeType = 'success';
            $this->closeWorkerImportModal();
        } else {
            $this->workerImportErrors = $result['errors'];
        }
    }

    public function deleteWorkerImportBatch(string $batchId, DeleteWorkerImportBatchAction $deleteBatch): void
    {
        $this->authorize('create', InternalTeam::class);

        $tenantId = Tenancy::id();
        $summary = WorkerImportBatchRegistry::summary($tenantId, $batchId);

        if (! $summary['can_delete']) {
            $this->workersImportNotice = __('team.import_history.nothing_deletable');
            $this->workersImportNoticeType = 'error';

            return;
        }

        $dto = new DeleteWorkerImportBatchData(importBatchId: $batchId);
        $result = $deleteBatch->handle($dto, $tenantId, (int) auth()->id());

        if ($result['success']) {
            $teamsDeleted = (int) ($result['deleted_team_count'] ?? 0);

            if ($result['preserved_count'] > 0) {
                $this->workersImportNotice = $teamsDeleted > 0
                    ? __('team.import_history.partially_deleted_with_teams', [
                        'deleted' => $result['deleted_count'],
                        'preserved' => $result['preserved_count'],
                        'teams' => $teamsDeleted,
                    ])
                    : __('team.import_history.partially_deleted', [
                        'deleted' => $result['deleted_count'],
                        'preserved' => $result['preserved_count'],
                    ]);
            } else {
                $this->workersImportNotice = $teamsDeleted > 0
                    ? __('team.import_history.fully_deleted_with_teams', [
                        'count' => $result['deleted_count'],
                        'teams' => $teamsDeleted,
                    ])
                    : __('team.import_history.fully_deleted', [
                        'count' => $result['deleted_count'],
                    ]);
            }

            $this->workersImportNoticeType = 'success';
        } else {
            $this->workersImportNotice = $result['errors'][0] ?? __('team.import_history.delete_failed');
            $this->workersImportNoticeType = 'error';
        }
    }

    /**
     * Eerst alleen uitvoerders van de locaties van de kijker. Een gekozen
     * vestiging toont daarna alleen wie eraan gekoppeld is. Een team dat
     * overal mag inklokken blijft met al zijn uitvoerders zichtbaar.
     */
    public function visibleTeamWorkers(InternalTeam $team): Collection
    {
        $workers = $team->workers;
        $viewer = auth()->user();
        if ($viewer instanceof User) {
            $workers = $workers
                ->filter(fn (Worker $worker): bool => $worker->isVisibleTo($viewer))
                ->values();
        }

        $locationId = $this->locationFilter;
        if ($locationId === null || $team->clocks_all_locations) {
            return $workers;
        }

        $locationId = (int) $locationId;

        return $workers
            ->filter(fn (Worker $worker): bool => (bool) $worker->clocks_all_locations
                || $worker->locations->contains(
                    fn (Location $location): bool => (int) $location->id === $locationId,
                ))
            ->values();
    }

    public function render()
    {
        $user = auth()->user();
        $canManageUsers = $user->can('create', User::class);

        $isBackoffice = $this->isBackofficeSection();

        $colleagues = $isBackoffice
            ? User::where('tenant_id', Tenancy::id())
                ->where('is_superuser', false)
                ->visibleTo($user)
                ->when(trim($this->search) !== '', function ($query) {
                    $term = '%'.trim($this->search).'%';
                    $query->where(function ($userQuery) use ($term) {
                        $userQuery->where('name', 'like', $term)
                            ->orWhere('email', 'like', $term);
                    });
                })
                ->orderBy('name')
                ->get()
            : collect();

        $teams = $isBackoffice
            ? collect()
            : InternalTeam::with([
                'translations',
                'workers' => fn ($q) => $q->with('locations')->orderBy('first_name')->orderBy('last_name'),
            ])
                ->when($user instanceof User, fn ($query) => $query->visibleTo($user))
                ->when(trim($this->search) !== '', function ($query) {
                    $term = '%'.trim($this->search).'%';
                    $query->where(function ($teamQuery) use ($term) {
                        $teamQuery->where('name', 'like', $term)
                            ->orWhereHas('workers', function ($workerQuery) use ($term) {
                                $workerQuery->where('first_name', 'like', $term)
                                    ->orWhere('last_name', 'like', $term);
                            });
                    });
                })
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get();

        if (! $isBackoffice && $this->locationFilter !== null) {
            $teams = $teams
                ->filter(fn (InternalTeam $team): bool => $this->visibleTeamWorkers($team)->isNotEmpty())
                ->values();
        }

        if (! $isBackoffice && trim($this->search) !== '') {
            foreach ($teams as $team) {
                $this->expandTeam((int) $team->id);
            }
        }

        $categories = $isBackoffice
            ? collect()
            : Category::where('tenant_id', Tenancy::id())
                ->with('translations')
                ->orderBy('name')
                ->get(['id', 'name', 'original_language']);

        $teamTranslationLocales = config('locales.labels', []);
        if ($this->showTeamModal && $this->editingTeamId !== null) {
            $editingTeam = InternalTeam::query()->find($this->editingTeamId);

            if ($editingTeam !== null) {
                $sourceLocale = $editingTeam->normalizedOriginalLanguage();
                $teamTranslationLocales = array_filter(
                    $teamTranslationLocales,
                    fn (string $label, string $code): bool => $code !== $sourceLocale,
                    ARRAY_FILTER_USE_BOTH,
                );
            }
        }

        $locationQuery = Location::query()->orderBy('name');
        $scopeLocationIds = $user->accessibleLocationIds();
        if ($scopeLocationIds !== null) {
            $locationQuery->whereIn('id', $scopeLocationIds);
        }
        $filterLocations = $isBackoffice
            ? collect()
            : $locationQuery->get(['id', 'name', 'address']);

        $allLocations = Location::query()
            ->when($user instanceof User, fn ($query) => $query->accessibleTo($user))
            ->orderBy('name')
            ->get(['id', 'name', 'address']);

        $tenantId = Tenancy::id();
        $tenant = $tenantId !== null ? Tenant::query()->find($tenantId) : null;
        $workerImportBatches = $isBackoffice
            ? collect()
            : WorkerImportBatchRegistry::recentBatchesForTenant($tenantId)
                ->map(fn (array $batch) => array_merge(
                    $batch,
                    WorkerImportBatchRegistry::summary($tenantId, $batch['batch_id']),
                ));

        $teamNav = [
            'firstId' => null,
            'prevId' => null,
            'nextId' => null,
            'lastId' => null,
        ];

        if ($this->viewingTeam !== null) {
            $this->viewingTeam->load([
                'translations',
                'workers' => fn ($q) => $q->with('locations')
                    ->withCount([
                        'teamDocuments as active_team_documents_count' => fn ($d) => $d->withLibraryStatus('active'),
                        'teamAnnouncements as active_team_announcements_count' => fn ($a) => $a->withLibraryStatus('active'),
                    ])
                    ->orderBy('first_name')->orderBy('last_name'),
            ]);
            $orderedIds = InternalTeam::query()->visibleTo($user)->orderBy('sort_order')->orderBy('name')->pluck('id');
            $position = $orderedIds->search(fn (mixed $id): bool => (int) $id === (int) $this->viewingTeam->id);
            if ($position !== false) {
                $teamNav = [
                    'firstId' => $orderedIds->first(),
                    'prevId' => $orderedIds->get($position - 1),
                    'nextId' => $orderedIds->get($position + 1),
                    'lastId' => $orderedIds->last(),
                ];
            }
        }

        return view('livewire.pages.team', [
            'colleagues' => $colleagues,
            'teams' => $teams,
            'workerImportBatches' => $workerImportBatches,
            'canManageUsers' => $canManageUsers,
            'canManageTeams' => $user->can('create', InternalTeam::class),
            'canEditContent' => $user->can('manageContent', InternalTeam::class),
            'canSyncTeamCategories' => $this->canSyncOpenedTeamCategories(),
            'hasTimeModule' => $tenant?->hasTimeModule() ?? false,
            'requiresWorkerPin' => $tenant?->requiresWorkerPin() ?? false,
            'timeRosterEnabled' => $tenant?->timeRosterEnabled() ?? false,
            'allowsExternalWorkers' => $tenant?->allowsExternalWorkers() ?? false,
            'workMenuIssuesTasksEnabled' => $tenant?->workMenuIssuesTasksEnabled() ?? true,
            'presenceComplianceEnabled' => $tenant instanceof Tenant && $tenant->presenceComplianceEnabled(),
            'isCheckmate' => $tenant instanceof Tenant && $tenant->checkmateMode(),
            'canImportWorkers' => $tenant?->hasCsvWorkersImport() ?? false,
            'roles' => User::ROLES,
            'categories' => $isBackoffice ? collect() : $categories,
            'teamTranslationLocales' => $teamTranslationLocales,
            'filterLocations' => $filterLocations,
            'allLocations' => $allLocations,
            'workerLocationSummary' => $this->showWorkerModal ? $this->workerLocationSummary($allLocations) : '',
            'workerDefaultUnits' => $this->showWorkerModal ? $this->availableWorkerDefaultUnits() : collect(),
            'workerModalTeams' => $this->showWorkerModal
                ? $this->workerModalTeams()
                : collect(),
            'teamNav' => $teamNav,
            'punchClockTeams' => InternalTeam::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }
}
