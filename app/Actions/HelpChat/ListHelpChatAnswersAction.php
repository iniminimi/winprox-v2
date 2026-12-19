<?php

namespace App\Actions\HelpChat;

use App\Models\HelpChatUnansweredQuestion;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class ListHelpChatAnswersAction
{
    /**
     * Recente antwoorden van de helpdesk op de eigen vragen, nieuwste eerst.
     *
     * @return Collection<int, HelpChatUnansweredQuestion>
     */
    public function handle(User $user): Collection
    {
        return HelpChatUnansweredQuestion::query()
            ->where('user_id', $user->id)
            ->where('answered_at', '>=', now()->subDays(HelpChatUnansweredQuestion::ANSWER_VISIBLE_DAYS))
            ->latest('answered_at')
            ->limit(10)
            ->get();
    }
}
