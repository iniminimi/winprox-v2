<?php

declare(strict_types=1);

namespace App\Data\Dashboard;

final class DashboardStatsData
{
    public function __construct(
        public int $locations,
        public int $units,
        public int $newIssues,
        public int $openTasks,
        public ?int $presentNow,
        public int $pendingReview,
        public int $timeAttention,
        public int $pendingAbsenceRequests,
        public int $pendingAbsenceLeave,
        public int $pendingAbsenceRecup,
        public int $pendingAbsenceSick = 0,
        public int $pendingAbsenceOther = 0,
        public int $workerFollowUp,
        public int $iotAlarms,
        public int $staffingShortfalls = 0,
        public int $missingPayrollCodes = 0,
        public bool $hasTimeModule,
        public bool $hasIotModule,
        public bool $workMenuIssuesTasksEnabled = true,
        public bool $timeRosterEnabled = true,
    ) {}

    /** @return list<array{key: string, icon: string, label: string, meta: ?string, alert: bool, href_key: string}> */
    public function kpiTiles(): array
    {
        $tiles = [];

        if ($this->workMenuIssuesTasksEnabled) {
            $tiles[] = ['key' => 'new_issues', 'icon' => 'issues', 'label' => 'dashboard.kpi.new_issues', 'meta' => null, 'alert' => $this->newIssues > 0, 'href_key' => 'new_issues'];
            $tiles[] = ['key' => 'open_tasks', 'icon' => 'tasks', 'label' => 'dashboard.kpi.open_tasks', 'meta' => null, 'alert' => false, 'href_key' => 'open_tasks'];
        }

        if ($this->hasTimeModule && $this->presentNow !== null) {
            $tiles[] = ['key' => 'present_now', 'icon' => 'clock', 'label' => 'dashboard.kpi.present_now', 'meta' => null, 'alert' => false, 'href_key' => 'present_now'];
        }

        if ($this->workMenuIssuesTasksEnabled && $this->pendingReview > 0) {
            $tiles[] = ['key' => 'pending_review', 'icon' => 'hourglass', 'label' => 'dashboard.kpi.pending_review', 'meta' => null, 'alert' => true, 'href_key' => 'pending_review'];
        }

        if ($this->workerFollowUp > 0) {
            $tiles[] = ['key' => 'worker_follow_up', 'icon' => 'team', 'label' => 'dashboard.kpi.worker_follow_up', 'meta' => null, 'alert' => true, 'href_key' => 'worker_follow_up'];
        }

        if ($this->hasTimeModule && $this->timeRosterEnabled && $this->staffingShortfalls > 0) {
            $tiles[] = ['key' => 'staffing_shortfalls', 'icon' => 'roster', 'label' => 'dashboard.kpi.staffing_shortfalls', 'meta' => null, 'alert' => true, 'href_key' => 'staffing_shortfalls'];
        }

        if ($this->hasTimeModule && $this->timeRosterEnabled && $this->missingPayrollCodes > 0) {
            $tiles[] = ['key' => 'missing_payroll_codes', 'icon' => 'document', 'label' => 'dashboard.kpi.missing_payroll_codes', 'meta' => null, 'alert' => true, 'href_key' => 'missing_payroll_codes'];
        }

        if ($this->hasTimeModule && $this->timeAttention > 0) {
            $tiles[] = ['key' => 'time_attention', 'icon' => 'alert-triangle', 'label' => 'dashboard.kpi.time_attention', 'meta' => null, 'alert' => true, 'href_key' => 'time_attention'];
        }

        if ($this->hasTimeModule && $this->timeRosterEnabled && $this->pendingAbsenceRequests > 0) {
            $tiles[] = ['key' => 'pending_absence', 'icon' => 'calendar', 'label' => 'dashboard.kpi.pending_absence', 'meta' => null, 'alert' => true, 'href_key' => 'pending_absence'];
        }

        if ($this->hasIotModule && $this->iotAlarms > 0) {
            $tiles[] = ['key' => 'iot_alarms', 'icon' => 'alert-triangle', 'label' => 'dashboard.kpi.iot_alarms', 'meta' => null, 'alert' => true, 'href_key' => 'iot_alarms'];
        }

        return $tiles;
    }

    /**
     * @param  list<mixed>  $hiddenKeys
     * @return array{visible: list<array<string, mixed>>, hidden: list<array<string, mixed>>}
     */
    public function partitionKpiTiles(array $hiddenKeys): array
    {
        $hiddenLookup = [];
        foreach ($hiddenKeys as $key) {
            if (is_string($key)) {
                $hiddenLookup[$key] = true;
            }
        }

        $visible = [];
        $hidden = [];
        foreach ($this->kpiTiles() as $tile) {
            if (isset($hiddenLookup[$tile['key']])) {
                $hidden[] = $tile;
            } else {
                $visible[] = $tile;
            }
        }

        return ['visible' => $visible, 'hidden' => $hidden];
    }

    public function valueFor(string $key): int
    {
        return match ($key) {
            'locations' => $this->locations,
            'units' => $this->units,
            'new_issues' => $this->newIssues,
            'open_tasks' => $this->openTasks,
            'present_now' => (int) $this->presentNow,
            'pending_review' => $this->pendingReview,
            'time_attention' => $this->timeAttention,
            'pending_absence' => $this->pendingAbsenceRequests,
            'worker_follow_up' => $this->workerFollowUp,
            'iot_alarms' => $this->iotAlarms,
            'staffing_shortfalls' => $this->staffingShortfalls,
            'missing_payroll_codes' => $this->missingPayrollCodes,
            default => 0,
        };
    }

    public function pendingAbsenceLabel(): string
    {
        $parts = [];
        if ($this->pendingAbsenceLeave > 0) {
            $parts[] = __('dashboard.kpi.pending_absence_leave', ['count' => $this->pendingAbsenceLeave]);
        }
        if ($this->pendingAbsenceRecup > 0) {
            $parts[] = __('dashboard.kpi.pending_absence_recup', ['count' => $this->pendingAbsenceRecup]);
        }
        if ($this->pendingAbsenceSick > 0) {
            $parts[] = __('dashboard.kpi.pending_absence_sick', ['count' => $this->pendingAbsenceSick]);
        }
        if ($this->pendingAbsenceOther > 0) {
            $parts[] = __('dashboard.kpi.pending_absence_other', ['count' => $this->pendingAbsenceOther]);
        }

        return implode(' - ', $parts);
    }
}
