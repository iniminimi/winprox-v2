<?php

namespace App\Actions\Messages;

use App\Data\Messages\MessageParticipant;
use App\Models\DirectMessage;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use Illuminate\Support\Collection;

/**
 * Gesprekkenlijst van één deelnemer: per gesprekspartner het laatste bericht
 * en het aantal ongelezen berichten, nieuwste gesprek eerst. Alleen eigen
 * gesprekken; er bestaat geen manier om die van anderen op te vragen.
 */
class ListConversationsAction
{
    public const MAX_CONVERSATIONS = 200;

    public function __construct(private ListMessageContactsAction $contacts) {}

    /**
     * @return Collection<int, array{partner: MessageParticipant, name: string, last: DirectMessage, unread: int, can_reply: bool}>
     */
    public function handle(Tenant $tenant, MessageParticipant $actor): Collection
    {
        $tenantId = (int) $tenant->id;
        $meIsSender = $actor->isWorker() ? 'sender_worker_id = ?' : 'sender_user_id = ?';
        $meIsRecipient = $actor->isWorker() ? 'recipient_worker_id = ?' : 'recipient_user_id = ?';

        $rows = DirectMessage::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->involving($actor)
            ->selectRaw(
                "CASE WHEN {$meIsSender} THEN recipient_worker_id ELSE sender_worker_id END AS partner_worker_id, "
                ."CASE WHEN {$meIsSender} THEN recipient_user_id ELSE sender_user_id END AS partner_user_id, "
                .'MAX(id) AS last_id, '
                ."SUM(CASE WHEN {$meIsRecipient} AND read_at IS NULL THEN 1 ELSE 0 END) AS unread",
                [$actor->id, $actor->id, $actor->id],
            )
            ->groupBy('partner_worker_id', 'partner_user_id')
            ->orderByDesc('last_id')
            ->limit(self::MAX_CONVERSATIONS)
            ->toBase()
            ->get();

        if ($rows->isEmpty()) {
            return collect();
        }

        $lastMessages = DirectMessage::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $rows->pluck('last_id')->map(fn ($id) => (int) $id)->all())
            ->get()
            ->keyBy('id');

        $workerIds = $rows->pluck('partner_worker_id')->filter()->map(fn ($id) => (int) $id)->all();
        $userIds = $rows->pluck('partner_user_id')->filter()->map(fn ($id) => (int) $id)->all();
        $workers = Worker::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->whereIn('id', $workerIds)->get()->keyBy('id');
        $users = User::query()->where('tenant_id', $tenantId)->whereIn('id', $userIds)->get()->keyBy('id');

        $contacts = $this->contacts->handle($tenant, $actor);
        $reachable = $contacts['workers']->map(fn (Worker $w) => MessageParticipant::worker($w)->key())
            ->merge($contacts['users']->map(fn (User $u) => MessageParticipant::user($u)->key()))
            ->flip();

        return $rows->map(function ($row) use ($lastMessages, $workers, $users, $reachable) {
            $partner = $row->partner_worker_id !== null
                ? MessageParticipant::worker((int) $row->partner_worker_id)
                : MessageParticipant::user((int) $row->partner_user_id);
            $person = $partner->isWorker() ? $workers->get($partner->id) : $users->get($partner->id);
            $last = $lastMessages->get((int) $row->last_id);
            if ($person === null || $last === null) {
                return null;
            }

            return [
                'partner' => $partner,
                'name' => ResolveMessageParticipantAction::displayName($person),
                'last' => $last,
                'unread' => (int) $row->unread,
                'can_reply' => $reachable->has($partner->key()),
            ];
        })->filter()->values();
    }
}
