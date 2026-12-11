<?php

namespace App\Actions\HelpChat;

use App\Actions\Audit\LogAuditAction;
use App\Enums\HelpChatKnowledgeBaseEntryTranslationStatus;
use App\Models\HelpChatKnowledgeBaseEntry;
use App\Models\HelpChatKnowledgeBaseEntryTranslation;
use App\Support\Translation\LocaleSupport;

/**
 * Manuele vertaling van een kennisbank-item in één doeltaal. Telt als voltooid,
 * zodat de Ollama-export ze niet opnieuw oppikt.
 */
class SaveHelpChatKbEntryTranslationAction
{
    public function __construct(private LogAuditAction $logAudit) {}

    /**
     * @param  list<string>  $patterns
     */
    public function handle(
        int $entryId,
        string $locale,
        array $patterns,
        string $answer,
        ?int $actorUserId = null,
    ): HelpChatKnowledgeBaseEntryTranslation {
        $entry = HelpChatKnowledgeBaseEntry::query()->findOrFail($entryId);
        $locale = LocaleSupport::normalize($locale);

        if (! in_array($locale, LocaleSupport::targetLocalesForSource($entry->original_language), true)) {
            throw new \InvalidArgumentException('locale_not_translatable');
        }

        $patterns = array_values(array_filter(
            array_map(static fn (string $pattern): string => trim($pattern), $patterns),
            static fn (string $pattern): bool => $pattern !== '',
        ));
        $answer = trim($answer);

        if ($patterns === []) {
            throw new \InvalidArgumentException('patterns_required');
        }

        if ($answer === '') {
            throw new \InvalidArgumentException('answer_required');
        }

        $row = HelpChatKnowledgeBaseEntryTranslation::query()->firstOrNew([
            'help_chat_knowledge_base_entry_id' => $entry->id,
            'locale' => $locale,
        ]);

        $row->fill([
            'patterns' => $patterns,
            'answer' => $answer,
            'status' => HelpChatKnowledgeBaseEntryTranslationStatus::Completed,
        ])->save();

        $this->logAudit->handle(
            $actorUserId,
            null,
            'help_chat.kb_translation.saved',
            HelpChatKnowledgeBaseEntryTranslation::class,
            $row->id,
            ['entry_id' => $entry->id, 'locale' => $locale],
        );

        return $row;
    }
}
