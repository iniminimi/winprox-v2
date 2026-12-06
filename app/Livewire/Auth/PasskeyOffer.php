<?php

namespace App\Livewire\Auth;

use App\Actions\Auth\ShouldOfferDevicePasskeyAction;
use App\Models\User;
use App\Support\Auth\BackofficeLoginMarker;
use App\Support\Auth\PasskeyDeviceCookies;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Beginscherm, na aanmelden met wachtwoord of Microsoft: voortaan met Windows Hello /
 * Touch ID op dit toestel? Ja / Later (volgende aanmelding opnieuw) / Niet op dit toestel.
 */
class PasskeyOffer extends Component
{
    private const LATER_KEY = 'passkey_offer_later';

    public bool $hidden = false;

    public bool $done = false;

    public function later(): void
    {
        session()->put(self::LATER_KEY, BackofficeLoginMarker::read(session()->driver())->at);
        $this->hidden = true;
    }

    public function decline(): void
    {
        $user = $this->user();
        if ($user === null) {
            return;
        }

        PasskeyDeviceCookies::queueAdd(request(), PasskeyDeviceCookies::DECLINED, (int) $user->id);
        $this->hidden = true;
    }

    #[On('wp-passkey-registered')]
    public function registered(): void
    {
        $this->done = true;
    }

    public function render(ShouldOfferDevicePasskeyAction $should): View
    {
        $user = $this->user();
        $show = false;
        if (! $this->hidden && $user !== null) {
            $later = session(self::LATER_KEY);
            $show = $this->done || $should->handle(
                $user,
                BackofficeLoginMarker::read(session()->driver()),
                PasskeyDeviceCookies::has(request(), PasskeyDeviceCookies::KNOWN, (int) $user->id),
                PasskeyDeviceCookies::has(request(), PasskeyDeviceCookies::DECLINED, (int) $user->id),
                is_numeric($later) ? (int) $later : null,
                now()->timestamp,
            );
        }

        return view('livewire.auth.passkey-offer', ['show' => $show]);
    }

    private function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('managePasskeys', $user) ? $user : null;
    }
}
