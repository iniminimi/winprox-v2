<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Actions\Workers\ListPhoneReleaseWorkersAction;
use App\Actions\Workers\ReleaseWorkerPhoneAction;
use App\Models\User;
use App\Models\Worker;
use App\Support\Tenancy;
use Illuminate\View\View;
use InvalidArgumentException;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Beginscherm: lijst van uitvoerders waarvan de gebruiker de gsm mag
 * vrijgeven. Eén klik geeft gsm, pincode en passkey vrij.
 */
class ReleasePhones extends Component
{
    use WithPagination;

    public bool $open = false;

    public string $search = '';

    public ?string $flash = null;

    #[On('open-release-phones')]
    public function openModal(): void
    {
        $this->authorize('releasePhoneAny', Worker::class);
        $this->resetForm();
        $this->open = true;
    }

    public function closeModal(): void
    {
        $this->open = false;
        $this->resetForm();
    }

    public function updatedSearch(): void
    {
        $this->flash = null;
        $this->resetPage('releasePage');
    }

    public function release(int $workerId, ReleaseWorkerPhoneAction $release): void
    {
        $this->authorize('releasePhoneAny', Worker::class);
        $worker = Worker::query()->findOrFail($workerId);
        $this->authorize('releasePhone', $worker);
        $this->flash = null;
        $this->resetErrorBag('release');

        try {
            $release->handle($worker, (int) Tenancy::id(), (int) auth()->id());
        } catch (InvalidArgumentException) {
            $this->addError('release', __('dashboard.release_phone.failed'));

            return;
        }

        $this->flash = __('dashboard.release_phone.released', ['name' => $worker->displayName()]);
    }

    public function render(ListPhoneReleaseWorkersAction $list): View
    {
        $user = auth()->user();
        $allowed = $user instanceof User && $user->can('releasePhoneAny', Worker::class);

        return view('livewire.release-phones', [
            'allowed' => $allowed,
            'workers' => $allowed && $this->open
                ? $list->handle($user, (int) Tenancy::id(), $this->search, 20, 'releasePage')
                : null,
        ]);
    }

    private function resetForm(): void
    {
        $this->search = '';
        $this->flash = null;
        $this->resetPage('releasePage');
        $this->resetValidation();
    }
}
