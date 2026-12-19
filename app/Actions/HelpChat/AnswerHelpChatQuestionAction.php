<?php

namespace App\Actions\HelpChat;

use App\Actions\Audit\LogAuditAction;
use App\Models\HelpChatUnansweredQuestion;

/**
 * Bewaart het antwoord van de helpdesk bij de vraag, zodat de vraagsteller het in de
 * assistent ziet. Een portaalvraag heeft geen account om aan te antwoorden en verdwijnt.
 */
class AnswerHelpChatQuestionAction
{
    public function __construct(private LogAuditAction $logAudit) {}

    public function handle(int $questionId, string $answer, ?int $actorUserId = null): void
    {
        $question = HelpChatUnansweredQuestion::query()->open()->findOrFail($questionId);

        if ($question->user_id === null) {
            $question->delete();
        } else {
            $question->update([
                'answer' => trim($answer),
                'answered_at' => now(),
            ]);
        }

        $this->logAudit->handle(
            $actorUserId,
            null, // platformhandeling: niet in het activiteitenlog van de klant
            'help_chat.question.answered',
            HelpChatUnansweredQuestion::class,
            $question->id,
            ['tenant_id' => $question->tenant_id],
        );

        HelpChatUnansweredQuestion::query()
            ->where('answered_at', '<', now()->subDays(HelpChatUnansweredQuestion::ANSWER_VISIBLE_DAYS))
            ->delete();
    }
}
