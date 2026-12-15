<?php

namespace App\Data\Messages;

final readonly class SendMessageData
{
    public function __construct(
        public MessageParticipant $recipient,
        public string $description,
    ) {}
}
