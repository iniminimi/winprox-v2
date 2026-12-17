<?php

namespace App\Support\Portal;

use App\Actions\Portal\ClearWorkerIconLockoutAction;
use App\Actions\Portal\RecordWorkerIconFailedAttemptAction;
use App\Actions\Workers\ReleaseExpiredWorkerLockoutAction;
use App\Enums\WorkerLockoutRelease;
use App\Models\InternalTeam;
use App\Models\Worker;

/**
 * Beperkt foute icoon-aanmeldpogingen per QR-bezoek (sessie) én per bekend
 * toestel (worker-rij). Na 2 foute pogingen is de worker geblokkeerd tot een
 * beheerder of teamleader ontgrendelt, of tot de wachttijd van de organisatie
 * voorbij is (standaard 5 minuten, instelbaar; ook voor pincode).
 */
final class WorkerIconGuard
{
    public const MAX_FAILED_ATTEMPTS = 2;

    public static function attemptsSessionKey(int $teamId): string
    {
        return 'wp_portal_icon_failed_attempts_team_'.$teamId;
    }

    public static function blockedSessionKey(int $teamId): string
    {
        return 'wp_portal_icon_blocked_team_'.$teamId;
    }

    public static function clearSessionForTeam(int $teamId): void
    {
        session()->forget([
            self::attemptsSessionKey($teamId),
            self::blockedSessionKey($teamId),
        ]);
    }

    public static function isBlocked(InternalTeam $team): bool
    {
        $teamId = (int) $team->id;
        // Vóór rememberedWorkerOnTeam lezen: die vergeet een uitvoerder zonder icoon
        // (net ontgrendeld in icoonmodus), maar zijn vrijgave moet de sessie nog lossen.
        $rememberedId = (int) session(WorkerDeviceSession::rememberedWorkerSessionKey($teamId), 0);
        $worker = WorkerDeviceSession::rememberedWorkerOnTeam($team);

        // Wachttijd van de organisatie voorbij: de blokkade vervalt vanzelf.
        if ($worker !== null && app(ReleaseExpiredWorkerLockoutAction::class)->handle($worker)) {
            $worker->refresh();
        }

        $blockedAt = session(self::blockedSessionKey($teamId));
        if ($blockedAt !== null && $blockedAt !== false) {
            // Bekende uitvoerder die intussen vrijkwam (beheer, teamleader of
            // wachttijd): de blokkade van dit QR-bezoek vervalt mee.
            $known = $worker ?? ($rememberedId > 0
                ? Worker::query()->where('internal_team_id', $teamId)->find($rememberedId)
                : null);
            if ($known !== null && $known->field_icon_locked_at === null && (int) $known->field_icon_failed_attempts === 0) {
                self::clearSessionForTeam($teamId);

                return false;
            }

            // Onbekend toestel: alleen de sessie telt, met dezelfde wachttijd.
            if ($worker === null && is_int($blockedAt) && self::sessionBlockExpired($team, $blockedAt)) {
                self::clearSessionForTeam($teamId);

                return false;
            }

            return true;
        }

        return $worker !== null && $worker->field_icon_locked_at !== null;
    }

    private static function sessionBlockExpired(InternalTeam $team, int $blockedAt): bool
    {
        $release = $team->tenant?->workerLockoutRelease() ?? WorkerLockoutRelease::DEFAULT;
        if ($release === WorkerLockoutRelease::Never) {
            return false;
        }

        return $blockedAt + ($release->value * 60) <= now()->getTimestamp();
    }

    public static function remainingAttempts(InternalTeam $team): int
    {
        if (self::isBlocked($team)) {
            return 0;
        }

        $used = (int) session(self::attemptsSessionKey((int) $team->id), 0);

        return max(0, self::MAX_FAILED_ATTEMPTS - $used);
    }

    public static function recordFailedAttempt(InternalTeam $team): void
    {
        $teamId = (int) $team->id;
        $attempts = (int) session(self::attemptsSessionKey($teamId), 0) + 1;
        session([self::attemptsSessionKey($teamId) => $attempts]);

        if ($attempts >= self::MAX_FAILED_ATTEMPTS) {
            session([self::blockedSessionKey($teamId) => now()->getTimestamp()]);
        }

        $worker = WorkerDeviceSession::rememberedWorkerOnTeam($team);
        if ($worker === null) {
            return;
        }

        app(RecordWorkerIconFailedAttemptAction::class)->handle($worker, self::MAX_FAILED_ATTEMPTS);
    }

    public static function clearAfterSuccessfulSignIn(InternalTeam $team, Worker $worker): void
    {
        self::clearSessionForTeam((int) $team->id);

        app(ClearWorkerIconLockoutAction::class)->handle($worker);
    }

    public static function unlockWorker(Worker $worker): void
    {
        app(ClearWorkerIconLockoutAction::class)->handle($worker);

        if ($worker->internal_team_id !== null) {
            self::clearSessionForTeam((int) $worker->internal_team_id);
        }
    }
}
