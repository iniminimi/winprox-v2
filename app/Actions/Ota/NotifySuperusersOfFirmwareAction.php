<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Mail\FirmwareNoticeMail;
use App\Models\FirmwareRelease;
use App\Models\FirmwareRollout;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * E-mail aan alle superusers bij prikklok-updates (§14: transactioneel, synchroon).
 * - releaseWaiting: een nieuwe versie wacht op goedkeuring;
 * - rolloutAutoStopped: WinProx stopte een uitrol vanzelf (slecht beeld).
 * Een mislukte mail breekt het opladen of de ping nooit: report() en verder.
 * De melding in de app (bovenaan Tenants en het platform-dashboard) leest de database.
 */
final class NotifySuperusersOfFirmwareAction
{
    public function releaseWaiting(FirmwareRelease $release): int
    {
        return $this->send(fn (User $user): FirmwareNoticeMail => FirmwareNoticeMail::releaseWaiting($user, $release));
    }

    public function rolloutAutoStopped(FirmwareRollout $rollout): int
    {
        $rollout->loadMissing('release');

        return $this->send(fn (User $user): FirmwareNoticeMail => FirmwareNoticeMail::rolloutStopped($user, $rollout));
    }

    /**
     * @param  callable(User): FirmwareNoticeMail  $make
     */
    private function send(callable $make): int
    {
        $sent = 0;
        $superusers = User::query()
            ->where('is_superuser', true)
            ->whereNotNull('email')
            ->get(['id', 'name', 'email', 'locale']);

        foreach ($superusers as $user) {
            try {
                Mail::to($user->email)->send($make($user));
                $sent++;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $sent;
    }
}
