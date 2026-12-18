<?php

declare(strict_types=1);

use App\Actions\HelpChat\ProcessHelpChatMessageAction;
use App\Models\HelpChatKnowledgeBaseEntry;
use App\Models\Tenant;
use App\Models\User;
use App\Support\HelpChat\HelpChatFaqMatcher;

beforeEach(function (): void {
    app()->setLocale('nl');
});

it('laat een kennisbankzin voorgaan op de handleiding bij het lange woord', function (): void {
    HelpChatKnowledgeBaseEntry::query()->create([
        'original_language' => 'nl',
        'match_key' => 'inchecken_uitleg',
        'patterns' => ['Ik weet niet hoe ik moet inchecken'],
        'answer' => 'Scan de Clock Point-QR. Aanmelden is nog geen inklokken.',
        'is_active' => true,
    ]);

    $matcher = app(HelpChatFaqMatcher::class);
    $answer = 'Scan de Clock Point-QR. Aanmelden is nog geen inklokken.';

    expect($matcher->match('inchecken', 'nl'))->toBe($answer)
        ->and($matcher->match('Ik weet niet hoe ik moet inchecken', 'nl'))->toBe($answer)
        ->and($matcher->match('hoe moet ik inchecken', 'nl'))->toBe($answer)
        ->and($matcher->match('ik weet niet', 'nl'))->not->toBe($answer);
});

it('antwoordt in het Engels uit de kennisbank als de portaaltaal er geen heeft', function (): void {
    HelpChatKnowledgeBaseEntry::query()->create([
        'original_language' => 'nl',
        'match_key' => 'pauze_nemen',
        'patterns' => ['pauze'],
        'answer' => 'Tik op Pauze starten.',
        'is_active' => true,
    ]);
    HelpChatKnowledgeBaseEntry::query()->create([
        'original_language' => 'en',
        'match_key' => 'take_break',
        'patterns' => ['pauza'],
        'answer' => 'Tap Start break.',
        'is_active' => true,
    ]);

    $matcher = app(HelpChatFaqMatcher::class);

    expect($matcher->match('pauza', 'ro'))->toBe('Tap Start break.')
        ->and($matcher->match('pauze', 'ro'))->not->toBe('Tik op Pauze starten.');
});

it('vindt een kennisbankvraag via één zoekwoord uit die vraag', function (): void {
    HelpChatKnowledgeBaseEntry::query()->create([
        'original_language' => 'nl',
        'match_key' => 'hoe_moet_ik_een_pauze_nemen',
        'patterns' => ['Hoe moet ik een pauze nemen ?'],
        'answer' => 'Je moet ingeklokt zijn. Tik op Pauze starten.',
        'is_active' => true,
    ]);

    $matcher = app(HelpChatFaqMatcher::class);
    $answer = 'Je moet ingeklokt zijn. Tik op Pauze starten.';

    expect($matcher->match('pauze', 'nl'))->toBe($answer)
        ->and($matcher->match('Pauze?', 'nl'))->toBe($answer)
        ->and($matcher->match('pauzes', 'nl'))->toBe($answer)
        ->and($matcher->match('pauze nemen', 'nl'))->toBe($answer)
        ->and($matcher->match('hoe moet ik', 'nl'))->not->toBe($answer)
        ->and($matcher->match('pauze verlof', 'nl'))->not->toBe($answer);
});

it('vindt een vertaalde kennisbankvraag via één zoekwoord', function (): void {
    $entry = HelpChatKnowledgeBaseEntry::query()->create([
        'original_language' => 'nl',
        'match_key' => 'pauze_vertaald',
        'patterns' => ['Hoe moet ik een pauze nemen ?'],
        'answer' => 'Tik op Pauze starten.',
        'is_active' => true,
    ]);

    app(\App\Actions\HelpChat\SaveHelpChatKbEntryTranslationAction::class)
        ->handle($entry->id, 'fr', ['Comment prendre une pause ?'], 'Touchez Démarrer la pause.');

    expect(app(HelpChatFaqMatcher::class)->match('pause', 'fr'))->toBe('Touchez Démarrer la pause.');
});

it('matcht een kort kennisbankpatroon als de vraag dat patroon bevat', function (): void {
    HelpChatKnowledgeBaseEntry::query()->create([
        'original_language' => 'nl',
        'match_key' => 'qr_melden',
        'patterns' => ['qr melden'],
        'answer' => 'Scan de code op de unit.',
        'is_active' => true,
    ]);

    expect(app(HelpChatFaqMatcher::class)->match('Hoe kan ik via qr melden?', 'nl'))
        ->toBe('Scan de code op de unit.');
});

it('beantwoordt Time-vragen vanuit pagina-hulp Clock Points', function (): void {
    $matcher = app(HelpChatFaqMatcher::class);

    $answer = $matcher->match('Hoe werkt Time / klokken inchecken?', 'nl');

    expect($answer)->toContain('Clock Point')
        ->and($answer)->not->toBe(__('faq.items.time_clock.summary'));
});

it('beantwoordt manueel inklokken vanuit aanwezigheid-paginahulp', function (): void {
    $matcher = app(HelpChatFaqMatcher::class);

    $answer = $matcher->match('gsm vergeten manueel inklokken', 'nl');

    expect($answer)->toContain('Manueel inklokken')
        ->and($answer)->toContain('geen toestel');
});

it('beantwoordt taak-toewijzing vanuit pagina-hulp i.p.v. korte FAQ', function (): void {
    $matcher = app(HelpChatFaqMatcher::class);

    $answer = $matcher->match('hoe wijs ik een taak toe aan een team?', 'nl');

    expect($answer)->toContain('Team toewijzen')
        ->and($answer)->toContain('operationeel team')
        ->and($answer)->not->toBe(__('faq.items.team_follow_up.summary'));
});

it('beantwoordt reserveren vanuit pagina-hulp', function (): void {
    $matcher = app(HelpChatFaqMatcher::class);

    expect($matcher->match('reserveren', 'nl'))->toContain('Reserveringen')
        ->and($matcher->match('Hoe werken reserveringen?', 'nl'))->toContain('Reserveringen')
        ->and($matcher->match('reserveren', 'nl'))->not->toBe(__('faq.items.reservations.summary'));
});

it('beantwoordt aan-de-slag vanuit handleiding', function (): void {
    $matcher = app(HelpChatFaqMatcher::class);

    $answer = $matcher->match('aan de slag', 'nl');

    expect($answer)->toContain(__('manual.getting_started.title'))
        ->and($answer)->toContain(__('manual.step_1_title'));
});

it('beantwoordt starttemplate vanuit dashboard-paginahulp', function (): void {
    $matcher = app(HelpChatFaqMatcher::class);

    expect($matcher->match('starttemplate', 'nl'))->toContain('Starttemplate')
        ->and($matcher->match('op weg geholpen', 'nl'))->toContain('Wil je op weg geholpen worden?');
});

it('beantwoordt werkmenu vanuit instellingen-paginahulp', function (): void {
    $matcher = app(HelpChatFaqMatcher::class);

    $answer = $matcher->match('werkmenu', 'nl');

    expect($answer)->toContain('Werkmenu instellingen')
        ->and($answer)->toContain('beheerders')
        ->and($answer)->toContain('Kalender')
        ->and($answer)->not->toBe(__('faq.items.work_menu.summary'));
});

it('doorzoekt de handleiding zonder config-patroon', function (): void {
    config([
        'help_chat_page_help.entries' => [],
        'help_chat_faq.entries' => [],
    ]);

    $matcher = app(\App\Support\HelpChat\HelpChatFaqMatcher::class);

    expect($matcher->match('werkmenu', 'nl'))->toContain('Werkmenu instellingen')
        ->and($matcher->match('status', 'nl'))->toBeNull();
});

it('beantwoordt checkmate via FAQ-summary', function (): void {
    $matcher = app(HelpChatFaqMatcher::class);

    expect($matcher->match('checkmate', 'nl'))
        ->toBe(__('faq.items.checkmate.summary'));
});

it('doorzoekt voor checkmate-tenants de checkmate-handleiding', function (): void {
    $tenant = Tenant::factory()->create(['checkmate_mode' => true]);
    \App\Support\Tenancy::actAs($tenant->id);

    try {
        $matcher = app(\App\Support\HelpChat\HelpChatPageHelpMatcher::class);

        $answer = $matcher->searchManual('klantbezoek werkadres', 'nl');
        expect($answer)->not->toBeNull()
            ->and($answer)->toContain('klantbezoek');
    } finally {
        \App\Support\Tenancy::forget();
    }
});

it('beantwoordt pricing via FAQ met nieuwe tier-structuur', function (): void {
    $matcher = app(HelpChatFaqMatcher::class);

    $answer = $matcher->match('Wat kost Facility?', 'nl');

    expect($answer)->toBe(__('faq.items.pricing.summary'))
        ->and($answer)->toContain('10/25/50')
        ->and($answer)->toContain('Corporate');
});

it('beantwoordt meldingsvragen vanuit pagina-hulp', function (): void {
    $matcher = app(HelpChatFaqMatcher::class);

    $answer = $matcher->match('Hoe werkt een melding?', 'nl');

    expect($answer)->toContain('Meldingen')
        ->and($answer)->not->toBe(__('faq.items.how_it_works.summary'));
});

it('beantwoordt wat is een unit check vanuit pagina-hulp unit checks', function (): void {
    $matcher = app(HelpChatFaqMatcher::class);

    $answer = $matcher->match('wat is een unit check?', 'nl');

    expect($answer)->toContain('Wat is een unit check?')
        ->and($answer)->toContain('OK of Niet OK')
        ->and($answer)->toContain('Inschakelen')
        ->and($answer)->not->toContain('QR-afdrukblad')
        ->and($answer)->not->toContain('Avery');
});

it('beantwoordt units-vragen vanuit pagina-hulp Units, niet locatie-QR', function (): void {
    $matcher = app(HelpChatFaqMatcher::class);

    $answer = $matcher->match('Waar vind ik de units?', 'nl');

    expect($answer)->toContain('Wat ziet u hier?')
        ->and($answer)->toContain('unit')
        ->and($answer)->not->toContain('QR-afdrukblad')
        ->and($answer)->not->toContain('Avery');
});

it('beantwoordt locaties-vragen vanuit pagina-hulp Locaties', function (): void {
    $matcher = app(HelpChatFaqMatcher::class);

    $answer = $matcher->match('Hoe voeg ik locaties toe?', 'nl');

    expect($answer)->toContain('Locatie toevoegen')
        ->and($answer)->not->toContain('QR-afdrukblad');
});

it('beantwoordt IoT vanuit pagina-hulp', function (): void {
    $matcher = app(HelpChatFaqMatcher::class);

    $answer = $matcher->match('Wat is IoT Connect sensor?', 'nl');

    expect($answer)->toContain('IoT')
        ->and($answer)->not->toContain('Facility+')
        ->and($answer)->not->toBe(__('faq.items.iot.summary'));
});

it('koppelt voor-wie vragen aan FAQ', function (): void {
    $matcher = app(HelpChatFaqMatcher::class);

    expect($matcher->match('Voor wie is WinProx?', 'nl'))
        ->toBe(__('faq.items.for_who.summary'));
});

it('beantwoordt e-mailbevestiging vanuit pagina-hulp categorieën', function (): void {
    $matcher = app(HelpChatFaqMatcher::class);

    $answer = $matcher->match('Hoe werkt e-mailbevestiging bij een QR-melding?', 'nl');

    expect($answer)->toContain('E-mailbevestiging verplicht')
        ->and($answer)->toContain('bevestigingslink')
        ->and($answer)->not->toBe(__('faq.items.reporter_portal.summary'));
});

it('beantwoordt Microsoft-login vanuit pagina-hulp backoffice', function (): void {
    $matcher = app(HelpChatFaqMatcher::class);

    $answer = $matcher->match('inloggen met microsoft', 'nl');

    expect($answer)->toContain('Inloggen met Microsoft')
        ->and($answer)->toContain('prikklok');
});

it('beantwoordt weggezette kaders vanuit pagina-hulp', function (): void {
    $matcher = app(HelpChatFaqMatcher::class);

    $answer = $matcher->match('Hoe zet ik kaders weg op het beginscherm?', 'nl');

    expect($answer)->toContain('Snel naar een actie')
        ->and($answer)->toContain('handje')
        // Het eigenlijke antwoord: een kader bewaart een snelkoppeling en geeft ze terug.
        ->and($answer)->toContain('Een kader waar u een snelkoppeling heen sleept, bewaart die')
        ->and($answer)->toContain('sleep het kader terug')
        ->and($answer)->not->toBe(__('faq.items.dashboard_cards.summary'));
});

it('koppelt pagina-hulp zonder bare status-woord', function (): void {
    $matcher = app(HelpChatFaqMatcher::class);

    expect($matcher->match('Waar vind ik pagina-hulp?', 'nl'))
        ->toBe(__('faq.items.page_help.summary'));
});

it('geeft tenant-insight bij overzicht, niet bij bare status', function (): void {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $action = app(ProcessHelpChatMessageAction::class);

    $insight = $action->handle($user, 'Geef een overzicht');
    expect($insight['content'])->toBe(
        __('help.insight.summary', [
            'locations' => 0,
            'units' => 0,
            'issues' => 0,
            'tasks' => 0,
        ])
    );

    $matcher = app(HelpChatFaqMatcher::class);
    expect($matcher->match('status', 'nl'))->toBeNull();
});
