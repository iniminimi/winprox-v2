<?php

namespace App\Livewire\Time;

use App\Actions\Cameras\UnlinkCameraAction;
use App\Actions\Screens\AssertDisplayLinkedAction;
use App\Actions\Screens\DisableSenseOnScreenAction;
use App\Actions\Screens\EnableSenseOnScreenAction;
use App\Actions\Screens\EnsureClockScreenAction;
use App\Actions\Sense\UpdateSenseDisplayLocaleAction;
use App\Actions\Ops\ResolveHardwareDeviceByMacAction;
use App\Actions\Time\ConfirmClockDisplayClaimAction;
use App\Actions\Time\DeleteClockDisplayImageAction;
use App\Actions\Time\DenyClockDisplayClaimAction;
use App\Actions\Time\IssueClockDisplayPairingCodeAction;
use App\Actions\Time\ListClockDisplayPairHistoryAction;
use App\Actions\Time\UnlinkClockPointDisplayAction;
use App\Actions\Time\UpdateClockDisplayAlbumWindowsAction;
use App\Actions\Time\UpdateClockDisplayScheduleAction;
use App\Actions\Time\UpdateClockDisplaySoundAction;
use App\Actions\Time\UploadClockDisplayImageAction;
use App\Models\ClockDisplayClaim;
use App\Models\ClockDisplayImage;
use App\Models\ClockPoint;
use App\Models\HardwareDevice;
use App\Models\User;
use App\Support\EntityDetailNavigation;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Koppelscherm voor één Clock Point → TFT-klokscherm (ESP32).
 * Route-naam time.clock-displays.* valt buiten de Checkmate-whitelist —
 * schermkoppeling is daar onzichtbaar (404), Clock Point zelf niet.
 */
#[Layout('components.layouts.app')]
#[Title('WinProx')]
class ClockDisplayPair extends Component
{
    use AuthorizesRequests, WithFileUploads;

    public ClockPoint $clockPoint;

    public ?string $pairingCode = null;

    public bool $confirmUnlink = false;

    public bool $confirmReplaceCamera = false;

    public ?string $displayOnFrom = null;

    public ?string $displayOnUntil = null;

    public bool $displaySoundEnabled = true;

    public ?TemporaryUploadedFile $albumPhoto = null;

    public bool $albumGlobal = false;

    public ?string $album1From = null;

    public ?string $album1Until = null;

    public ?string $album2From = null;

    public ?string $album2Until = null;

    public string $albumMode = 'none';

    /** Weekdagen waarop het rust-scherm actief is: index 0 = ma … 6 = zo. */
    public array $albumDays = [true, true, true, true, true, false, false];

    public function mount(ClockPoint $clockPoint): void
    {
        $this->authorize('manageDisplay', $clockPoint);
        $this->clockPoint = $clockPoint;
        $hm = fn (?string $t) => $t !== null ? substr((string) $t, 0, 5) : null;
        $this->displayOnFrom = $hm($clockPoint->display_on_from);
        $this->displayOnUntil = $hm($clockPoint->display_on_until);
        $this->displaySoundEnabled = (bool) ($clockPoint->display_sound_enabled ?? true);
        $this->album1From = $hm($clockPoint->album1_from);
        $this->album1Until = $hm($clockPoint->album1_until);
        $this->album2From = $hm($clockPoint->album2_from);
        $this->album2Until = $hm($clockPoint->album2_until);
        $this->albumMode = $clockPoint->album_mode ?? 'none';
        $days = $clockPoint->album_days ?? 31;
        for ($i = 0; $i < 7; $i++) {
            $this->albumDays[$i] = (bool) ($days & (1 << $i));
        }
        $this->clampAlbumToSchedule();
    }

    /** Schermuren live gewijzigd: album-keuzes buiten de nieuwe grenzen wissen. */
    public function updatedDisplayOnFrom(): void
    {
        $this->clampAlbumToSchedule();
    }

    public function updatedDisplayOnUntil(): void
    {
        $this->clampAlbumToSchedule();
    }

    /** Album-slots mogen enkel binnen de schermuren liggen; 'altijd aan' = geen grens. */
    private function clampAlbumToSchedule(): void
    {
        foreach (['album1From', 'album1Until', 'album2From', 'album2Until'] as $prop) {
            if ($this->{$prop} !== null && $this->{$prop} !== '' && ! $this->slotWithinDisplayHours($this->{$prop})) {
                $this->{$prop} = null;
            }
        }
    }

    private function slotWithinDisplayHours(string $slot): bool
    {
        $from = $this->displayOnFrom ?: null;
        $until = $this->displayOnUntil ?: null;
        if ($from === null || $until === null) {
            return true;
        }

        return $from <= $until
            ? ($slot >= $from && $slot <= $until)
            : ($slot >= $from || $slot <= $until);
    }

    public function issueCode(IssueClockDisplayPairingCodeAction $issue): void
    {
        $this->authorize('manageDisplay', $this->clockPoint);
        $code = $issue->handle($this->clockPoint->fresh(), (int) $this->clockPoint->tenant_id, auth()->id());
        // Toon leesbaar als XXXX-XXXX; opgeslagen staat hij genormaliseerd.
        $this->pairingCode = substr($code, 0, 4).'-'.substr($code, 4);
    }

    public function confirmClaim(int $claimId, ConfirmClockDisplayClaimAction $confirm): void
    {
        $this->authorize('manageDisplay', $this->clockPoint);

        $claim = $this->resolveClaim($claimId);
        if ($claim === null) {
            session()->flash('time_flash', __('time.clock_displays.errors.claim_not_found'));

            return;
        }

        try {
            $confirm->handle($claim, (int) $this->clockPoint->tenant_id, auth()->id());
        } catch (InvalidArgumentException $e) {
            session()->flash('time_flash', __('time.clock_displays.errors.'.$e->getMessage()));

            return;
        }

        $this->pairingCode = null;
        session()->flash('time_flash', __('time.clock_displays.confirmed'));
    }

    public function denyClaim(int $claimId, DenyClockDisplayClaimAction $deny): void
    {
        $this->authorize('manageDisplay', $this->clockPoint);

        $claim = $this->resolveClaim($claimId);
        if ($claim === null) {
            session()->flash('time_flash', __('time.clock_displays.errors.claim_not_found'));

            return;
        }

        try {
            $deny->handle($claim, (int) $this->clockPoint->tenant_id, auth()->id());
        } catch (InvalidArgumentException $e) {
            session()->flash('time_flash', __('time.clock_displays.errors.'.$e->getMessage()));

            return;
        }

        session()->flash('time_flash', __('time.clock_displays.denied'));
    }

    public function unlink(UnlinkClockPointDisplayAction $unlink): void
    {
        $this->authorize('manageDisplay', $this->clockPoint);
        $this->confirmUnlink = false;

        try {
            $unlink->handle($this->clockPoint->fresh(), (int) $this->clockPoint->tenant_id, auth()->id());
        } catch (InvalidArgumentException $e) {
            session()->flash('time_flash', __('time.clock_displays.errors.'.$e->getMessage()));

            return;
        }

        session()->flash('time_flash', __('time.clock_displays.unlinked'));
    }

    /**
     * Camera vervangen: alleen de camera ontkoppelen, het scherm blijft gekoppeld.
     * Daarna biedt het scherm wifi en een ticket aan de nieuwe camera (camera_share).
     */
    public function replaceCamera(UnlinkCameraAction $unlink): void
    {
        $this->confirmReplaceCamera = false;
        $camera = $this->clockPoint->fresh()?->boxCamera;
        if ($camera !== null) {
            $this->authorize('replace', $camera);
        }
        if ($camera === null || ! $camera->isLinked()) {
            session()->flash('time_flash', __('time.clock_displays.errors.camera_not_linked'));

            return;
        }

        try {
            $unlink->handle($camera, (int) $this->clockPoint->tenant_id, auth()->id());
        } catch (ValidationException) {
            session()->flash('time_flash', __('time.clock_displays.errors.camera_not_linked'));

            return;
        }

        session()->flash('time_flash', __('time.clock_displays.camera_replaced'));
    }

    public function saveSchedule(UpdateClockDisplayScheduleAction $update): void
    {
        $this->authorize('manageDisplay', $this->clockPoint);

        $validated = $this->validate([
            'displayOnFrom' => ['nullable', 'date_format:H:i', 'required_with:displayOnUntil'],
            'displayOnUntil' => ['nullable', 'date_format:H:i', 'required_with:displayOnFrom'],
        ], [], [
            'displayOnFrom' => __('time.clock_displays.schedule.from'),
            'displayOnUntil' => __('time.clock_displays.schedule.until'),
        ]);

        try {
            $update->handle(
                $this->clockPoint->fresh(),
                (int) $this->clockPoint->tenant_id,
                auth()->id(),
                $validated['displayOnFrom'] ?: null,
                $validated['displayOnUntil'] ?: null,
            );
        } catch (InvalidArgumentException $e) {
            session()->flash('time_flash', __('time.clock_displays.errors.'.$e->getMessage()));

            return;
        }

        session()->flash('time_flash', __('time.clock_displays.schedule.saved'));
    }

    /** Schakelaar bewaart meteen; het scherm volgt bij de volgende ping. */
    public function updatedDisplaySoundEnabled(bool $enabled): void
    {
        $this->authorize('manageDisplay', $this->clockPoint);

        try {
            app(UpdateClockDisplaySoundAction::class)->handle(
                $this->clockPoint->fresh(),
                (int) $this->clockPoint->tenant_id,
                auth()->id(),
                $enabled,
            );
        } catch (InvalidArgumentException $e) {
            session()->flash('time_flash', __('time.clock_displays.errors.'.$e->getMessage()));

            return;
        }

        session()->flash('time_flash', __('time.clock_displays.sound.saved'));
    }

    /** Crop + compress gebeurde client-side; hier enkel valideren + opslaan. */
    public function updatedAlbumPhoto(UploadClockDisplayImageAction $upload): void
    {
        $this->authorize('manageDisplay', $this->clockPoint);
        $this->validate([
            'albumPhoto' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:1024'],
        ]);

        try {
            $upload->handle(
                $this->albumPhoto,
                $this->albumGlobal ? null : $this->clockPoint->fresh(),
                (int) $this->clockPoint->tenant_id,
                auth()->id(),
            );
        } catch (InvalidArgumentException $e) {
            session()->flash('time_flash', __('time.clock_displays.errors.'.$e->getMessage()));
            $this->albumPhoto = null;

            return;
        }

        $this->albumPhoto = null;
        session()->flash('time_flash', __('time.clock_displays.album.uploaded'));
    }

    public function deleteAlbumImage(int $imageId, DeleteClockDisplayImageAction $delete): void
    {
        $this->authorize('manageDisplay', $this->clockPoint);

        $image = ClockDisplayImage::query()->find($imageId);
        if ($image === null || (int) $image->tenant_id !== (int) $this->clockPoint->tenant_id) {
            session()->flash('time_flash', __('time.clock_displays.errors.image_not_found'));

            return;
        }

        try {
            $delete->handle($image, (int) $this->clockPoint->tenant_id, auth()->id());
        } catch (InvalidArgumentException $e) {
            session()->flash('time_flash', __('time.clock_displays.errors.'.$e->getMessage()));

            return;
        }

        session()->flash('time_flash', __('time.clock_displays.album.deleted'));
    }

    public function saveAlbumWindows(UpdateClockDisplayAlbumWindowsAction $update): void
    {
        $this->authorize('manageDisplay', $this->clockPoint);

        $validated = $this->validate([
            'album1From' => ['nullable', 'date_format:H:i', 'required_with:album1Until'],
            'album1Until' => ['nullable', 'date_format:H:i', 'required_with:album1From'],
            'album2From' => ['nullable', 'date_format:H:i', 'required_with:album2Until'],
            'album2Until' => ['nullable', 'date_format:H:i', 'required_with:album2From'],
            'albumMode' => ['required', 'in:'.implode(',', UpdateClockDisplayAlbumWindowsAction::MODES)],
            'albumDays' => ['array'],
            'albumDays.*' => ['boolean'],
        ], [], [
            'album1From' => __('time.clock_displays.album.block').' 1 '.__('time.clock_displays.album.from'),
            'album1Until' => __('time.clock_displays.album.block').' 1 '.__('time.clock_displays.album.until'),
            'album2From' => __('time.clock_displays.album.block').' 2 '.__('time.clock_displays.album.from'),
            'album2Until' => __('time.clock_displays.album.block').' 2 '.__('time.clock_displays.album.until'),
            'albumMode' => __('time.clock_displays.album.mode_label'),
        ]);

        $albumDayMask = 0;
        for ($i = 0; $i < 7; $i++) {
            if ($this->albumDays[$i] ?? false) {
                $albumDayMask |= 1 << $i;
            }
        }

        try {
            $update->handle(
                $this->clockPoint->fresh(),
                (int) $this->clockPoint->tenant_id,
                auth()->id(),
                $validated['album1From'] ?: null,
                $validated['album1Until'] ?: null,
                $validated['album2From'] ?: null,
                $validated['album2Until'] ?: null,
                $validated['albumMode'],
                $albumDayMask,
            );
        } catch (InvalidArgumentException $e) {
            session()->flash('time_flash', __('time.clock_displays.errors.'.$e->getMessage()));

            return;
        }

        session()->flash('time_flash', __('time.clock_displays.album.saved'));
    }

    public function toggleSense(EnableSenseOnScreenAction $enable, DisableSenseOnScreenAction $disable): void
    {
        $this->authorize('create', \App\Models\SensePoint::class);
        $screen = app(EnsureClockScreenAction::class)->handle($this->clockPoint);

        if ($screen->has_sense) {
            $disable->handle($screen, (int) $this->clockPoint->tenant_id, auth()->id());

            return;
        }

        try {
            $enable->handle($screen, (int) $this->clockPoint->tenant_id, auth()->id());
        } catch (InvalidArgumentException $e) {
            session()->flash('time_flash', __('screen.code.first'));
        }
    }

    public function saveSenseLocale(string $locale, UpdateSenseDisplayLocaleAction $update): void
    {
        $screen = app(EnsureClockScreenAction::class)->handle($this->clockPoint);
        $point = $screen->sensePoint;
        if ($point === null) {
            return;
        }

        $this->authorize('update', $point);
        $update->handle($point, $locale, (int) $this->clockPoint->tenant_id, auth()->id());
    }

    public function render(
        ListClockDisplayPairHistoryAction $listHistory,
        ResolveHardwareDeviceByMacAction $resolveDevice,
    ) {
        $point = $this->clockPoint->fresh();
        $point?->load('boxCamera');
        $pendingClaim = $point?->displayClaims()->activePending()->latest('id')->first();
        $pairHistory = $point !== null && auth()->user()?->can('viewPairHistory', $point)
            ? $listHistory->handle($point, (int) $point->tenant_id)
            : collect();

        $linkedInventory = $point?->display_device_hint
            ? $resolveDevice->handle($point->display_device_hint)
            : null;
        $pendingInventory = $pendingClaim?->device_hint
            ? $resolveDevice->handle($pendingClaim->device_hint)
            : null;

        $historySerials = [];
        foreach ($pairHistory as $entry) {
            $device = $resolveDevice->handle($entry->device_hint);
            if ($device instanceof HardwareDevice) {
                $historySerials[$entry->id] = $device->serial_number;
            }
        }

        $screen = $point !== null
            ? app(EnsureClockScreenAction::class)->handle($point)
            : null;

        $viewer = auth()->user();

        return view('livewire.time.clock-display-pair', [
            'point' => $point,
            'displayLinked' => $point !== null && app(AssertDisplayLinkedAction::class)->isLinked($point),
            'nav' => $point !== null && $viewer instanceof User
                ? EntityDetailNavigation::forClockPoint($point, $viewer)
                : ['firstId' => null, 'prevId' => null, 'nextId' => null, 'lastId' => null],
            'screen' => $screen?->load('sensePoint'),
            'pendingClaim' => $pendingClaim,
            'pairHistory' => $pairHistory,
            'linkedInventory' => $linkedInventory,
            'cameraSerial' => $point?->boxCamera?->device_hint
                ? $resolveDevice->handle($point->boxCamera->device_hint)?->serial_number
                : null,
            'pendingInventory' => $pendingInventory,
            'historySerials' => $historySerials,
            'albumImages' => $point !== null
                ? ClockDisplayImage::queryForPoint($point)->get()
                : collect(),
        ]);
    }

    /** Alleen claims van dí́t punt — claim-id's zijn niet cross-tenant opvraagbaar. */
    private function resolveClaim(int $claimId): ?ClockDisplayClaim
    {
        $claim = ClockDisplayClaim::query()->find($claimId);

        return $claim !== null && (int) $claim->clock_point_id === (int) $this->clockPoint->id
            ? $claim
            : null;
    }
}
