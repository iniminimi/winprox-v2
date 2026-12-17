<?php

namespace App\Livewire\Pages;

use App\Actions\Api\CreateApiTokenAction;
use App\Actions\Api\RevokeApiTokenAction;
use App\Actions\Webhooks\DeleteWebhookEndpointAction;
use App\Actions\Webhooks\SetWebhookEndpointActiveAction;
use App\Actions\Webhooks\StoreWebhookEndpointAction;
use App\Actions\Webhooks\TestWebhookEndpointAction;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Support\Tenancy;
use InvalidArgumentException;
use Laravel\Sanctum\PersonalAccessToken;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('WinProx')]
class ApiSettings extends Component
{
    use AuthorizesRequests;

    public string $endpointUrl = '';

    /** @var list<string> */
    public array $endpointEvents = [];

    public string $endpointDescription = '';

    public string $newTokenName = 'api';

    public int $testEndpointId = 0;

    /** @var list<string> */
    public array $tokenAbilities = [];

    public function mount(): void
    {
        $this->authorize('viewAny', WebhookEndpoint::class);
    }

    public function saveEndpoint(StoreWebhookEndpointAction $store): void
    {
        $this->authorize('create', WebhookEndpoint::class);

        $validated = $this->validate([
            'endpointUrl' => ['required', 'url', 'max:500'],
            'endpointEvents' => ['required', 'array', 'min:1'],
            'endpointEvents.*' => ['string'],
            'endpointDescription' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $store->handle([
                'url' => $validated['endpointUrl'],
                'events' => $validated['endpointEvents'],
                'description' => $validated['endpointDescription'] ?: null,
            ], (int) Tenancy::id(), (int) auth()->id());
        } catch (\InvalidArgumentException) {
            $this->addError('endpointUrl', __('settings.api.endpoint_url_invalid'));

            return;
        }

        $this->reset(['endpointUrl', 'endpointEvents', 'endpointDescription']);
    }

    public function toggleEndpoint(int $id, SetWebhookEndpointActiveAction $setActive): void
    {
        $endpoint = WebhookEndpoint::query()->findOrFail($id);
        $this->authorize('update', $endpoint);

        $setActive->handle($endpoint, ! $endpoint->is_active, (int) auth()->id());
    }

    public function deleteEndpoint(int $id, DeleteWebhookEndpointAction $delete): void
    {
        $endpoint = WebhookEndpoint::query()->findOrFail($id);
        $this->authorize('delete', $endpoint);

        $delete->handle($endpoint, (int) auth()->id());
    }

    public function createToken(CreateApiTokenAction $createToken): void
    {
        $this->authorize('manageApiTokens', WebhookEndpoint::class);

        $this->validate(['newTokenName' => ['required', 'string', 'max:80']]);

        $tenantId = Tenancy::id();
        abort_unless($tenantId !== null, 403);

        try {
            $plain = $createToken->handle($tenantId, $this->newTokenName, $this->tokenAbilities, (int) auth()->id());
        } catch (InvalidArgumentException $e) {
            if ($e->getMessage() !== 'api_token_no_admin') {
                throw $e;
            }

            $this->addError('newTokenName', __('settings.api.token_no_admin'));

            return;
        }

        session()->flash('api_token_plain', $plain);
        $this->newTokenName = 'api';
        $this->tokenAbilities = [];
    }

    public function revokeToken(int $tokenId, RevokeApiTokenAction $revokeToken): void
    {
        $this->authorize('manageApiTokens', WebhookEndpoint::class);

        $tenantId = Tenancy::id();
        abort_unless($tenantId !== null, 403);

        $revokeToken->handle($tenantId, $tokenId, (int) auth()->id());
    }

    public function testWebhook(int $id, TestWebhookEndpointAction $testWebhook): void
    {
        $endpoint = WebhookEndpoint::query()->findOrFail($id);
        $this->authorize('update', $endpoint);

        $testWebhook->handle($endpoint, (int) Tenancy::id());

        session()->flash('webhook_tested', $endpoint->url);
    }

    public function render()
    {
        $tenantId = Tenancy::id();
        $tenant = $tenantId ? \App\Models\Tenant::query()->find($tenantId) : null;
        $hasApiAccess = $tenant ? $tenant->hasApiAccess() : false;

        return view('livewire.pages.api-settings', [
            'hasApiAccess' => $hasApiAccess,
            'endpoints' => WebhookEndpoint::query()->orderByDesc('id')->get(),
            'deliveries' => WebhookDelivery::query()
                ->with('endpoint')
                ->orderByDesc('id')
                ->limit(20)
                ->get(),
            'tokens' => $tenantId
                ? PersonalAccessToken::query()
                    ->where('tokenable_type', (new User)->getMorphClass())
                    ->whereIn('tokenable_id', User::query()->where('tenant_id', $tenantId)->select('id'))
                    ->with('tokenable')
                    ->orderByDesc('id')
                    ->get()
                : collect(),
            'availableEvents' => WebhookEndpoint::AVAILABLE_EVENTS,
            'availableAbilities' => [
                'issues:read' => __('settings.api.ability_issues_read'),
                'issues:create' => __('settings.api.ability_issues_create'),
                'issues:update' => __('settings.api.ability_issues_update'),
                'tasks:read' => __('settings.api.ability_tasks_read'),
                'tasks:create' => __('settings.api.ability_tasks_create'),
                'tasks:update' => __('settings.api.ability_tasks_update'),
                'esg:create' => __('settings.api.ability_esg_create'),
                'locations:read' => __('settings.api.ability_locations_read'),
                'locations:create' => __('settings.api.ability_locations_create'),
                'units:read' => __('settings.api.ability_units_read'),
                'teams:read' => __('settings.api.ability_teams_read'),
                'workers:read' => __('settings.api.ability_workers_read'),
                'time:read' => __('settings.api.ability_time_read'),
                'time:write' => __('settings.api.ability_time_write'),
                'reservations:read' => __('settings.api.ability_reservations_read'),
                'reservations:write' => __('settings.api.ability_reservations_write'),
                'sense:read' => __('settings.api.ability_sense_read'),
                'webhooks:manage' => __('settings.api.ability_webhooks_manage'),
                '*' => __('settings.api.ability_all'),
            ],
        ]);
    }
}
