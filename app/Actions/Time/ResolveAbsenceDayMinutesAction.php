<?php

namespace App\Actions\Time;

use App\Models\Worker;
use Carbon\CarbonImmutable;

/**
 * Minuten van één hele afwezigheidsdag: de minuten van het weekpatroon op
 * die weekdag, of de standaardverdeling van het contract als er geen
 * patroon is. Zonder patroon en zonder contract telt die dag 0.
 *
 * Eén bron voor elke telling die een hele afwezigheidsdag in minuten
 * omzet (recupsaldo, later de looncodes). Geen loonberekening.
 */
class ResolveAbsenceDayMinutesAction
{
    /**
     * @param  array<int|string, int>  $pattern  weekdag (1 = maandag … 7 = zondag) => minuten
     */
    public function handle(array $pattern, ?int $contractMinutes, string $date): int
    {
        $weekday = CarbonImmutable::parse($date)->isoWeekday();
        if ($pattern !== []) {
            return (int) ($pattern[$weekday] ?? 0);
        }
        if ($contractMinutes !== null && $contractMinutes > 0) {
            return Worker::defaultWeekPattern($contractMinutes)[$weekday];
        }

        return 0;
    }
}
