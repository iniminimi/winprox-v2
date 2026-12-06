<?php

namespace App\Livewire\Auth;

use App\Actions\Auth\ListUserPasskeysAction;
use App\Actions\Auth\RevokeUserPasskeyAction;
use App\Models\User;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Instellingen → Mijn passkeys: eigen sleutels per toestel, verwijderen en dit toestel
 * toevoegen. Toevoegen loopt via de browser (WebAuthn) en de passkey-routes.
 */
class MyPasskeys extends Component
{
    public function revoke(int $credentialId, ListUserPasskeysAction $list, RevokeUserPasskeyAction $revoke): void
    {
        $user = $this->user();
        $credential = $list->handle((int) $user->id, (int) $user->tenant_id)->firstWhere('id', $credentialId);
        if ($credential === null) {
            return;
        }

        $revoke->handle($credential, (int) $user->tenant_id, (int) $user->id);
    }

    #[On('wp-passkey-registered')]
    public function refreshList(): void
    {
        // Volgende render toont de nieuwe sleutel.
    }

    public function render(ListUserPasskeysAction $list): View
    {
        $user = $this->user();
        $user->loadMissing('tenant');

        return view('livewire.auth.my-passkeys', [
            'credentials' => $list->handle((int) $user->id, (int) $user->tenant_id),
            'organisationAllows' => (bool) $user->tenant?->allowsBackofficePasskeys(),
        ]);
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        $this->authorize('managePasskeys', $user);

        return $user;
    }
}
