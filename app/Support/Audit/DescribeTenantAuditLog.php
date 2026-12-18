<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Models\AuditLog;
use App\Models\Camera;
use App\Models\CameraPhoto;
use App\Models\ClockPoint;
use App\Models\Customer;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\PlannedShift;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerDevice;
use App\Models\WorkShift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Turns audit_logs rows into human sentences for the tenant activity page.
 * Resolves subjects in batches (no N+1); missing models fall back safely.
 */
final class DescribeTenantAuditLog
{
    /**
     * payload-velden die naar een onderwerp wijzen, in volgorde van voorkeur.
     *
     * @var array<string, class-string>
     */
    private const PAYLOAD_SUBJECT_KEYS = [
        'work_shift_id' => WorkShift::class,
        'worker_id' => Worker::class,
        'planned_shift_id' => PlannedShift::class,
        'customer_id' => Customer::class,
        'location_id' => Location::class,
        'unit_id' => Unit::class,
        'clock_point_id' => ClockPoint::class,
        'internal_team_id' => InternalTeam::class,
        'camera_id' => Camera::class,
        'user_id' => User::class,
        'tenant_id' => Tenant::class,
    ];

    /**
     * Acties die een uitvoerder zelf doet (zonder gebruiker): de uitvoerder is
     * dan de actor, niet "Automatisch (systeem)".
     *
     * @var list<string>
     */
    private const WORKER_SELF_ACTIONS = [
        'worker.push_subscribed',
        'worker.passkey_registered',
        'worker.clock_display_pin_set',
        'worker.clock_reminders_updated',
        'worker.clock_device_bound',
        'unit_album.photo_uploaded',
    ];

    /**
     * Roosteracties met een week/aantal-payload (week_start, worker_ids, count).
     *
     * @var list<string>
     */
    private const SCHEDULE_ACTIONS = [
        'time.schedule.saved',
        'time.schedule.published',
        'time.schedule.copied',
    ];

    /**
     * @param  iterable<int, AuditLog>  $logs
     * @return Collection<int, array{title: string, meta: string, context: string|null, action: string}>
     */
    public function describeAll(iterable $logs): Collection
    {
        $logs = collect($logs)->values();
        $subjects = $this->resolveSubjects($logs);

        return $logs->mapWithKeys(
            fn (AuditLog $log): array => [$log->id => $this->describe($log, $subjects)],
        );
    }

    /**
     * @param  array<string, string>  $subjects
     * @return array{title: string, meta: string, context: string|null, action: string}
     */
    private function describe(AuditLog $log, array $subjects): array
    {
        $subjectKey = $this->subjectKeyFor($log);
        $subject = $this->subjectLabel($log, $subjectKey, $subjects);
        $actor = $this->actorFor($log, $subjects);
        $title = $this->sentenceFor($log, $actor, $subject);
        $when = $log->created_at?->timezone(config('app.timezone'))->locale(app()->getLocale())->isoFormat('ddd D MMM · HH:mm') ?? '';

        // Elke regel toont wie het deed: staat de actor niet in de zin, dan vooraan in de meta.
        $meta = str_contains($title, $actor) ? $when : $actor.' · '.$when;

        return [
            'title' => $title,
            'meta' => $meta,
            'context' => $this->contextFor($log, $subjectKey, $subjects),
            'action' => $log->action,
        ];
    }

    /**
     * Gebruiker, anders de uitvoerder die het zelf deed, anders "Automatisch (systeem)".
     *
     * @param  array<string, string>  $subjects
     */
    private function actorFor(AuditLog $log, array $subjects): string
    {
        $user = $log->user?->name ?? $log->user?->email;
        if (is_string($user) && $user !== '') {
            return $user;
        }

        if (in_array($log->action, self::WORKER_SELF_ACTIONS, true)) {
            $workerKey = $this->workerKeyFor($log);
            $name = $workerKey !== null ? ($subjects[$workerKey] ?? null) : null;
            if ($name === null && $log->model_type === WorkerDevice::class) {
                $name = $subjects[$log->model_type.':'.(int) $log->model_id] ?? null;
            }
            if (is_string($name) && $name !== '') {
                return $name;
            }
        }

        // Een gescande QR komt altijd van een gsm, nooit van het systeem.
        if ($log->action === 'clock_point.qr_blocked') {
            $workerKey = $this->workerKeyFor($log);
            $name = $workerKey !== null ? ($subjects[$workerKey] ?? null) : null;

            return is_string($name) && $name !== '' ? $name : __('audit.actor_unknown_phone');
        }

        return __('audit.actor_system');
    }

    /**
     * Onderwerp: het model, anders de uitvoerder/locatie/… uit de payload.
     * "Verwijderde …" alleen als het type gekend is en het record echt weg is.
     *
     * @param  array<string, string>  $subjects
     */
    private function subjectLabel(AuditLog $log, ?string $subjectKey, array $subjects): ?string
    {
        if ($subjectKey === null) {
            return null;
        }

        if (isset($subjects[$subjectKey])) {
            return $subjects[$subjectKey];
        }

        $payloadKey = $this->payloadSubjectKeyFor($log);
        if ($payloadKey !== null && isset($subjects[$payloadKey])) {
            return $subjects[$payloadKey];
        }

        [$class, $id] = explode(':', $subjectKey);

        return $this->isResolvable($class)
            ? __('audit.subject_missing', ['type' => $this->typeLabel($class), 'id' => $id])
            : __('audit.subject_ref', ['type' => $this->typeLabel($class), 'id' => $id]);
    }

    /**
     * Zinsvorm voor bekende acties; anders de vertaalde titel.
     */
    private function sentenceFor(AuditLog $log, string $actor, ?string $subject): string
    {
        $key = str_replace('.', '_', $log->action);

        /** @var mixed $sentences */
        $sentences = __('audit.sentences');
        if (is_array($sentences)) {
            $template = $sentences[$key] ?? null;
            if ($log->user_id === null && isset($sentences[$key.'_system'])) {
                $template = $sentences[$key.'_system'];
            }
            if (is_string($template) && $template !== '') {
                $payload = is_array($log->payload) ? $log->payload : [];

                return strtr($template, [
                    ':actor' => $actor,
                    ':subject' => $subject ?? __('audit.subjects.default'),
                    ':count' => (string) ($payload['target_count'] ?? $payload['count'] ?? ''),
                ]);
            }
        }

        /** @var mixed $actions */
        $actions = __('audit.actions');
        $title = is_array($actions) && isset($actions[$log->action]) && is_string($actions[$log->action])
            ? $actions[$log->action]
            : __('audit.unknown_action', ['action' => str_replace(['_', '.'], ' ', $log->action)]);

        return $subject !== null
            ? __('audit.sentence_fallback', ['title' => $title, 'subject' => $subject])
            : $title;
    }

    /**
     * @param  array<string, string>  $subjects
     */
    private function contextFor(AuditLog $log, ?string $subjectKey, array $subjects): ?string
    {
        $payload = is_array($log->payload) ? $log->payload : [];

        if (in_array($log->action, self::SCHEDULE_ACTIONS, true)) {
            return $this->scheduleContext($log->action, $payload, $subjects);
        }

        // Camerafoto's: de plek (en het tijdstip van de foto), nooit een kaal itemnummer.
        if (in_array($log->action, ['camera.photo_viewed', 'camera.photos_searched'], true)) {
            return $subjects[(string) $subjectKey] ?? $this->cameraPlace($payload, $subjects);
        }

        $parts = [];

        if ($log->action === 'clock_point.qr_blocked') {
            $parts[] = ($payload['history_token_id'] ?? null) !== null
                ? __('audit.details.qr_blocked_sticker')
                : __('audit.details.qr_blocked_display');
        }

        // Een nummer alleen als de naam nog niet in de zin staat (een toestel toont de uitvoerder).
        if ($subjectKey !== null) {
            [$class, $id] = explode(':', $subjectKey);
            if (! isset($subjects[$subjectKey]) || $class === WorkerDevice::class) {
                $parts[] = Str::ucfirst($this->typeLabel($class)).' #'.$id;
            }
        }

        foreach (['reason', 'description', 'name', 'target_name', 'email'] as $field) {
            $value = $payload[$field] ?? null;
            if (! is_string($value) || trim($value) === '') {
                continue;
            }
            $parts[] = ($field === 'reason'
                ? __('audit.details.reason', ['reason' => Str::limit(trim($value), 80)])
                : Str::limit(trim($value), 80));
        }

        if (isset($payload['target_count']) && is_numeric($payload['target_count'])) {
            $parts[] = __('audit.context_count', ['count' => (int) $payload['target_count']]);
        }

        $parts = array_values(array_unique(array_filter($parts)));

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * Sleutel van het onderwerp dat bij deze log hoort (model of payload-id).
     */
    private function subjectKeyFor(AuditLog $log): ?string
    {
        if (is_string($log->model_type) && $log->model_id !== null && (int) $log->model_id > 0) {
            return $log->model_type.':'.(int) $log->model_id;
        }

        return $this->payloadSubjectKeyFor($log);
    }

    /**
     * Eerste onderwerp-id in de payload (worker_id, location_id, …).
     */
    private function payloadSubjectKeyFor(AuditLog $log): ?string
    {
        $payload = is_array($log->payload) ? $log->payload : [];
        foreach (self::PAYLOAD_SUBJECT_KEYS as $field => $class) {
            $id = $payload[$field] ?? null;
            if (is_numeric($id) && (int) $id > 0) {
                return $class.':'.(int) $id;
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, AuditLog>  $logs
     * @return array<string, string> "Class:id" => label
     */
    private function resolveSubjects(Collection $logs): array
    {
        $wanted = [];
        foreach ($logs as $log) {
            $keys = [
                $this->subjectKeyFor($log),
                $this->payloadSubjectKeyFor($log),
                $this->workerKeyFor($log),
            ];

            // Rooster met één uitvoerder: naam tonen in de context.
            $workerIds = is_array($log->payload) ? ($log->payload['worker_ids'] ?? null) : null;
            if (in_array($log->action, self::SCHEDULE_ACTIONS, true) && is_array($workerIds) && count($workerIds) === 1) {
                $keys[] = Worker::class.':'.(int) reset($workerIds);
            }

            foreach (array_filter($keys) as $key) {
                [$class, $id] = explode(':', $key);
                if ((int) $id > 0) {
                    $wanted[$class][(int) $id] = true;
                }
            }
        }

        $resolved = [];
        foreach ($wanted as $class => $ids) {
            $resolved += $this->resolveModelLabels($class, array_keys($ids));
        }

        return $resolved;
    }

    /**
     * @param  class-string  $class
     * @param  list<int>  $ids
     * @return array<string, string>
     */
    private function resolveModelLabels(string $class, array $ids): array
    {
        return match ($class) {
            Worker::class => Worker::query()->whereIn('id', $ids)->get()
                ->mapWithKeys(fn (Worker $m) => [$class.':'.$m->id => $m->displayName()])->all(),
            Camera::class => Camera::query()->with(['clockPoint', 'unit'])->whereIn('id', $ids)->get()
                ->mapWithKeys(fn (Camera $m) => [$class.':'.$m->id => $this->cameraLabel($m)])->all(),
            CameraPhoto::class => CameraPhoto::query()->with(['camera.clockPoint', 'camera.unit'])->whereIn('id', $ids)->get()
                ->mapWithKeys(fn (CameraPhoto $m) => [$class.':'.$m->id => $this->cameraPhotoLabel($m)])->all(),
            WorkerDevice::class => WorkerDevice::query()->with('worker')->whereIn('id', $ids)->get()
                ->filter(fn (WorkerDevice $m) => $m->worker !== null)
                ->mapWithKeys(fn (WorkerDevice $m) => [$class.':'.$m->id => $m->worker->displayName()])->all(),
            WorkShift::class => WorkShift::query()->with('worker')->whereIn('id', $ids)->get()
                ->mapWithKeys(fn (WorkShift $m) => [$class.':'.$m->id => $m->worker?->displayName()
                    ?? __('audit.subject_missing_plain')])->all(),
            PlannedShift::class => PlannedShift::query()->with('worker')->whereIn('id', $ids)->get()
                ->mapWithKeys(fn (PlannedShift $m) => [$class.':'.$m->id => $m->worker?->displayName()
                    ?? __('audit.subject_missing_plain')])->all(),
            Customer::class => Customer::query()->whereIn('id', $ids)->pluck('name', 'id')
                ->mapWithKeys(fn ($name, $id) => [$class.':'.$id => (string) $name])->all(),
            Location::class => Location::query()->whereIn('id', $ids)->pluck('name', 'id')
                ->mapWithKeys(fn ($name, $id) => [$class.':'.$id => (string) $name])->all(),
            Unit::class => Unit::query()->whereIn('id', $ids)->get()
                ->mapWithKeys(fn (Unit $m) => [$class.':'.$m->id => $m->localizedName()])->all(),
            InternalTeam::class => InternalTeam::query()->whereIn('id', $ids)->get()
                ->mapWithKeys(fn (InternalTeam $m) => [$class.':'.$m->id => $m->localizedName()])->all(),
            ClockPoint::class => ClockPoint::query()->whereIn('id', $ids)->get()
                ->mapWithKeys(fn (ClockPoint $m) => [$class.':'.$m->id => $m->attendancePlaceLabel()])->all(),
            User::class => User::query()->whereIn('id', $ids)->pluck('name', 'id')
                ->mapWithKeys(fn ($name, $id) => [$class.':'.$id => (string) $name])->all(),
            Tenant::class => Tenant::query()->whereIn('id', $ids)->pluck('name', 'id')
                ->mapWithKeys(fn ($name, $id) => [$class.':'.$id => (string) $name])->all(),
            default => [],
        };
    }

    /**
     * Types die resolveModelLabels kent: alleen daar betekent "niet gevonden" echt verwijderd.
     */
    private function isResolvable(string $class): bool
    {
        return in_array($class, [
            Worker::class, WorkerDevice::class, Camera::class, CameraPhoto::class, WorkShift::class, PlannedShift::class, Customer::class,
            Location::class, Unit::class, InternalTeam::class, ClockPoint::class, User::class, Tenant::class,
        ], true);
    }

    private function cameraLabel(Camera $camera): string
    {
        $place = $camera->clockPoint?->name ?: $camera->unit?->localizedName();

        return is_string($place) && $place !== '' ? $place : __('audit.subjects.camera');
    }

    private function cameraPhotoLabel(CameraPhoto $photo): string
    {
        $parts = [$photo->camera !== null ? $this->cameraLabel($photo->camera) : __('audit.subjects.camera')];
        $taken = $photo->takenAt() ?? $photo->created_at;
        if ($taken !== null) {
            $parts[] = __('audit.details.photo_taken', [
                'when' => $taken->copy()->timezone(config('app.timezone'))->locale(app()->getLocale())->isoFormat('ddd D MMM · HH:mm'),
            ]);
        }

        return implode(' · ', $parts);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $subjects
     */
    private function cameraPlace(array $payload, array $subjects): ?string
    {
        $id = $payload['camera_id'] ?? null;

        return is_numeric($id) ? ($subjects[Camera::class.':'.(int) $id] ?? null) : null;
    }

    private function typeLabel(string $class): string
    {
        $typeKey = 'audit.subjects.'.Str::snake(class_basename($class));

        /** @var mixed $label */
        $label = __($typeKey);

        return is_string($label) && $label !== $typeKey ? $label : __('audit.subjects.default');
    }

    /**
     * Uitvoerder uit de payload (worker_id) of het model zelf.
     */
    private function workerKeyFor(AuditLog $log): ?string
    {
        if ($log->model_type === Worker::class && (int) $log->model_id > 0) {
            return Worker::class.':'.(int) $log->model_id;
        }

        $payload = is_array($log->payload) ? $log->payload : [];
        $id = $payload['worker_id'] ?? null;

        return is_numeric($id) && (int) $id > 0 ? Worker::class.':'.(int) $id : null;
    }

    /**
     * "Week van 14 dec. · 12 diensten · 3 uitvoerders", of bij één uitvoerder op
     * één dag: "Jan Peeters · ma. 14 dec.".
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $subjects
     */
    private function scheduleContext(string $action, array $payload, array $subjects): ?string
    {
        $workerIds = array_values(array_filter(
            is_array($payload['worker_ids'] ?? null) ? $payload['worker_ids'] : [],
            fn ($id) => is_numeric($id) && (int) $id > 0,
        ));
        $dates = is_array($payload['dates'] ?? null) ? array_values($payload['dates']) : [];
        $count = is_numeric($payload['count'] ?? null) ? (int) $payload['count'] : null;
        $singleWorker = count($workerIds) === 1
            ? ($subjects[Worker::class.':'.(int) $workerIds[0]] ?? null)
            : null;

        $parts = [];

        if ($action === 'time.schedule.copied') {
            $from = $this->dateLabel($payload['source_week_start'] ?? null, 'D MMM');
            $to = $this->dateLabel($payload['target_week_start'] ?? null, 'D MMM');
            if ($from !== null && $to !== null) {
                $parts[] = __('audit.details.week_copy', ['from' => $from, 'to' => $to]);
            }
        } elseif (count($dates) === 1 && ($day = $this->dateLabel($dates[0], 'ddd D MMM')) !== null) {
            if ($singleWorker !== null) {
                return $singleWorker.' · '.$day;
            }
            $parts[] = $day;
        } elseif (($week = $this->dateLabel($payload['week_start'] ?? null, 'D MMM')) !== null) {
            $parts[] = __('audit.details.week', ['date' => $week]);
        }

        if ($count !== null) {
            $parts[] = trans_choice('audit.details.shifts', $count, ['count' => $count]);
        }

        if ($singleWorker !== null) {
            $parts[] = $singleWorker;
        } elseif ($workerIds !== []) {
            $parts[] = trans_choice('audit.details.workers', count($workerIds), ['count' => count($workerIds)]);
        }

        return $parts === [] ? null : implode(' · ', $parts);
    }

    private function dateLabel(mixed $value, string $format): ?string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::parse(substr($value, 0, 10))->locale(app()->getLocale())->isoFormat($format);
        } catch (\Throwable) {
            return null;
        }
    }
}
