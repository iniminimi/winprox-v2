<?php

namespace App\Actions\HelpChat;

use App\Models\HelpChatUnansweredQuestion;
use App\Models\User;

class MarkHelpChatAnswersSeenAction
{
    public function handle(User $user): void
    {
        HelpChatUnansweredQuestion::query()
            ->where('user_id', $user->id)
            ->whereNotNull('answered_at')
            ->whereNull('answer_seen_at')
            ->update(['answer_seen_at' => now()]);
    }
}
