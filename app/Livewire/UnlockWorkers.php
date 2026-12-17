<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Actions\Workers\ListLockedWorkersAction;
use App\Actions\Workers\UnlockWorkerAction;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Support\Tenancy;
use Illuminate\View\View;
use InvalidArgumentException;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Beginscherm: geblokkeerde uitvoerders (na foute aanmeldpogingen) die de
 * gebruiker mag ontgrendelen. Ontgrendelen wist ook de pincode of het icoon,
 * zodat de uitvoerder een nieuwe kiest (UnlockWorkerAction).
 */
class UnlockWorkers extends Component
{
    use WithPagination;

    public bool $open = false;

    public ?string $flash = null;

    #[On('open-unlock-workers')]
    public function openModal(): void
    {
        $this->authorize('unlockAny', Worker::class);
        $this->flash = null;
        $this->resetValidation();
        $this->resetPage('unlockPage');
        $this->open = true;
    }

    public function closeModal(): void
    {
        $this->open = false;
        $this->flash = null;
        $this->resetValidation();
    }

    public function unlock(int $workerId, UnlockWorkerAction $unlock): void
    {
        $this->authorize('unlockAny', Worker::class);
        $worker = Worker::query()->findOrFail($workerId);
        $this->authorize('unlock', $worker);
        $this->flash = null;
        $this->resetErrorBag('unlock');

        try {
            $unlock->handle($worker, (int) Tenancy::id(), (int) auth()->id());
        } catch (InvalidArgumentException) {
            $this->addError('unlock', __('dashboard.unlock_workers.failed'));

            return;
        }

        $this->flash = __('dashboard.unlock_workers.unlocked', ['name' => $worker->displayName()]);
        $this->dispatch('workers-unlocked');
    }

    public function render(ListLockedWorkersAction $list): View
    {
        $user = auth()->user();
        $allowed = $user instanceof User && $user->can('unlockAny', Worker::class);

        return view('livewire.unlock-workers', [
            'allowed' => $allowed,
            'resetsPin' => $allowed && $this->open && (bool) Tenant::query()->find(Tenancy::id())?->requiresWorkerPin(),
            'workers' => $allowed && $this->open
                ? $list->handle($user, (int) Tenancy::id(), 20, 'unlockPage')
                : null,
        ]);
    }
}
