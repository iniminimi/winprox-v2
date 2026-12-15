<?php

namespace App\Actions\TenantPurge;

use App\Models\AbsenceRequest;
use App\Models\Announcement;
use App\Models\Category;
use App\Models\ClockPoint;
use App\Models\Document;
use App\Models\EsgIndicator;
use App\Models\EsgMeasurement;
use App\Models\InternalTeam;
use App\Models\IotEvent;
use App\Models\IotGateway;
use App\Models\IotRule;
use App\Models\IotSensor;
use App\Models\Issue;
use App\Models\IssuePhoto;
use App\Models\IssueUpdate;
use App\Models\Location;
use App\Models\PayrollCode;
use App\Models\PlannedShift;
use App\Models\QrCode;
use App\Models\Reservation;
use App\Models\ShiftType;
use App\Models\Task;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\UnitCheckPhoto;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Models\Worker;
use App\Models\WorkerNotification;
use App\Models\WorkShift;
use Illuminate\Support\Facades\DB;

/**
 * Telt tenant-records vóór wissen (voor resultaatmail / audit).
 */
final class CollectTenantPurgeCountsAction
{
    /** Tenant-tabellen zonder eigen telling hieronder; sleutel = tabelnaam. */
    public const TABLE_COUNTS = [
        'clock_display_claims',
        'clock_display_images',
        'clock_point_qr_tokens',
        'contact_messages',
        'customers',
        'field_sync_receipts',
        'help_chat_unanswered_questions',
        'presence_submissions',
        'qr_link_photos',
        'qr_report_email_holds',
        'qr_scans',
        'roster_restore_points',
        'tenant_holiday_agreements',
        'tenant_qr_sticker_sheet_settings',
        'absence_request_photos',
        'tenant_time_archives',
        'cameras',
        'camera_claims',
        'camera_enrollment_tickets',
        'camera_photos',
        'unit_album_photos',
        'unit_album_recipients',
        'unit_album_sends',
        'unit_bulk_batches',
        'unit_check_lists',
        'unit_checks',
        'unit_gps_reports',
        'unit_measure_fields',
        'unit_measurements',
        'unit_portal_visits',
        'webhook_deliveries',
        'work_breaks',
        'work_shift_task_logs',
        'work_visits',
        'worker_balance_checkpoints',
        'worker_devices',
        'worker_leave_entitlements',
        'worker_passkey_credentials',
        'worker_weekday_minutes',
        'team_documents',
        'team_announcements',
        'direct_messages',
        'hardware_device_events',
        'hardware_devices',
        'screen_claims',
        'screens',
        'sense_points',
        'sense_readings',
        'user_passkey_credentials',
    ];

    /**
     * @return array<string, int>
     */
    public function handle(Tenant $tenant): array
    {
        $id = (int) $tenant->id;

        $counts = [
            'users' => User::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'locations' => Location::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'units' => Unit::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'issues' => Issue::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'issue_updates' => IssueUpdate::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'issue_photos' => IssuePhoto::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'unit_check_photos' => UnitCheckPhoto::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'tasks' => Task::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'workers' => Worker::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'teams' => InternalTeam::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'categories' => Category::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'documents' => Document::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'announcements' => Announcement::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'qr_codes' => QrCode::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'reservations' => Reservation::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'webhooks' => WebhookEndpoint::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'work_shifts' => WorkShift::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'planned_shifts' => PlannedShift::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'absence_requests' => AbsenceRequest::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'shift_types' => ShiftType::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'payroll_codes' => PayrollCode::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'worker_notifications' => WorkerNotification::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'clock_points' => ClockPoint::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'esg_indicators' => EsgIndicator::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'esg_measurements' => EsgMeasurement::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'iot_gateways' => IotGateway::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'iot_sensors' => IotSensor::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'iot_events' => IotEvent::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'iot_rules' => IotRule::query()->withoutGlobalScopes()->where('tenant_id', $id)->count(),
            'audit_logs' => (int) DB::table('audit_logs')->where('tenant_id', $id)->count(),
        ];

        foreach (self::TABLE_COUNTS as $table) {
            $counts[$table] = (int) DB::table($table)->where('tenant_id', $id)->count();
        }

        return $counts;
    }
}
