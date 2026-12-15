<?php

namespace App\Data\Messages;

use App\Enums\MessageParticipantType;
use App\Models\User;
use App\Models\Worker;

/**
 * Eén deelnemer aan een gesprek. Sleutel "worker:12" of "user:7" voor de UI
 * en de API, zodat een worker en een user met hetzelfde id nooit verward worden.
 */
final readonly class MessageParticipant
{
    public function __construct(
        public MessageParticipantType $type,
        public int $id,
    ) {}

    public static function worker(Worker|int $worker): self
    {
        return new self(MessageParticipantType::Worker, $worker instanceof Worker ? (int) $worker->id : $worker);
    }

    public static function user(User|int $user): self
    {
        return new self(MessageParticipantType::User, $user instanceof User ? (int) $user->id : $user);
    }

    public static function fromKey(string $key): ?self
    {
        if (! preg_match('/^(worker|user):([1-9]\d{0,18})$/', $key, $m)) {
            return null;
        }

        return new self(MessageParticipantType::from($m[1]), (int) $m[2]);
    }

    public function key(): string
    {
        return $this->type->value.':'.$this->id;
    }

    public function isWorker(): bool
    {
        return $this->type === MessageParticipantType::Worker;
    }

    public function equals(self $other): bool
    {
        return $this->type === $other->type && $this->id === $other->id;
    }
}
