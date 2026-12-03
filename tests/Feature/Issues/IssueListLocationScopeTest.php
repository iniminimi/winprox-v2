<?php

use App\Actions\Issues\CreateManagerIssueAction;
use App\Models\Issue;
use App\Models\IssueRoundStop;
use App\Models\Location;
use App\Models\Task;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

function issueScopeTenant(): array
{
    $tenant = Tenant::factory()->create();
    Tenancy::actAs($tenant->id);
    seedTenantPastOnboarding($tenant);
    $a = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Vestiging Alfa']);
    $b = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Vestiging Beta']);
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    $employee->locations()->sync([$a->id]);

    return [$tenant, $a, $b, $employee];
}

it('toont een beperkte medewerker alleen meldingen en taken van haar vestigingen', function () {
    [$tenant, $a, $b, $employee] = issueScopeTenant();
    $issueA = Issue::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $a->id, 'description' => 'MELDING-ALFA', 'approved_at' => now()]);
    $issueB = Issue::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $b->id, 'description' => 'MELDING-BETA', 'approved_at' => now()]);
    $taskA = Task::factory()->create(['tenant_id' => $tenant->id, 'issue_id' => $issueA->id]);
    $taskB = Task::factory()->create(['tenant_id' => $tenant->id, 'issue_id' => $issueB->id]);

    expect(Issue::query()->visibleTo($employee)->pluck('id')->all())->toBe([(int) $issueA->id])
        ->and(Task::query()->visibleTo($employee)->pluck('id')->all())->toBe([(int) $taskA->id]);

    Livewire::actingAs($employee)
        ->test(\App\Livewire\Issues\Index::class)
        ->assertSee('MELDING-ALFA')
        ->assertDontSee('MELDING-BETA');

    Livewire::actingAs($employee)
        ->test(\App\Livewire\Issues\Index::class)
        ->set('showCreateModal', true)
        ->assertSee('Vestiging Alfa')
        ->assertDontSee('Vestiging Beta');

    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    expect(Issue::query()->visibleTo($admin)->count())->toBe(2)
        ->and(Task::query()->visibleTo($admin)->count())->toBe(2);
});

it('volgt dezelfde regel als de detailpagina voor rondes zonder eigen vestiging', function () {
    [$tenant, $a, $b, $employee] = issueScopeTenant();
    $unitA1 = Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $a->id]);
    $unitA2 = Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $a->id]);
    $unitB = Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $b->id]);

    $own = Issue::factory()->create(['tenant_id' => $tenant->id, 'location_id' => null]);
    IssueRoundStop::query()->create(['issue_id' => $own->id, 'unit_id' => $unitA1->id, 'sort_order' => 1]);
    IssueRoundStop::query()->create(['issue_id' => $own->id, 'unit_id' => $unitA2->id, 'sort_order' => 2]);

    $mixed = Issue::factory()->create(['tenant_id' => $tenant->id, 'location_id' => null]);
    IssueRoundStop::query()->create(['issue_id' => $mixed->id, 'unit_id' => $unitA1->id, 'sort_order' => 1]);
    IssueRoundStop::query()->create(['issue_id' => $mixed->id, 'unit_id' => $unitB->id, 'sort_order' => 2]);

    Issue::factory()->create(['tenant_id' => $tenant->id, 'location_id' => null]);

    $visible = Issue::query()->visibleTo($employee)->pluck('id')->all();

    expect($visible)->toBe([(int) $own->id]);
    foreach (Issue::query()->get() as $issue) {
        expect(in_array((int) $issue->id, $visible, true))->toBe($issue->isVisibleTo($employee));
    }
});

it('laat een beperkte medewerker geen melding maken op een andere vestiging', function () {
    [$tenant, $a, $b, $employee] = issueScopeTenant();

    expect(fn () => app(CreateManagerIssueAction::class)->handle([
        'location_id' => $b->id,
        'description' => 'Niet mijn vestiging',
    ], $employee, [], false))->toThrow(AuthorizationException::class);

    $issue = app(CreateManagerIssueAction::class)->handle([
        'location_id' => $a->id,
        'description' => 'Wel mijn vestiging',
    ], $employee, [], false);

    expect((int) $issue->location_id)->toBe((int) $a->id);
});

it('filtert ook de API-lijst van meldingen', function () {
    [$tenant, $a, $b, $employee] = issueScopeTenant();
    Issue::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $a->id, 'description' => 'API-ALFA']);
    Issue::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $b->id, 'description' => 'API-BETA']);

    $this->withToken($employee->createToken('lijst', ['issues:read'])->plainTextToken)
        ->getJson('/api/v1/issues')
        ->assertOk()
        ->assertSee('API-ALFA')
        ->assertDontSee('API-BETA');
});
