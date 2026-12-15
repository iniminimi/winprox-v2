<?php

namespace App\Actions\Retention;

use App\Enums\MeasurementArchiveMailKind;
use App\Enums\TenantTimeArchiveKind;
use App\Mail\MeasurementArchiveMail;
use App\Models\Tenant;
use App\Models\TenantTimeArchive;
use App\Models\User;
use App\Support\Audit\AuditRecorder;
use App\Support\Measurements\MeasurementArchiveWindow;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * E-mail over de metingen-zip aan de beheerders van de organisatie en aan elke superuser:
 * één keer als de zip klaarstaat, één keer als de laatste week begint (§14: synchroon,
 * transactioneel). Een mail is pas verstuurd als niemand faalde; anders opnieuw de volgende dag.
 * Een mislukte mail breekt nooit het maken of wissen van de zip: report() en verder.
 */
final class SendMeasurementArchiveMailsAction
{
    public function __construct(private AuditRecorder $audit) {}

    /**
     * @return array{ready: int, warning: int, failed: int}
     */
    public function handle(Tenant $tenant, bool $dryRun = false, ?CarbonInterface $now = null): array
    {
        $now = MeasurementArchiveWindow::brussels($now);
        $stats = ['ready' => 0, 'warning' => 0, 'failed' => 0];

        $archive = TenantTimeArchive::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('kind', TenantTimeArchiveKind::Measurements)
            ->where('available_until', '>', $now)
            ->orderBy('period_key')
            ->first();

        if (! $archive instanceof TenantTimeArchive || $archive->available_until === null) {
            return $stats;
        }

        $warning = $now->greaterThanOrEqualTo(MeasurementArchiveWindow::warnFrom($archive->available_until));
        $kind = match (true) {
            $warning && $archive->warning_mailed_at === null => MeasurementArchiveMailKind::Warning,
            ! $warning && $archive->ready_mailed_at === null => MeasurementArchiveMailKind::Ready,
            default => null,
        };
        if ($kind === null) {
            return $stats;
        }

        $recipients = $this->recipients($tenant);
        if ($dryRun) {
            $stats[$kind->value] = $recipients->count();

            return $stats;
        }

        $key = (string) $archive->period_key;
        $from = MeasurementArchiveWindow::startFromKey($key)->format('d-m-Y');
        $to = MeasurementArchiveWindow::lastDay($key)->format('d-m-Y');
        $lastDay = $archive->available_until->copy()->timezone(MeasurementArchiveWindow::TZ)->subDay()->format('d-m-Y');

        $sent = 0;
        foreach ($recipients as $user) {
            try {
                Mail::to($user->email)->send(new MeasurementArchiveMail($user, $kind, (string) $tenant->name, $from, $to, $lastDay));
                $sent++;
            } catch (Throwable $exception) {
                $stats['failed']++;
                report($exception);
            }
        }
        $stats[$kind->value] = $sent;

        if ($stats['failed'] > 0) {
            return $stats;
        }

        // De week-mail zegt ook dat de zip klaarstaat: een gemiste klaar-mail komt niet meer na.
        $archive->ready_mailed_at ??= $now;
        if ($kind === MeasurementArchiveMailKind::Warning) {
            $archive->warning_mailed_at = $now;
        }
        $archive->save();

        $this->audit->record(
            userId: null,
            tenantId: (int) $tenant->id,
            action: 'measurement_archive.mailed',
            modelType: TenantTimeArchive::class,
            modelId: (int) $archive->id,
            payload: [
                'kind' => $kind->value,
                'period_key' => $key,
                'recipients' => $sent,
            ],
        );

        return $stats;
    }

    /**
     * Beheerders die Abonnement mogen beheren (policy) en de superusers, elk één keer.
     *
     * @return Collection<int, User>
     */
    private function recipients(Tenant $tenant): Collection
    {
        $admins = User::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->where('is_superuser', false)
            ->whereNotNull('email')
            ->orderBy('id')
            ->get()
            ->filter(fn (User $user): bool => $user->can('manageSubscription', $tenant));

        $superusers = User::query()->withoutGlobalScopes()
            ->where('is_superuser', true)
            ->where('is_active', true)
            ->whereNotNull('email')
            ->orderBy('id')
            ->get();

        return $admins->concat($superusers)->unique('id')->values();
    }
}
