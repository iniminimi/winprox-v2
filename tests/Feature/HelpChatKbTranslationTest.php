<?php

declare(strict_types=1);

use App\Actions\Communication\ExportPendingHelpChatKbEntryTranslationsAction;
use App\Actions\Communication\ImportHelpChatKbEntryTranslationsAction;
use App\Actions\HelpChat\SaveHelpChatKbEntryAction;
use App\Actions\HelpChat\SaveHelpChatKbEntryTranslationAction;
use App\Enums\HelpChatKnowledgeBaseEntryTranslationStatus;
use App\Livewire\Platform\Help as PlatformHelp;
use App\Models\HelpChatKnowledgeBaseEntryTranslation;
use App\Models\User;
use App\Services\Translation\TranslationProviderInterface;
use App\Support\HelpChat\HelpChatFaqMatcher;
use Livewire\Livewire;
use Tests\Support\FakeTranslationProvider;

beforeEach(function (): void {
    app()->instance(TranslationProviderInterface::class, new FakeTranslationProvider);
});

it('importeert geen brontaal-echo als kennisbankvertaling', function (): void {
    $entry = app(SaveHelpChatKbEntryAction::class)->handle(
        null,
        'nl',
        'qzxw_kb_echo_test',
        ['qzxwplkmn kb echo test'],
        'Ga naar Taken en klik Download rapport.',
        true,
    );

    $imported = app(ImportHelpChatKbEntryTranslationsAction::class)->handle([
        [
            'help_chat_kb_entry_id' => $entry->id,
            'locale' => 'it',
            'answer' => 'Ga naar Taken en klik Download rapport.',
            'patterns' => ['qzxwplkmn kb echo test'],
        ],
    ]);

    $row = HelpChatKnowledgeBaseEntryTranslation::query()
        ->where('help_chat_knowledge_base_entry_id', $entry->id)
        ->where('locale', 'it')
        ->first();

    expect($imported)->toBe(0)
        ->and($row?->status)->toBe(HelpChatKnowledgeBaseEntryTranslationStatus::Pending)
        ->and($row?->answer)->toBeNull();
});

it('houdt een kennisbankvertaling als een trefwoord gelijk blijft', function (): void {
    $entry = app(SaveHelpChatKbEntryAction::class)->handle(
        null,
        'nl',
        'qzxw_kb_cognate_test',
        ['kalender'],
        'De verwarming is kapot.',
        true,
    );

    $imported = app(ImportHelpChatKbEntryTranslationsAction::class)->handle([
        [
            'help_chat_kb_entry_id' => $entry->id,
            'locale' => 'de',
            'answer' => 'Die Heizung ist kaputt.',
            'patterns' => ['kalender'],
        ],
    ]);

    $row = HelpChatKnowledgeBaseEntryTranslation::query()
        ->where('help_chat_knowledge_base_entry_id', $entry->id)
        ->where('locale', 'de')
        ->first();

    expect($imported)->toBe(1)
        ->and($row?->status)->toBe(HelpChatKnowledgeBaseEntryTranslationStatus::Completed)
        ->and($row?->answer)->toBe('Die Heizung ist kaputt.')
        ->and($row?->patterns)->toBe(['kalender']);
});

it('zet foute voltooide kennisbankvertalingen terug op pending bij backfill', function (): void {
    $entry = app(SaveHelpChatKbEntryAction::class)->handle(
        null,
        'nl',
        'qzxw_kb_backfill_test',
        ['qzxwplkmn kb backfill'],
        'Nederlands antwoord.',
        true,
    );

    HelpChatKnowledgeBaseEntryTranslation::query()
        ->where('help_chat_knowledge_base_entry_id', $entry->id)
        ->where('locale', 'it')
        ->update([
            'answer' => 'Nederlands antwoord.',
            'patterns' => ['qzxwplkmn kb backfill'],
            'status' => HelpChatKnowledgeBaseEntryTranslationStatus::Completed,
        ]);

    app(\App\Actions\Communication\BackfillHelpChatKbEntryTranslationSlotsAction::class)->handle();

    $row = HelpChatKnowledgeBaseEntryTranslation::query()
        ->where('help_chat_knowledge_base_entry_id', $entry->id)
        ->where('locale', 'it')
        ->first();

    expect($row?->status)->toBe(HelpChatKnowledgeBaseEntryTranslationStatus::Pending)
        ->and($row?->answer)->toBeNull();
});

it('toont vertalingen in de bewerk-modal', function (): void {
    $super = User::factory()->superuser()->create();

    $entry = app(SaveHelpChatKbEntryAction::class)->handle(
        null,
        'nl',
        'qzxw_kb_edit_modal',
        ['qzxwplkmn kb edit modal'],
        'Nederlands antwoord.',
        true,
    );

    app(ImportHelpChatKbEntryTranslationsAction::class)->handle([
        [
            'help_chat_kb_entry_id' => $entry->id,
            'locale' => 'en',
            'answer' => 'English answer.',
            'patterns' => ['qzxwplkmn kb edit modal en'],
        ],
    ]);

    Livewire::actingAs($super)
        ->test(PlatformHelp::class)
        ->call('openEditKb', $entry->id)
        ->assertSee('(EN)')
        ->assertSet('kbTranslationDrafts.en.answer', 'English answer.')
        ->assertSet('kbTranslationDrafts.en.patterns', 'qzxwplkmn kb edit modal en')
        ->assertSee(__('platform.help.kb_translation_status_completed'));
});

it('maakt pending vertaalrijen aan na opslaan kennisbank-item', function (): void {
    $entry = app(SaveHelpChatKbEntryAction::class)->handle(
        null,
        'nl',
        'export_taken',
        ['exporteer taken'],
        'Ga naar Taken en klik Download rapport.',
        true,
    );

    $rows = HelpChatKnowledgeBaseEntryTranslation::query()
        ->where('help_chat_knowledge_base_entry_id', $entry->id)
        ->get();

    expect($rows)->toHaveCount(count(expectedTargetLocales('nl')))
        ->and($rows->every(fn ($row) => $row->status === HelpChatKnowledgeBaseEntryTranslationStatus::Pending))->toBeTrue();
});

it('exporteert en importeert pending kennisbankvertalingen', function (): void {
    $entry = app(SaveHelpChatKbEntryAction::class)->handle(
        null,
        'nl',
        'export_taken',
        ['exporteer taken'],
        'Ga naar Taken en klik Download rapport.',
        true,
    );

    $exportItems = app(ExportPendingHelpChatKbEntryTranslationsAction::class)->handle();

    expect($exportItems)->toHaveCount(count(expectedTargetLocales('nl')))
        ->and($exportItems[0])->toHaveKeys(['help_chat_kb_entry_id', 'source_answer', 'source_patterns', 'locale']);

    $imported = app(ImportHelpChatKbEntryTranslationsAction::class)->handle([
        [
            'help_chat_kb_entry_id' => $entry->id,
            'locale' => 'en',
            'answer' => 'Go to Tasks and click Download report.',
            'patterns' => ['export tasks'],
        ],
    ]);

    expect($imported)->toBe(1);

    $matcher = app(HelpChatFaqMatcher::class);
    app()->setLocale('en');

    expect($matcher->match('how do I export tasks', 'en'))
        ->toBe('Go to Tasks and click Download report.');
});

it('geeft brontaal-antwoord voor gebruikers in de brontaal', function (): void {
    app(SaveHelpChatKbEntryAction::class)->handle(
        null,
        'nl',
        'qzxw_kb_brontaal_test',
        ['qzxwplkmn export taken kb test'],
        'Ga naar Taken en klik Download rapport.',
        true,
    );

    $matcher = app(HelpChatFaqMatcher::class);

    expect($matcher->match('qzxwplkmn export taken kb test', 'nl'))
        ->toBe('Ga naar Taken en klik Download rapport.');
});

it('zet vertalingen opnieuw pending bij wijziging bronantwoord', function (): void {
    $entry = app(SaveHelpChatKbEntryAction::class)->handle(
        null,
        'nl',
        'export_taken',
        ['exporteer taken'],
        'Ga naar Taken en klik Download rapport.',
        true,
    );

    app(ImportHelpChatKbEntryTranslationsAction::class)->handle([
        [
            'help_chat_kb_entry_id' => $entry->id,
            'locale' => 'en',
            'answer' => 'Go to Tasks and click Download report.',
            'patterns' => ['export tasks'],
        ],
    ]);

    app(SaveHelpChatKbEntryAction::class)->handle(
        $entry->id,
        'nl',
        'export_taken',
        ['exporteer taken'],
        'Nieuw antwoord in het Nederlands.',
        true,
    );

    $row = HelpChatKnowledgeBaseEntryTranslation::query()
        ->where('help_chat_knowledge_base_entry_id', $entry->id)
        ->where('locale', 'en')
        ->first();

    expect($row?->status)->toBe(HelpChatKnowledgeBaseEntryTranslationStatus::Pending)
        ->and($row?->answer)->toBeNull();
});

it('bewaart een manuele kennisbankvertaling als voltooid', function (): void {
    $entry = app(SaveHelpChatKbEntryAction::class)->handle(
        null,
        'nl',
        'qzxw_kb_manual_test',
        ['qzxw manueel rapport'],
        'Ga naar Taken en klik Download rapport.',
        true,
    );

    $superuser = User::factory()->superuser()->create();

    Livewire::actingAs($superuser)
        ->test(PlatformHelp::class)
        ->call('openEditKb', $entry->id)
        ->assertSet('kbTranslationDrafts.fr.patterns', 'qzxw manueel rapport')
        ->set('kbTranslationDrafts.fr.patterns', "qzxw rapport manuel\n")
        ->set('kbTranslationDrafts.fr.answer', 'Allez dans Tâches et cliquez sur Télécharger le rapport.')
        ->call('saveKbTranslation', 'fr')
        ->assertHasNoErrors()
        ->assertSet('kbTranslationSavedLocale', 'fr')
        ->assertSet('kbTranslationDrafts.fr.status', 'completed');

    $row = HelpChatKnowledgeBaseEntryTranslation::query()
        ->where('help_chat_knowledge_base_entry_id', $entry->id)
        ->where('locale', 'fr')
        ->first();

    expect($row?->status)->toBe(HelpChatKnowledgeBaseEntryTranslationStatus::Completed)
        ->and($row?->patterns)->toBe(['qzxw rapport manuel'])
        ->and($row?->answer)->toBe('Allez dans Tâches et cliquez sur Télécharger le rapport.');

    $exported = app(ExportPendingHelpChatKbEntryTranslationsAction::class)->handle();
    expect(collect($exported)->where('help_chat_kb_entry_id', $entry->id)->where('locale', 'fr'))->toBeEmpty();
});

it('weigert een lege manuele kennisbankvertaling', function (): void {
    $entry = app(SaveHelpChatKbEntryAction::class)->handle(
        null,
        'nl',
        'qzxw_kb_manual_empty',
        ['qzxw leeg'],
        'Antwoord.',
        true,
    );

    Livewire::actingAs(User::factory()->superuser()->create())
        ->test(PlatformHelp::class)
        ->call('openEditKb', $entry->id)
        ->set('kbTranslationDrafts.de.answer', '')
        ->call('saveKbTranslation', 'de')
        ->assertHasErrors(['kbTranslationDrafts.de.answer']);
});

it('laat geen manuele vertaling toe in de brontaal', function (): void {
    $entry = app(SaveHelpChatKbEntryAction::class)->handle(
        null,
        'nl',
        'qzxw_kb_manual_source',
        ['qzxw bron'],
        'Antwoord.',
        true,
    );

    app(SaveHelpChatKbEntryTranslationAction::class)
        ->handle($entry->id, 'nl', ['qzxw bron'], 'Antwoord.');
})->throws(InvalidArgumentException::class, 'locale_not_translatable');
