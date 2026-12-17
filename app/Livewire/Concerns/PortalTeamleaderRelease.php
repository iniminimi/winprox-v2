<?php

namespace App\Livewire\Concerns;

use App\Actions\Portal\TeamleaderReleaseWorkerClockDeviceAction;
use App\Actions\Portal\TeamleaderReleaseWorkerClockPinAction;
use App\Actions\Portal\TeamleaderReleaseWorkerIconAction;
use App\Actions\Portal\TeamleaderUnlockWorkerAction;
use App\Actions\Time\ConfirmWorkerClockPinAction;
use App\Http\Requests\Time\WorkerClockPinRequest;
use App\Models\InternalTeam;
use App\Models\Worker;
use App\Support\Portal\WorkerIcon;
use Illuminate\Validation\Rule;

/**
 * Gedeeld gedrag voor unit-QR en Clock Point: teamleader mag een geblokkeerde
 * collega ontgrendelen of een nieuw icoon laten kiezen, en (Clock Point) een
 * toestel of pincode van een collega vrijgeven.
 *
 * @phpstan-require-extends \Livewire\Component
 */
trait PortalTeamleaderRelease
{
    public bool $showReleasePanel = false;

    public ?int $release_worker_id = null;

    public string $release_teamleader_icon_slug = '';

    public string $release_teamleader_pin = '';

    public bool $showPinReleasePanel = false;

    public ?int $release_pin_worker_id = null;

    public string $release_pin_teamleader_icon_slug = '';

    public string $release_pin_teamleader_pin = '';

    public bool $showDeviceReleasePanel = false;

    public ?int $release_device_worker_id = null;

    public string $release_device_teamleader_icon_slug = '';

    public string $release_device_pin = '';

    /** PIN-tenant: gsm vrijgeven bevestigt met pincode, niet met een icoon. */
    public function portalReleaseConfirmsWithPin(): bool
    {
        return false;
    }

    public function toggleReleasePanel(): void
    {
        $this->showReleasePanel = ! $this->showReleasePanel;
        if (! $this->showReleasePanel) {
            $this->resetReleaseForm();
        }
    }

    /** @return \Illuminate\Support\Collection<int, Worker> */
    public function blockedReleaseCandidates()
    {
        $team = $this->portalReleaseTeam();
        $teamleader = $this->portalTeamleaderWorker();

        if ($team === null) {
            return collect();
        }

        return Worker::query()
            ->where('internal_team_id', $team->id)
            ->where('is_active', true)
            ->whereNotNull('field_icon_locked_at')
            ->when($teamleader !== null, fn ($query) => $query->where('id', '!=', $teamleader->id))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();
    }

    public function releaseColleagueIcon(TeamleaderReleaseWorkerIconAction $releaseIcon): void
    {
        $teamleader = $this->portalTeamleaderWorker();
        $team = $this->portalReleaseTeam();

        if ($teamleader === null || $team === null) {
            return;
        }

        $this->validate([
            'release_teamleader_icon_slug' => ['required', 'string', Rule::in(WorkerIcon::SLUGS)],
            'release_worker_id' => ['required', 'integer'],
        ], [
            'release_teamleader_icon_slug.required' => __('portal.worker.errors.icon_required'),
            'release_worker_id.required' => __('portal.teamleader.errors.colleague_required'),
        ]);

        $expected = trim((string) $teamleader->field_icon_slug);
        if ($expected === '' || $this->release_teamleader_icon_slug !== $expected) {
            $this->addError('release_teamleader_icon_slug', __('portal.teamleader.errors.icon_wrong'));

            return;
        }

        $target = Worker::query()
            ->where('internal_team_id', $team->id)
            ->whereKey($this->release_worker_id)
            ->first();

        if ($target === null || $target->field_icon_locked_at === null) {
            $this->addError('release_worker_id', __('portal.teamleader.errors.colleague_not_found'));

            return;
        }

        if ((int) $target->id === (int) $teamleader->id) {
            $this->addError('release_worker_id', __('portal.teamleader.errors.cannot_release'));

            return;
        }

        try {
            $releaseIcon->handle($team, $teamleader, $target);
        } catch (\InvalidArgumentException) {
            $this->addError('release_worker_id', __('portal.teamleader.errors.cannot_release'));

            return;
        }

        $this->resetReleaseForm();
        $this->showReleasePanel = false;
        $this->portalReleaseFlash('portal.teamleader.released_ok', ['name' => $target->displayName()]);
    }

    /** Ontgrendelen: alleen de blokkade weg, icoon, pincode en gsm blijven staan. */
    public function unlockColleague(TeamleaderUnlockWorkerAction $unlock): void
    {
        $teamleader = $this->portalTeamleaderWorker();
        $team = $this->portalReleaseTeam();

        if ($teamleader === null || $team === null) {
            return;
        }

        $this->validate(
            ['release_worker_id' => ['required', 'integer']],
            ['release_worker_id.required' => __('portal.teamleader.errors.colleague_required')],
        );

        if (! $this->confirmTeamleaderIdentity($teamleader, 'release_teamleader_icon_slug', 'release_teamleader_pin')) {
            return;
        }

        $target = Worker::query()
            ->where('internal_team_id', $team->id)
            ->whereKey($this->release_worker_id)
            ->first();

        if ($target === null || $target->field_icon_locked_at === null) {
            $this->addError('release_worker_id', __('portal.teamleader.errors.colleague_not_found'));

            return;
        }

        try {
            $unlock->handle($team, $teamleader, $target);
        } catch (\InvalidArgumentException) {
            $this->addError('release_worker_id', __('portal.teamleader.errors.cannot_release'));

            return;
        }

        $this->resetReleaseForm();
        $this->showReleasePanel = false;
        $this->portalReleaseFlash('portal.teamleader.unlocked_ok', ['name' => $target->displayName()]);
    }

    /** @return \Illuminate\Support\Collection<int, Worker> */
    public function clockPinReleaseCandidates()
    {
        $team = $this->portalReleaseTeam();
        $teamleader = $this->portalTeamleaderWorker();

        if ($team === null) {
            return collect();
        }

        return Worker::query()
            ->where('internal_team_id', $team->id)
            ->where('is_active', true)
            ->whereNotNull('clock_pin_hash')
            ->where('clock_pin_hash', '!=', '')
            ->when($teamleader !== null, fn ($query) => $query->where('id', '!=', $teamleader->id))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();
    }

    public function togglePinReleasePanel(): void
    {
        $this->showPinReleasePanel = ! $this->showPinReleasePanel;
        if (! $this->showPinReleasePanel) {
            $this->resetPinReleaseForm();
        }
    }

    /** Pincode van een collega wissen: die kiest bij de volgende aanmelding een nieuwe. */
    public function releaseColleagueClockPin(TeamleaderReleaseWorkerClockPinAction $releasePin): void
    {
        $teamleader = $this->portalTeamleaderWorker();
        $team = $this->portalReleaseTeam();

        if ($teamleader === null || $team === null) {
            return;
        }

        $this->validate(
            ['release_pin_worker_id' => ['required', 'integer']],
            ['release_pin_worker_id.required' => __('portal.teamleader.errors.device_colleague_required')],
        );

        if (! $this->confirmTeamleaderIdentity($teamleader, 'release_pin_teamleader_icon_slug', 'release_pin_teamleader_pin')) {
            return;
        }

        $target = Worker::query()
            ->where('internal_team_id', $team->id)
            ->whereKey($this->release_pin_worker_id)
            ->first();

        if ($target === null || ! $target->hasClockPin()) {
            $this->addError('release_pin_worker_id', __('portal.teamleader.errors.pin_colleague_not_found'));

            return;
        }

        try {
            $releasePin->handle($team, $teamleader, $target);
        } catch (\InvalidArgumentException) {
            $this->addError('release_pin_worker_id', __('portal.teamleader.errors.cannot_release'));

            return;
        }

        $this->resetPinReleaseForm();
        $this->showPinReleasePanel = false;
        $this->portalReleaseFlash('portal.teamleader.pin_released_ok', ['name' => $target->displayName()]);
    }

    /** @return \Illuminate\Support\Collection<int, Worker> */
    public function clockDeviceReleaseCandidates()
    {
        $team = $this->portalReleaseTeam();

        if ($team === null) {
            return collect();
        }

        // De teamleader staat ook in de lijst: na gewiste browserdata of een
        // nieuwe gsm moet de eigen koppeling vrijgegeven kunnen worden.
        return Worker::query()
            ->where('internal_team_id', $team->id)
            ->where('is_active', true)
            ->whereNotNull('clock_device_id')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();
    }

    public function toggleDeviceReleasePanel(): void
    {
        $this->showDeviceReleasePanel = ! $this->showDeviceReleasePanel;
        if (! $this->showDeviceReleasePanel) {
            $this->release_device_worker_id = null;
            $this->release_device_teamleader_icon_slug = '';
            $this->release_device_pin = '';
            $this->resetErrorBag(['release_device_teamleader_icon_slug', 'release_device_pin', 'release_device_worker_id']);
        }
    }

    public function releaseColleagueClockDevice(TeamleaderReleaseWorkerClockDeviceAction $releaseDevice): void
    {
        $teamleader = $this->portalTeamleaderWorker();
        $team = $this->portalReleaseTeam();

        if ($teamleader === null || $team === null) {
            return;
        }

        if ($this->portalReleaseConfirmsWithPin()) {
            $this->validate([
                'release_device_pin' => WorkerClockPinRequest::verifyRulesFor()['pin_code'],
                'release_device_worker_id' => ['required', 'integer'],
            ], [
                'release_device_pin.required' => __('portal.worker.errors.pin_required'),
                'release_device_pin.regex' => __('portal.worker.errors.pin_invalid'),
                'release_device_worker_id.required' => __('portal.teamleader.errors.device_colleague_required'),
            ]);

            $confirmed = app(ConfirmWorkerClockPinAction::class)->handle(
                $teamleader,
                $this->release_device_pin,
                (int) $teamleader->tenant_id,
            );
            if ($confirmed === null) {
                $this->release_device_pin = '';
                $this->addError('release_device_pin', __('portal.worker.errors.pin_wrong'));

                return;
            }
        } else {
            $this->validate([
                'release_device_teamleader_icon_slug' => ['required', 'string', Rule::in(WorkerIcon::SLUGS)],
                'release_device_worker_id' => ['required', 'integer'],
            ], [
                'release_device_teamleader_icon_slug.required' => __('portal.worker.errors.icon_required'),
                'release_device_worker_id.required' => __('portal.teamleader.errors.device_colleague_required'),
            ]);

            $expected = trim((string) $teamleader->field_icon_slug);
            if ($expected === '' || $this->release_device_teamleader_icon_slug !== $expected) {
                $this->addError('release_device_teamleader_icon_slug', __('portal.teamleader.errors.icon_wrong'));

                return;
            }
        }

        $target = Worker::query()
            ->where('internal_team_id', $team->id)
            ->whereKey($this->release_device_worker_id)
            ->first();

        if ($target === null || $target->clock_device_id === null) {
            $this->addError('release_device_worker_id', __('portal.teamleader.errors.device_colleague_not_found'));

            return;
        }

        try {
            $releaseDevice->handle($team, $teamleader, $target);
        } catch (\InvalidArgumentException) {
            $this->addError('release_device_worker_id', __('portal.teamleader.errors.cannot_release'));

            return;
        }

        $this->release_device_worker_id = null;
        $this->release_device_teamleader_icon_slug = '';
        $this->release_device_pin = '';
        $this->showDeviceReleasePanel = false;
        $this->portalReleaseFlash('portal.teamleader.device_released_ok', ['name' => $target->displayName()]);
    }

    protected function resetReleaseForm(): void
    {
        $this->release_worker_id = null;
        $this->release_teamleader_icon_slug = '';
        $this->release_teamleader_pin = '';
        $this->resetErrorBag(['release_teamleader_icon_slug', 'release_teamleader_pin', 'release_worker_id', 'release_identify']);
    }

    protected function resetPinReleaseForm(): void
    {
        $this->release_pin_worker_id = null;
        $this->release_pin_teamleader_icon_slug = '';
        $this->release_pin_teamleader_pin = '';
        $this->resetErrorBag(['release_pin_teamleader_icon_slug', 'release_pin_teamleader_pin', 'release_pin_worker_id']);
    }

    /**
     * Teamleader bevestigt zichzelf: met de eigen pincode als de organisatie
     * pincodes gebruikt, anders met het eigen icoon.
     */
    private function confirmTeamleaderIdentity(Worker $teamleader, string $iconField, string $pinField): bool
    {
        if ($this->portalReleaseConfirmsWithPin()) {
            $this->validate([
                $pinField => WorkerClockPinRequest::verifyRulesFor()['pin_code'],
            ], [
                $pinField.'.required' => __('portal.worker.errors.pin_required'),
                $pinField.'.regex' => __('portal.worker.errors.pin_invalid'),
            ]);

            $confirmed = app(ConfirmWorkerClockPinAction::class)->handle(
                $teamleader,
                (string) $this->{$pinField},
                (int) $teamleader->tenant_id,
            );
            if ($confirmed === null) {
                $this->{$pinField} = '';
                $this->addError($pinField, __('portal.worker.errors.pin_wrong'));

                return false;
            }

            return true;
        }

        $this->validate([
            $iconField => ['required', 'string', Rule::in(WorkerIcon::SLUGS)],
        ], [
            $iconField.'.required' => __('portal.worker.errors.icon_required'),
        ]);

        $expected = trim((string) $teamleader->field_icon_slug);
        if ($expected === '' || $this->{$iconField} !== $expected) {
            $this->addError($iconField, __('portal.teamleader.errors.icon_wrong'));

            return false;
        }

        return true;
    }

    /** Ingelogde teamleader op dit portaal (unit of team). */
    abstract protected function portalTeamleaderWorker(): ?Worker;

    /** Team waarvoor vrijgave geldt. */
    abstract protected function portalReleaseTeam(): ?InternalTeam;

    /** @param  array<string, mixed>  $replace */
    abstract protected function portalReleaseFlash(string $key, array $replace = []): void;
}
