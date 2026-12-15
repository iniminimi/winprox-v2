<?php

use App\Actions\Messages\CountUnreadDirectMessagesAction;
use App\Actions\Messages\ListConversationsAction;
use App\Actions\Messages\ListMessageContactsAction;
use App\Actions\Messages\MarkConversationReadAction;
use App\Actions\Messages\SendDirectMessageAction;
use App\Actions\Messages\ShowConversationAction;
use App\Actions\Retention\PruneDirectMessagesAction;
use App\Actions\Settings\UpdateTenantMessagesSettingsAction;
use App\Actions\Team\DeleteWorkerAction;
use App\Actions\TenantPurge\CollectTenantPurgeCountsAction;
use App\Data\Messages\MessageParticipant;
use App\Data\Messages\SendMessageData;
use App\Enums\MessageContactScope;
use App\Jobs\SendWorkerPushJob;
use App\Livewire\Pages\Messages;
use App\Livewire\Pages\Settings;
use App\Livewire\Public\TimePortal;
use App\Models\AuditLog;
use App\Models\ClockPoint;
use App\Models\DirectMessage;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Support\Gdpr\UserDataExporter;
use App\Support\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

/**
 * Tenant met Berichten aan, twee vestigingen, twee teams.
 *
 * @return array<string, mixed>
 */
function messagesSetup(array $tenantAttributes = []): array
{
    $tenant = Tenant::factory()->create(array_merge(['messages_enabled' => true], $tenantAttributes));
    Tenancy::actAs($tenant->id);

    $north = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Noord']);
    $south = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Zuid']);
    $teamA = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'clocks_all_locations' => false]);
    $teamB = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'clocks_all_locations' => false]);

    $ann = Worker::factory()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $teamA->id, 'first_name' => 'Ann', 'last_name' => 'Noord', 'clocks_all_locations' => false]);
    $ann->locations()->sync([$north->id]);
    $bob = Worker::factory()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $teamB->id, 'first_name' => 'Bob', 'last_name' => 'Noord', 'clocks_all_locations' => false]);
    $bob->locations()->sync([$north->id]);
    $cas = Worker::factory()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $teamB->id, 'first_name' => 'Cas', 'last_name' => 'Zuid', 'clocks_all_locations' => false]);
    $cas->locations()->sync([$south->id]);
    $dirk = Worker::factory()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $teamA->id, 'first_name' => 'Dirk', 'last_name' => 'Zuid', 'clocks_all_locations' => false]);
    $dirk->locations()->sync([$south->id]);

    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id, 'name' => 'Beheerder']);
    $southOffice = User::factory()->create(['tenant_id' => $tenant->id, 'role' => User::ROLE_EMPLOYEE, 'name' => 'Kantoor Zuid', 'sees_all_locations' => false]);
    $southOffice->locations()->sync([$south->id]);

    return compact('tenant', 'north', 'south', 'teamA', 'teamB', 'ann', 'bob', 'cas', 'dirk', 'admin', 'southOffice');
}

function contactKeys(Tenant $tenant, MessageParticipant $actor): array
{
    $contacts = app(ListMessageContactsAction::class)->handle($tenant, $actor);

    return $contacts['workers']->map(fn (Worker $w) => 'worker:'.$w->id)
        ->merge($contacts['users']->map(fn (User $u) => 'user:'.$u->id))
        ->sort()->values()->all();
}

it('toont per locatie alleen wie een vestiging deelt, plus teamgenoten, en is symmetrisch', function () {
    $s = messagesSetup();

    // Ann (Noord, team A): Bob (Noord), Dirk (teamgenoot), beheerder. Niet Cas of Kantoor Zuid.
    expect(contactKeys($s['tenant'], MessageParticipant::worker($s['ann'])))
        ->toBe(collect(['worker:'.$s['bob']->id, 'worker:'.$s['dirk']->id, 'user:'.$s['admin']->id])->sort()->values()->all());

    // Kantoor Zuid: Cas en Dirk (Zuid), de beheerder. Niet Ann of Bob.
    expect(contactKeys($s['tenant'], MessageParticipant::user($s['southOffice'])))
        ->toBe(collect(['worker:'.$s['cas']->id, 'worker:'.$s['dirk']->id, 'user:'.$s['admin']->id])->sort()->values()->all());

    // Symmetrie: wie Ann ziet, ziet Ann ook.
    foreach (contactKeys($s['tenant'], MessageParticipant::worker($s['ann'])) as $key) {
        expect(contactKeys($s['tenant'], MessageParticipant::fromKey($key)))->toContain('worker:'.$s['ann']->id);
    }
});

it('toont bij bereik organisatie iedereen behalve jezelf, gedeactiveerden en de superuser', function () {
    $s = messagesSetup(['messages_contact_scope' => 'tenant']);
    $s['cas']->update(['is_active' => false]);
    User::factory()->create(['tenant_id' => $s['tenant']->id, 'is_superuser' => true]);

    expect(contactKeys($s['tenant'], MessageParticipant::worker($s['ann'])))
        ->toBe(collect([
            'worker:'.$s['bob']->id, 'worker:'.$s['dirk']->id,
            'user:'.$s['admin']->id, 'user:'.$s['southOffice']->id,
        ])->sort()->values()->all());
});

it('verstuurt een bericht, versleuteld, met audit zonder tekst en push zonder tekst', function () {
    Queue::fake();
    $s = messagesSetup();

    $message = app(SendDirectMessageAction::class)->handle(
        $s['tenant'],
        MessageParticipant::user($s['admin']),
        new SendMessageData(MessageParticipant::worker($s['ann']), 'Geheim: sleutel ligt onder de mat'),
    );

    expect($message->description)->toBe('Geheim: sleutel ligt onder de mat')
        ->and(DB::table('direct_messages')->where('id', $message->id)->value('description'))->not->toContain('sleutel');

    $audit = AuditLog::query()->where('action', 'direct_message.sent')->firstOrFail();
    expect(json_encode($audit->payload))->not->toContain('sleutel')
        ->and($audit->payload['recipient'])->toBe('worker:'.$s['ann']->id);

    Queue::assertPushed(SendWorkerPushJob::class, function (SendWorkerPushJob $job) use ($s) {
        return $job->workerId === (int) $s['ann']->id
            && ! str_contains(json_encode($job->replace), 'sleutel')
            && str_contains($job->url, 'open=messages');
    });

    expect(app(CountUnreadDirectMessagesAction::class)->handle((int) $s['tenant']->id, MessageParticipant::worker($s['ann'])))->toBe(1);
});

it('weigert berichten buiten het bereik, aan jezelf, of als Berichten uit staat', function () {
    $s = messagesSetup();
    $send = app(SendDirectMessageAction::class);

    expect(fn () => $send->handle($s['tenant'], MessageParticipant::worker($s['ann']), new SendMessageData(MessageParticipant::worker($s['cas']), 'Hoi')))
        ->toThrow(InvalidArgumentException::class, 'recipient_not_allowed');
    expect(fn () => $send->handle($s['tenant'], MessageParticipant::worker($s['ann']), new SendMessageData(MessageParticipant::worker($s['ann']), 'Hoi')))
        ->toThrow(InvalidArgumentException::class, 'recipient_not_allowed');
    expect(fn () => $send->handle($s['tenant'], MessageParticipant::worker($s['ann']), new SendMessageData(MessageParticipant::worker($s['bob']), str_repeat('a', 501))))
        ->toThrow(InvalidArgumentException::class, 'description_invalid');

    $s['tenant']->update(['messages_enabled' => false]);
    expect(fn () => $send->handle($s['tenant']->fresh(), MessageParticipant::worker($s['ann']), new SendMessageData(MessageParticipant::worker($s['bob']), 'Hoi')))
        ->toThrow(InvalidArgumentException::class, 'messages_disabled');

    $s['tenant']->update(['messages_enabled' => true, 'checkmate_mode' => true]);
    expect($s['tenant']->fresh()->messagesEnabled())->toBeFalse();
});

it('toont gesprekken met ongelezen tellers en zet ze op gelezen', function () {
    Queue::fake();
    $s = messagesSetup();
    $send = app(SendDirectMessageAction::class);
    $ann = MessageParticipant::worker($s['ann']);
    $bob = MessageParticipant::worker($s['bob']);
    $admin = MessageParticipant::user($s['admin']);

    $send->handle($s['tenant'], $bob, new SendMessageData($ann, 'Een'));
    $send->handle($s['tenant'], $bob, new SendMessageData($ann, 'Twee'));
    $send->handle($s['tenant'], $ann, new SendMessageData($admin, 'Aan kantoor'));

    $list = app(ListConversationsAction::class)->handle($s['tenant'], $ann);
    expect($list)->toHaveCount(2)
        ->and($list[0]['partner']->key())->toBe($admin->key())
        ->and($list[0]['unread'])->toBe(0)
        ->and($list[1]['name'])->toBe('Bob Noord')
        ->and($list[1]['unread'])->toBe(2)
        ->and($list[1]['last']->description)->toBe('Twee');

    $conversation = app(ShowConversationAction::class)->handle($s['tenant'], $ann, $bob);
    expect($conversation['messages']->pluck('description')->all())->toBe(['Een', 'Twee'])
        ->and($conversation['can_reply'])->toBeTrue();

    expect(app(MarkConversationReadAction::class)->handle($s['tenant'], $ann, $bob))->toBe(2);
    expect(app(CountUnreadDirectMessagesAction::class)->handle((int) $s['tenant']->id, $ann))->toBe(0);

    // De beheerder ziet alleen het eigen gesprek met Ann, niet dat van Ann met Bob.
    $adminList = app(ListConversationsAction::class)->handle($s['tenant'], $admin);
    expect($adminList)->toHaveCount(1)->and($adminList[0]['partner']->key())->toBe($ann->key());
});

it('maakt een gesprek alleen-lezen als de partner niet meer bereikbaar is', function () {
    Queue::fake();
    $s = messagesSetup();
    app(SendDirectMessageAction::class)->handle($s['tenant'], MessageParticipant::worker($s['ann']), new SendMessageData(MessageParticipant::worker($s['bob']), 'Hoi'));

    $s['bob']->update(['is_active' => false]);

    $conversation = app(ShowConversationAction::class)->handle($s['tenant'], MessageParticipant::worker($s['ann']), MessageParticipant::worker($s['bob']));
    expect($conversation['can_reply'])->toBeFalse()
        ->and($conversation['messages'])->toHaveCount(1);
});

it('wist het hele gesprek als een uitvoerder of medewerker verwijderd wordt, en bij de tenant', function () {
    Queue::fake();
    $s = messagesSetup();
    $send = app(SendDirectMessageAction::class);
    $send->handle($s['tenant'], MessageParticipant::worker($s['ann']), new SendMessageData(MessageParticipant::worker($s['bob']), 'Van Ann'));
    $send->handle($s['tenant'], MessageParticipant::worker($s['bob']), new SendMessageData(MessageParticipant::worker($s['ann']), 'Van Bob'));
    $send->handle($s['tenant'], MessageParticipant::user($s['admin']), new SendMessageData(MessageParticipant::worker($s['dirk']), 'Van kantoor'));

    app(DeleteWorkerAction::class)->handle($s['ann'], (int) $s['admin']->id);
    expect(DirectMessage::query()->count())->toBe(1);

    expect(app(CollectTenantPurgeCountsAction::class)->handle($s['tenant'])['direct_messages'])->toBe(1);

    $s['admin']->delete();
    expect(DirectMessage::query()->count())->toBe(0);

    $send->handle($s['tenant'], MessageParticipant::worker($s['cas']), new SendMessageData(MessageParticipant::worker($s['dirk']), 'Hoi'));
    $tenantId = (int) $s['tenant']->id;
    Tenancy::forget();
    $s['tenant']->delete();
    expect(DB::table('direct_messages')->where('tenant_id', $tenantId)->count())->toBe(0);
});

it('wist berichten ouder dan 90 dagen', function () {
    $s = messagesSetup();
    $old = DirectMessage::factory()->create(['tenant_id' => $s['tenant']->id, 'sender_worker_id' => $s['ann']->id, 'recipient_worker_id' => $s['bob']->id]);
    $old->forceFill(['created_at' => now()->subDays(91)])->save();
    $recent = DirectMessage::factory()->create(['tenant_id' => $s['tenant']->id, 'sender_worker_id' => $s['ann']->id, 'recipient_worker_id' => $s['bob']->id]);
    $recent->forceFill(['created_at' => now()->subDays(89)])->save();

    expect(app(PruneDirectMessagesAction::class)->handle(true))->toBe(['scanned' => 1, 'removed' => 1]);
    expect(DirectMessage::query()->count())->toBe(2);

    app(PruneDirectMessagesAction::class)->handle();
    expect(DirectMessage::query()->pluck('id')->all())->toBe([$recent->id]);
});

it('zet Berichten aan via Instellingen, standaard uit, en weigert Checkmate', function () {
    $tenant = Tenant::factory()->create();
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    expect($tenant->fresh()->messagesEnabled())->toBeFalse()
        ->and($tenant->fresh()->messagesContactScope())->toBe(MessageContactScope::Location);

    $this->actingAs($admin);
    Livewire::test(Settings::class)
        ->assertSee(__('settings.messages.title'))
        ->set('messagesEnabled', true)
        ->set('messagesContactScope', 'tenant')
        ->call('saveMessagesSettings');

    expect($tenant->fresh()->messagesEnabled())->toBeTrue()
        ->and($tenant->fresh()->messagesContactScope())->toBe(MessageContactScope::Tenant);

    $checkmate = Tenant::factory()->create(['checkmate_mode' => true]);
    expect(fn () => app(UpdateTenantMessagesSettingsAction::class)->handle($checkmate, (int) $checkmate->id, true, MessageContactScope::Location, null))
        ->toThrow(InvalidArgumentException::class, 'checkmate_messages_unavailable');
});

it('toont Berichten in het beheer alleen als het aan staat, en nooit voor de superuser', function () {
    Queue::fake();
    $s = messagesSetup();
    app(SendDirectMessageAction::class)->handle($s['tenant'], MessageParticipant::worker($s['ann']), new SendMessageData(MessageParticipant::user($s['admin']), 'Lamp kapot in gang'));

    $this->actingAs($s['admin'])->get(route('messages.index'))
        ->assertOk()
        ->assertSee('Ann Noord')
        ->assertSee(__('common.nav.messages'));

    Livewire::actingAs($s['admin'])->test(Messages::class)
        ->call('openConversation', 'worker:'.$s['ann']->id)
        ->assertSee('Lamp kapot in gang')
        ->set('description', 'Komt in orde')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSee('Komt in orde');

    expect(DirectMessage::query()->where('sender_user_id', $s['admin']->id)->count())->toBe(1)
        ->and(app(CountUnreadDirectMessagesAction::class)->handle((int) $s['tenant']->id, MessageParticipant::user($s['admin'])))->toBe(0);

    // Iemand anders kan het gesprek van de beheerder met Ann niet openen.
    Livewire::actingAs($s['southOffice'])->test(Messages::class)
        ->call('openConversation', 'worker:'.$s['ann']->id)
        ->assertDontSee('Lamp kapot in gang')
        ->assertSee(__('portal.messages.read_only'));

    $superuser = User::factory()->create(['tenant_id' => $s['tenant']->id, 'is_superuser' => true]);
    $this->actingAs($superuser)->get(route('messages.index'))->assertForbidden();

    $s['tenant']->update(['messages_enabled' => false]);
    $this->actingAs($s['admin']->fresh())->get(route('messages.index'))->assertForbidden();
});

it('toont de tegel Berichten op het gsm-portaal en verstuurt van daaruit', function () {
    Queue::fake();
    $s = messagesSetup();
    $s['ann']->update(['field_icon_slug' => 'heart']);
    ClockPoint::factory()->create(['tenant_id' => $s['tenant']->id, 'qr_token' => 'messages-clock', 'location_id' => $s['north']->id]);
    app(SendDirectMessageAction::class)->handle($s['tenant'], MessageParticipant::user($s['admin']), new SendMessageData(MessageParticipant::worker($s['ann']), 'Kom even langs'));

    Livewire::test(TimePortal::class, ['token' => 'messages-clock'])
        ->set('first_name', 'Ann')
        ->set('last_name', 'Noord')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon')
        ->assertSee(__('portal.tiles.messages'))
        ->call('openMessages')
        ->assertSee('Beheerder')
        ->call('openMessageConversation', 'user:'.$s['admin']->id)
        ->assertSee('Kom even langs')
        ->set('messageDescription', 'Ik kom eraan')
        ->call('sendPortalMessage')
        ->assertHasNoErrors()
        ->assertSee('Ik kom eraan')
        ->call('closeMessages')
        ->call('openMessageContacts')
        ->assertSee('Bob Noord')
        ->assertDontSee('Cas Zuid');

    expect(DirectMessage::query()->where('sender_worker_id', $s['ann']->id)->value('description'))->toBe('Ik kom eraan');
});

it('neemt eigen berichten op in de GDPR-export', function () {
    Queue::fake();
    $s = messagesSetup();
    app(SendDirectMessageAction::class)->handle($s['tenant'], MessageParticipant::user($s['admin']), new SendMessageData(MessageParticipant::worker($s['ann']), 'Export mij'));

    $payload = app(UserDataExporter::class)->export($s['admin']);
    expect($payload['direct_messages'])->toHaveCount(1)
        ->and($payload['direct_messages'][0]['direction'])->toBe('sent')
        ->and($payload['direct_messages'][0]['description'])->toBe('Export mij');
});
