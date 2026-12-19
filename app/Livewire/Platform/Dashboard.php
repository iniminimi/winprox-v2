<?php

namespace App\Livewire\Platform;

use App\Actions\Audit\ListPlatformAuditLogsAction;
use App\Actions\Marketing\SummarizeWelcomeVisitsAction;
use App\Models\HelpChatUnansweredQuestion;
use App\Models\Issue;
use App\Models\Task;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('WinProx')]
class Dashboard extends Component
{
    use AuthorizesRequests;

    public function mount(): void
    {
        $this->authorize('accessPlatform', User::class);
    }

    public function render(
        SummarizeWelcomeVisitsAction $summarizeWelcomeVisits,
        ListPlatformAuditLogsAction $listAuditLogs,
    ) {
        return view('livewire.platform.dashboard', [
            'stats' => [
                'tenants' => Tenant::query()->count(),
                'active_tenants' => Tenant::query()->where('is_active', true)->count(),
                'users' => User::query()->where('is_superuser', false)->count(),
                'issues' => Issue::withoutGlobalScope('tenant')->count(),
                'tasks' => Task::withoutGlobalScope('tenant')->count(),
                'help' => HelpChatUnansweredQuestion::query()->open()->count(),
            ],
            'welcomeVisitStats' => $summarizeWelcomeVisits->handle(),
            'recentTenants' => Tenant::query()->latest()->take(5)->get(),
            'recentUsers' => User::query()->with('tenant')->latest()->take(5)->get(),
            'recentAuditLogs' => $listAuditLogs->recentSummaries(8),
        ]);
    }
}
