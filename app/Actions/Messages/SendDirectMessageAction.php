<?php

namespace App\Actions\Messages;

use App\Actions\Notifications\DispatchWorkerPushAction;
use App\Data\Messages\MessageParticipant;
use App\Data\Messages\SendMessageData;
use App\Models\DirectMessage;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Support\Audit\AuditRecorder;
use App\Support\Push\WorkerPushScreen;
use App\Support\Validation\TextDescriptionLimits;
use InvalidArgumentException;

/**
 * Verstuurt één 1-op-1-bericht. Zelfde Action voor gsm-portaal, beheer en API.
 *
 * Foutcodes: messages_disabled, sender_inactive, recipient_not_allowed,
 * description_invalid. De auditlog bewaart alleen ids, nooit de tekst.
 * Een uitvoerder krijgt een pushmelding zonder de tekst van het bericht.
 */
class SendDirectMessageAction
{
    public function __construct(
        private ListMessageContactsAction $contacts,
        private ResolveMessageParticipantAction $resolve,
        private DispatchWorkerPushAction $push,
        private AuditRecorder $audit,
    ) {}

    public function handle(Tenant $tenant, MessageParticipant $actor, SendMessageData $data): DirectMessage
    {
        if (! $tenant->messagesEnabled()) {
            throw new InvalidArgumentException('messages_disabled');
        }

        $description = trim($data->description);
        if ($description === '' || mb_strlen($description) > TextDescriptionLimits::MAX) {
            throw new InvalidArgumentException('description_invalid');
        }

        $sender = $this->resolve->handle($tenant, $actor);
        if (! $sender->is_active) {
            throw new InvalidArgumentException('sender_inactive');
        }

        if ($actor->equals($data->recipient)) {
            throw new InvalidArgumentException('recipient_not_allowed');
        }

        $match = $this->contacts->handle($tenant, $actor, $data->recipient);
        $recipient = $match['workers']->first() ?? $match['users']->first();
        if (! $recipient instanceof Worker && ! $recipient instanceof User) {
            throw new InvalidArgumentException('recipient_not_allowed');
        }

        $message = DirectMessage::query()->create([
            'tenant_id' => (int) $tenant->id,
            'sender_worker_id' => $actor->isWorker() ? $actor->id : null,
            'sender_user_id' => $actor->isWorker() ? null : $actor->id,
            'recipient_worker_id' => $data->recipient->isWorker() ? $data->recipient->id : null,
            'recipient_user_id' => $data->recipient->isWorker() ? null : $data->recipient->id,
            'description' => $description,
        ]);

        $this->audit->record(
            userId: $actor->isWorker() ? null : $actor->id,
            tenantId: (int) $tenant->id,
            action: 'direct_message.sent',
            modelType: DirectMessage::class,
            modelId: (int) $message->id,
            payload: [
                'id' => (int) $message->id,
                'sender' => $actor->key(),
                'recipient' => $data->recipient->key(),
            ],
        );

        if ($recipient instanceof Worker) {
            $this->push->handle(
                $tenant,
                $recipient,
                'portal.messages.push_title',
                'portal.messages.push_body',
                ['name' => ResolveMessageParticipantAction::displayName($sender)],
                WorkerPushScreen::MESSAGES,
                'message:'.$actor->key(),
            );
        }

        return $message;
    }
}
