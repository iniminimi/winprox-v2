<?php

namespace App\View\Components;

use App\Actions\Ota\ListFirmwareAttentionAction;
use App\Models\FirmwareRelease;
use App\Models\FirmwareRollout;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\Component;

/**
 * Melding na het inloggen (Tenants en platform-dashboard), alleen voor de superuser:
 * "Er staat een nieuw flashbestand klaar" en uitrollen die WinProx vanzelf stopte.
 */
class WpFirmwareApprovalReminder extends Component
{
    /** @var Collection<int, FirmwareRelease> */
    public Collection $pending;

    /** @var Collection<int, FirmwareRollout> */
    public Collection $stopped;

    public function __construct(ListFirmwareAttentionAction $attention)
    {
        $this->pending = new Collection;
        $this->stopped = new Collection;

        if (auth()->user() !== null && Gate::allows('viewAny', FirmwareRelease::class)) {
            try {
                $found = $attention->handle();
                $this->pending = $found['pending'];
                $this->stopped = $found['stopped'];
            } catch (\Throwable $e) {
                // Een melding mag het dashboard nooit breken (bv. migratie nog niet gedraaid).
                report($e);
            }
        }
    }

    public function shouldRender(): bool
    {
        return $this->pending->isNotEmpty() || $this->stopped->isNotEmpty();
    }

    public function render(): View
    {
        return view('components.wp-firmware-approval-reminder');
    }
}
