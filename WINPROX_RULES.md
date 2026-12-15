# WinProx — Project Rules (v2, vereenvoudigde herbouw)

WinProx is **één** facilitaire meldingsapp. De oude sectoren (Real Estate, Hospitality) en
externe partijen (contractors, eigenaars/owners) bestaan **niet** meer.

**Doel:** **dezelfde functionaliteit als de oude WinProx Facility**, maar volledig **schoon
herschreven**. "Simpel" slaat op de **architectuur, de code en de visuele stijl** — niet op het
weglaten van features. We mikken dus op **Facility-pariteit** (locaties/units met bulk + QR-pack,
meldingen met filters, taken, kalender, teams + workers + Clock Point-QR, abonnement/proefperiode,
FAQ & kennisbank, juridische documenten, contact, hulp-chat, briefing), zonder de oude rommel.

> Kern: **Melding → Taken → afhandeling**. Een melding kan **meerdere taken** hebben,
> elk toegewezen aan **één operationeel team** (optioneel ook aan **één worker** van dat team).

**Visuele stijl (hard):** screenshots van de oude app dienen als doel voor **layout, structuur en
UX** — **kleuren NIET kopiëren**. Beheer-UI-thema's: **Modern** (default; donkere sidebar,
foto-achtergrond, glass surfaces), **Standaard** (licht), **Donker** (nachtmodus). Emerald blijft
het enige accent. Geen regenboogaccenten.

> ## ⚠ Werkwijze nr. 0 (hard) — Herlees ALTIJD eerst deze regels
> **V1 is ontspoord doordat regels niet (her)gelezen werden.** Daarom, vóór én tijdens elke taak:
> 1. Lees **`WINPROX_RULES.md`**, de relevante **`.cursor/rules/*`**, en bij ontwerpkeuzes
>    **`WINPROX_DIRECTION.md`** (roadmap, achtergrond) opnieuw — ook bij kleine wijzigingen.
> 2. Toets je plan expliciet aan: één stijl voor knoppen/pillen/kaders, minimale locales (4 talen
>    in pariteit), token-CSS/`wp-*`, thin Livewire → Actions + Form Requests, case-sensitive paden,
>    foto-golden-path, géén blur op beheer, geen sector-/contractor-/owner-overhead.
> 3. Bij twijfel of conflict: **stop en herlees**, kies de regel — niet de snelste hack.
> 4. Na een afgeronde taak: beoordeel de klantgerichte release note (§15). Alleen wat de
>    gebruiker merkt, als concept, maximaal één nota per dag. Publiceren pas als het
>    op productie staat.
> Doel: kleine, consistente diffs; geen wildgroei zoals in V1.

---

## 1. Stack

- **Backend:** Laravel 12 (PHP 8.2+).
- **Frontend:** Livewire 4 + Blade.
- **Styling:** Tailwind v4 (via `@tailwindcss/vite`) + een kleine, gedeelde `wp-*` componentlaag.
- **Build:** Vite. **DB:** MySQL. **Lokaal:** Windows → **Productie:** Linux.
- **Python (lokaal, AI/tooling):** beschikbaar op
  `C:\Users\domin\AppData\Local\Programs\Python\Python313\python.exe`.
  Gebruik dit pad expliciet (niet `python` uit PATH — dat kan de Windows Store-stub zijn).
  Geschikt voor bulkbewerkingen (bv. locale/JSON) wanneer dat sneller/veiliger is dan handmatig
  patchen. **Tijdelijke scripts altijd opruimen** na gebruik — nooit in de repo laten staan.
- **Promo-mail = Cloud86 SMTP** (`municipal_promo`). Amazon SES is in augustus 2026 geprobeerd
  (domein `winprox.app` geverifieerd in `eu-west-1`); **production access is geweigerd**. Niet
  opnieuw inbouwen: geen SES-mailer, geen SNS-hook, geen `aws/aws-sdk-php` voor e-mail.
  Interval **20 seconden** (`PromoSmtpThrottle`, Cloud86 ~250 mails/uur). Bounces via IMAP
  (nieuwe bounces elke 5 minuten). Verzending stopt om **23:00 Europe/Brussels** en meteen bij
  een **Spamhaus DBL / domeinlisting** in een bounce. Niet automatisch hervatten. De reden
  (`emails_paused_reason` + optioneel detail) staat op de campagne en in de UI.
  **Uitgaande mail opstellen (deliverability):** §14 — golden path `NewQrIssueMail`, altijd
  `List-Unsubscribe`, geen user-snippet in subject.

---

## 2. Cross-platform (Windows → Linux)

- Linux is **case-sensitive**. Behandel bestandsnamen, paden, view-namen, route-namen en
  vertaalsleutels strikt hoofdlettergevoelig. "Werkt lokaal" is geen bewijs.
- Hernoem nooit een bestand enkel op casing zonder dubbelcheck (breekt bij git/Linux).
- Bij Windows↔Linux-afwijking: eerst root cause (case/pad/encoding/cache), dan één minimale fix.
- **Geen UTF-8 BOM** in bronbestanden (hard). Een BOM in `config/*.php` of andere PHP die
  bij elke request laadt, komt vóór **elke** response (ook Livewire JS) → Alpine/Livewire
  kapot lokaal. Een BOM in **`.env`** breekt login/sessie. Schrijf altijd UTF-8 **zonder** BOM.
  Handhaving: `npm run check:bom`, `npm run check:architecture`, git pre-commit (`.githooks`).
  Zie `.cursor/rules/no-utf8-bom.mdc`.

---

## 3. Architectuur (verplicht)

### 3.0 Integration First (hard, fundament)
- **Alle business logic is volledig onafhankelijk van de UI.** Een Action moet **identiek**
  aanroepbaar zijn door **Livewire, REST API, Webhook, Scheduler, Queue Job en CLI Command** —
  **zonder enige code-duplicatie**.
- Gevolg voor Actions:
  - **Geen** `auth()`, `request()`, `session()`, flash, redirects of Blade/HTTP-afhankelijkheden
    binnen een Action. Geef **expliciete** input mee: gevalideerde data + **actor-context**
    (uitvoerende user/worker + tenant) als argumenten/DTO.
  - **Return data** (model/DTO/primitives), nooit een view of HTTP-response.
  - Validatie woont in **Form Requests** voor HTTP-ingangen, maar de regels zijn **herbruikbaar**
    (bv. een statische `rules()`) zodat niet-HTTP-ingangen (scheduler/CLI/job) dezelfde validatie
    kunnen toepassen.
  - Idempotent/queue-veilig waar relevant; tenant-scope expliciet (nooit impliciet via globale state).
- Elke ingang (Livewire-component, API-controller, webhook-handler, command, job) is **dun**:
  input verzamelen → valideren → **één** Action aanroepen → resultaat presenteren in dat kanaal.

### 3.1 Actions — alle business logic
- Alle business logic in `app/Actions/[Module]/[Naam]Action.php`.
- Eén publieke methode: `handle(...)` met expliciete argumenten (zie §3.0); geen verborgen globals.
- Actions doen DB-mutaties, notificaties, jobs, berekeningen, **event-dispatch (webhooks)**. Een Action mag een andere Action aanroepen.
- Geen logica dupliceren: bestaat de workflow al, roep de Action aan.

### 3.2 Livewire-componenten — dun
- **Geen** DB-queries of `Model::create()` in Livewire.
- **Geen** business logic. Rol: input opvangen → valideren via Form Request → **één** Action aanroepen → UI tonen.

### 3.3 Form Requests — validatie
- Validatieregels altijd in `app/Http/Requests/[Module]/[Naam]Request.php`. Nooit in Livewire of Action.
- Regels **herbruikbaar** (statische `rules()`) zodat niet-HTTP-ingangen (API/CLI/job/scheduler) dezelfde validatie kunnen toepassen.

### 3.3a DTOs — getypte input voor Actions
- Actions ontvangen waar mogelijk een **getypte DTO** (`app/Data/[Module]/[Naam]Data.php`), **nooit** een HTTP `Request`.
- De ingang (Livewire/API/CLI) bouwt de DTO uit gevalideerde input; de Action werkt puur met de DTO + actor/tenant-context.

### 3.3b Enums — geen magic strings
- Alle statussen/typen als **PHP enum** in `app/Enums`. Nooit losse string-literals in queries, Blade of Livewire.

### 3.3c Policies — autorisatie op één plek
- Autorisatie **altijd** via `app/Policies`. **Geen** handmatige rolchecks (`isAdmin()` e.d.) verspreid in controllers, Livewire of Blade — gebruik `authorize()`/`can()` die naar de policy verwijzen.

### 3.3d Audit logging — elke DB-write
- Elke schrijfactie wordt gelogd in `audit_logs`: **`user_id, tenant_id, action, model_type, model_id, payload, created_at`**.
- Centraal (bv. een `LogAuditAction`/listener op domein-events), niet ad hoc per scherm dupliceren.

### 3.3e Verboden patronen (hard)
- **Geen** `DB::` of `Model::create()/update()/delete()` buiten een Action.
- **Geen** business-logica in models, Blade of Livewire (models = relaties/scopes/casts/accessors).
- **Geen** repository-pattern, service-laag-duplicatie of static workflow-helpers.
- **Geen** N+1: eager-load relaties, filter in de database (niet in collections), **pagineer** lijsten.

### 3.4 API & Webhooks — first-class (vanaf het begin)
- **WinProx is API-first.** Elke domeinmutatie loopt via een **Action**; web (Livewire) én **REST API**
  zijn slechts twee dunne ingangen op **dezelfde Actions + dezelfde Form Requests**. Nooit logica
  dupliceren voor de API.
- **REST API:** versioned onder **`/api/v1`**, JSON in/uit, **token-auth via Laravel Sanctum**
  (personal access tokens, per gebruiker, **tenant-scoped** via de token-eigenaar). Consistente
  response-envelope + foutformaat; paginatie op lijsten. Routes in `routes/api.php`,
  controllers in `app/Http/Controllers/Api/V1/...` (dun → Form Request → Action → JSON resource).
- **Webhooks (uitgaand):** domein-events (bv. `issue.created`, `issue.approved`,
  `issue.status_changed`, `task.created`, `task.started`, `task.completed`) worden **per tenant**
  naar geregistreerde endpoints gestuurd. Verplicht: **queued** levering, **HMAC-signature** header
  (shared secret per endpoint), **retries** met backoff, en een **delivery-log**. Beheer van
  endpoints + events in de app (admin).
- **Webhooks (inkomend):** generieke, geverifieerde ontvangst-endpoints onder `/api/v1/hooks/...`
  (signature/secret check) → mappen naar een Action. (Stripe-webhooks blijven hun eigen latere fase.)
- **Elke nieuwe feature** levert daarom mee: (a) de Action(s), (b) waar zinvol een API-endpoint, en
  (c) de relevante webhook-event(s). Test API + webhook-dispatch in Pest.

---

## 4. Datamodel & statussen

### 4.1 Entiteiten (kern)
- **Tenant** — organisatie (root van multi-tenancy). **Geen productsector** (geen hospitality /
  real-estate-fork, geen `tenant.sector`). Wettelijke **aanwezigheidsregimes** (CIAO schoonmaak /
  later bouw) zijn **config op Time**, geen aparte apps — zie §4.5.
- **User** — beheerder/staff met login.
- **Location** — locatie/site (was "Property"; we werken **niet** meer met eigendommen).
- **Unit** — asset/ruimte/machine binnen een Location, met QR-token.
- **InternalTeam** — operationeel team (veldwerk via Clock Point-QR).
- **Worker** — uitvoerder **zonder** login (meldt zich aan via Clock Point-QR).
- **Time** omvat prikklok (`WorkShift`) én **planning** (`shift_types` + `planned_shifts` / uurrooster).
  Facility blijft in dezelfde app. Het uurrooster is geen payroll en geen CIAO-submit:
  publiceren stuurt niets naar de RSZ.
- **Issue** — de **melding**.
- **Task** — een **taak** op een melding, toegewezen aan **één team** (optioneel één worker
  van dat team). Een melding heeft er ≥1.
- **IssueUpdate** — tijdlijn/notities op een melding.
- **Document** / **Announcement** — per Unit/Location (bv. handleiding van een machine, mededeling "groot onderhoud").

### 4.5 Aanwezigheidscompliance RSZ (CIAO) — Time-uitbreiding
Optionele laag **boven Time** (niet boven Facility-kern). Doel: realtime aanwezigheid doorsturen
naar de Belgische RSZ-dienst **Check In and Out at Work** (`presenceRegistration`), zonder een
tweede product of V1-sectorfork.

**Productkader (hard)**
- Facility blijft: melding → taken → afhandeling. CIAO = **Time-compliance-add-on**.
- Het **uurrooster** (`planned_shifts`) is planning, geen aanwezigheid: publiceren stuurt
  niets naar de RSZ. CIAO blijft Clock Point IN/OUT + pauzes.
- **Geen** aparte schoonmaak-/bouw-app, **geen** contractor-/owner-portalen, **geen** Dimona/
  payroll-suite in deze laag.
- **Checkmate** is een plan-preset op dezelfde codebase (`checkmate_mode`-entitlement,
  whitelist-gating, geen fork, geen aparte sectorlogica — spec: `docs/CHECKMATE.md`). Nieuwe
  features zijn voor Checkmate-tenants onzichtbaar tenzij expliciet aan de
  Checkmate-whitelist toegevoegd.
- **Geen** Checkinatwork (CAW)-webservice in golf 1 — dat is een ander RSZ-kanaal (bouw tot
  vóór de CIAO-uitbreiding). Golf 2 =zelfde CIAO-pijplijn + nieuwe **scope**, niet CAW nabootsen
  “voor het geval dat”.

**Golven**
1. **Golf 1 (nu):** scope `CiaoCleaning` — schoonmaak/onderhoud onroerend voor derden (30bis /
   Aangifte van werken), IN + OUT + pauzes, realtime, worker zelf via Clock Point.
2. **Golf 2 (vanaf RSZ-live, streefdatum 1 apr 2027):** scope `CiaoConstruction` — werken in
   onroerende staat + stortklaar beton (drempel o.a. ≥ €500k excl. btw volgens RSZ). Zelfde
   client/pijplijn; mapper/validatie/copy aanpassen aan officiële specs. Feature-flag
   `rsz.construction_scope_enabled` (default uit) tot specs bekend/live zijn. Scope + UI +
   tests staan klaar achter die flag. Geen belofte “automatisch 100 % compliant zonder release”.

**Architectuur (herbruikbaar — Integration First)**
```
ClockIn / ClockOut / StartBreak / EndBreak / VisitStart / VisitEnd
  → MapPresenceEventsAction (scope-aware IN/OUT)
  → SubmitPresenceBatchAction → RszPresenceRegistrationClient
  → PresenceSubmission (log: rsz id, validity, remarks)
```
- Business logic alleen in **Actions** + queued jobs; Livewire dun.
- **Eén** RSZ-client (`presenceRegistration` sim/prod); scope = enum/config, geen
  `CleaningClient` vs `BuildingClient` tenzij RSZ een tweede contract publiceert.
- Clock-/break-Actions blijven **sector-agnostisch**; enqueue alleen als tenant compliance aan heeft.

**Datamodel (golf 1 geïmplementeerd — geen magic strings: enums)**

| Entiteit | Velden (richting) | Opmerking |
|----------|-------------------|-----------|
| `Tenant` | `enterprise_number` *of* `foreign_vat_number`; `presence_compliance_enabled`; actieve `PresenceComplianceScope` | KBO/CBE/BCE (zelfde Belgische nummer; UI per taal) of foreign VAT; OAuth/certificaat = **platform** (WinProx Chaman), niet per tenant |
| `Worker` | `ssin` (11 cijfers, encrypted at rest) | NISS/INSZ; least-privilege UI; GDPR/DPA |
| `Location` en/of `ClockPoint` | `contractual_relationship_reference` (DDT, 13 chars); placeOfWork via bestaand adres **of** coords | Één bron per prikpunt; geen duplicatie zonder reden |
| `presence_submissions` (nieuw) | tenant, worker, shift/break-ref, type IN/OUT, payload-meta, rsz_id, validity, remarks JSON, submitted_at | Audit + herprobeer; geen business logic in model |

**Invariant (hard):** `WorkShift` = paid/workday time. `WorkVisit` = verified work at a
customer location (location pin), or at a unit with its own pin. Inklokken opent de
betaalde dag en is geen straalcontrole rond een klant. Staat **GPS vragen bij in- en
uitklokken** aan, dan weigert de portaal-inklok (`ClockPointQr`) zonder GPS-positie:
die coördinaten zijn de controle waar de uitvoerder was. Uitklokken, pauzes, manueel
inkloken, API, het klokscherm-PIN en inklokken vanuit beheer (zijbalk, bron `backoffice`) blijven zonder die poort. Werk starten blijft de
straalcontrole. **Aanmelden en inklokken zijn gescheiden.** Sticker en wisselende
klokscherm-QR (`/time/{token}`) geven één scan-grant, twee minuten geldig. Aanmeldlink en startscherm-icoon
(`/cp/{token}`) geven die niet. Op een vaste prikklok kan in-/uitklokken en verplaatsen
pas met die scan. Checkmate klokt in en uit vanuit het icoon zonder scan; een scan blijft
ook daar een prik. Pauzes vragen nooit een scan. Een bladwijzer van de sticker-URL telt
nog als scan.

**Mapping (golf 1 — schoonmaak, bekend):** zonder GPS-bezoeken: clock in → IN; break start →
OUT; break end → IN; clock out → OUT. Met `time_gps_visits`: clock in/out sturen **geen**
CIAO; visit start → IN; visit end → OUT; pauzes tijdens een bezoek blijven OUT/IN. Golf 2:
zelfde events, verplichtingen bevestigen tegen RSZ-bouwspecs.

**UI:** settings (CIAO-kader onderaan, grijs tot superuser inschakelt op Platform → Tenants
na aanvraag via info@winprox.app; Checkmate-tenants vragen aan via een self-service
formulier (KBO-nummer + scope) — superuser-bevestiging blijft vereist, zie `docs/CHECKMATE.md` §6; CIAO = Time-add-on — bij aanzetten gaat Time mee aan,
**geen** Corporate-eis; daarna enkel **KBO-nummer** (FR BCE / EN CBE) / optioneel buitenlands btw — Chaman-
credentials liggen op het WinProx-platform). Location (DDT + werkplaats), Worker (NISS),
Time → CIAO (submission-status/remarks + opnieuw). Geen nieuwe sidebar-producten buiten
Time/Instellingen.

**Looncodes (beslist 11 dec 2026):** WinProx registreert prestaties met een code van de klant
(looncodes, `payroll_codes`): elke tenant beheert zelf zijn codes (code, label, soort zoals bij
shifttypes) en kiest per afwezigheidsdag een code. Eén generiek mechanisme, nooit per klant of
per sociaal secretariaat: geen naam van een secretariaat in tabellen, klassen of instellingen.
De code is een label voor de loonadministratie van de klant, geen berekening.

**Verboden in deze laag:** Protime-achtige payroll (loonberekening, loonregels per paritair comité, Dimona); CAW-webservice (ook niet in golf 2);
`tenant.sector`; losse “Schoonmaak”-welkompagina als productvariant (campagne-landings blijven
marketing, geen tenant-fork).

**Roostervoorstel (Time, beslist 10 dec 2026):** een voorstel dat open gaten tegenover de
minimumbezetting vult, mag wel. Het blijft een concept dat de beheerder nakijkt en bewaart via
`SavePlannedShiftsAction`; publiceren blijft `PublishWeekAction`. Geen loonberekening, geen
overurentellers. Tenantinstellingen sturen alleen wat het voorstel voorstelt: ze blokkeren nooit
het handmatige rooster (hoogstens een waarschuwing). De tenant is baas.

**Docs bij implementatie:** `docs/FEATURES.md`, `lang/*/product_docs.json` (features + technical +
API indien events), DPA/subverwerkers indien NISS/RSZ-doorgifte, `PRODUCT_DOCS_LAST_UPDATED`.

### 4.2 Statussen (exact vier)
Statussen leven op de **Task**:

| Status | Betekenis |
|--------|-----------|
| **Nieuw (Open)** | Taak aangemaakt, nog niet gestart. |
| **In uitvoering** | Team/uitvoerder is bezig. |
| **Afgehandeld** | Uitvoerder meldt het werk klaar. |
| **Gesloten** | Beheerder bevestigt en sluit. |

De **melding (Issue)** krijgt een **afgeleide** status uit haar taken:
- alle taken **Gesloten** → melding **Gesloten**;
- alle taken **Afgehandeld**/Gesloten → melding **Afgehandeld**;
- minstens één taak **In uitvoering** → melding **In uitvoering**;
- anders → **Nieuw**.

Geen extra statussen (`on_hold`/`not_executed` bestaan niet; vroeger inklappen naar resp. *In uitvoering* / *Gesloten*).

### 4.3 Migratie-discipline
- DB wordt vers opgebouwd (greenfield). Maak nette migraties; geen productie-migraties achteraf wijzigen.
- Foreign keys expliciet benoemen. Indexen bewust op `tenant_id`, `status`, `created_at` en veelgebruikte relaties.

### 4.3a Tekstkolommen (hard)
- Vrije, door gebruikers ingevulde **leestekst** op tenant-modellen heet **`description`** (`text`, `nullable` indien optioneel).
- **Maximum 500 tekens** voor meldingen, taken, tijdlijn-updates, mededelingen, afhandelingsnotities, redenen (sluiten/heropenen/pauze) en overige portaal-/beheer-omschrijvingen (document, unit). DB: `VARCHAR(500)` op brontabellen; validatie via `TextDescriptionLimits::MAX`.
- **Vertalingstabellen:** `{model}_translations.description` — zelfde kolomnaam; **max. 1500 tekens** (`TextDescriptionLimits::TRANSLATION_MAX`, DB `VARCHAR(1500)`) omdat vertalingen langer kunnen uitvallen dan de brontekst. Geen stille afkap — te lange import/vertaling → `failed`.
- **Uitzonderingen (niet hernoemen naar `description`):** `title` (korte label/titel, bv. documentnaam), `notes` (interne admin-notities, meervoud), `message` (contactformulier), systeemvelden (`error`, `user_agent`, …).
- **Geen** nieuwe varianten (`body`, `note`, `text`, `content`) op domain-modellen voor leesbare inhoud.

### 4.4 Multi-tenancy
- Gedeelde DB met `tenant_id` per rij.
- Gebruik een **global scope via trait** (bv. `BelongsToTenant`) zodat elke query automatisch op de tenant filtert. Nooit handmatig vergeten.
- De scope is **bewust omzeilbaar** voor de platform-**superuser** (zie §8).

### 4.4a Locaties: wie mag wat waar (hard, besliste regels)
- **Medewerker (User):** ofwel `sees_all_locations` (Alle locaties, ook nieuwe), ofwel minstens
  één gekoppelde locatie. **Nooit geen locatie.** `accessibleLocationIds()` = `null` betekent alle locaties. Lijsten,
  export, zoeken, kalender en API filteren op dezelfde scope als de detailpagina
  (`Issue::scopeVisibleTo`, `Task::scopeVisibleTo`, `InternalTeam::scopeVisibleTo`).
- **Teams:** een medewerker met gekozen locaties ziet en bewerkt alleen teams met minstens
  één uitvoerder van haar locaties, teams die overal inklokken en lege teams.
- **Organisatiebrede instellingen** (shifttypes, feestdagen): elke medewerker mag ze wijzigen,
  bewust (beslist 3 dec 2026). Het scherm waarschuwt dat het voor de hele organisatie geldt.
- **Shifttypes per locatie** (beslist 10 dec 2026): een werktype geldt voor alle locaties of
  voor gekozen locaties (`shift_types.all_locations` + `location_shift_type`). Afwezigheid
  geldt altijd overal. Dezelfde code mag op een andere locatie andere uren hebben, nooit twee
  keer op één locatie. Zelfde code en uren = één gedeeld type, geen kopie. Een beperkte
  medewerker maakt types alleen voor de eigen locaties en wijzigt alleen types waarvan ze
  alle locaties ziet; algemene types blijven voor iedereen. In het rooster beslist de groep
  in de cel, dan het locatiefilter, dan de standaardgroep van de uitvoerder
  (`ShiftTypeLocations`).
- **Locatierechten:** `manage`/`update` = de locatie zelf wijzigen (beheerder);
  `operate` = werk binnen de locatie (bezetting, unit-import), elke medewerker die ze ziet.
- **Uitvoerder op een unit-QR:** alleen als uitvoerder werken op units van locaties waar
  die mag inklokken (`WorkerDeviceSession::workerCanActOnUnit` → `Worker::canClockAt`).
  Elders: bezoekersweergave.
- **Ingeklokt zijn** is alleen nodig voor het **fotoalbum** (foto's van kinderen). Melden,
  checks, metingen en taken vragen alleen de juiste locatie: de uitvoerder scant de QR
  ter plaatse.
- **Locatie wissen** mag nooit rechten verruimen: `LocationDeletionGuard` blokkeert bij een
  Clock Point of bij de laatste locatie van een beperkte medewerker of uitvoerder.

---

## 5. Lokalisatie (4 talen, klein & per pagina)

- Structuur: **`lang/[locale]/[page].json`** (één bestand per pagina/module). Plus `common.json` voor gedeelde labels (knoppen, statussen).
- Talen **altijd samen** voor backoffice, website en Ollama: `nl`, `en`, `fr`, `de`, `es`, `it` (`locales.supported`). Uitbreidbaar — talenlijst is data-gedreven (`config/locales.php`).
- **Portaal extra** (`locales.portal`): het uitvoerdersportaal mag talen tonen die niet in `supported` staan (nu `pt`, `ro` en `pl`, in die volgorde onder de zes). Meer portaal-talen kunnen later bijkomen zonder `supported` of de Ollama-slots uit te breiden. Die horen niet in de backoffice, de website of de Ollama-inhoudsvertaling. Geen nieuwe Ollama-doeltaal zonder expliciete vraag. Bestanden in `lang/[locale]/`: minstens `portal.json` in volledige pariteit, plus de portaal-sleutels van `time.json`. De pariteitscheck eist de volledige set JSON-bestanden alleen voor `supported`.
- **Ontbreekt een tekst in een taal, dan Engels (hard).** Schermteksten vallen terug op `en` (`app.fallback_locale`). Inhoud die alleen in de zes talen bestaat (zoals de kennisbank van de assistent) toont in een portaaltaal zoals `ro`, `pt` of `pl` ook de Engelse versie, niet het Nederlands.
- Bestanden **minimaal houden (hard)**: **alleen** sleutels die op het scherm écht gebruikt worden. Geen ongebruikte/legacy keys, geen duplicaten, geen "voor het geval dat". Volledig herschreven vanaf nul; geen oude rommel meeslepen. Bij twijfel: key verwijderen i.p.v. behouden.
- **Eén sleutel-conventie:** lowercase, punt-genest, betekenisvol: `[page].[sectie].[element]` (bv. `issues.list.empty_title`, `common.button.save`).
- **Nooit hardcoden** in Blade/PHP. Strikte JSON (geen comments/trailing comma's), UTF-8 **zonder BOM**.
- Na elke edit: `npm run fix:locales` → `npm run check:locales` → `npm run check:locales:parity`. Alle talen moeten identieke sleutels hebben.

---

## 6. UI & CSS (simpel, token-gebaseerd)

### 6.1 Bron & volgorde
- Eén Vite-entry `resources/css/app.css`: Tailwind → Inter (`@fontsource`) → `tokens.css` → `themes/<thema>.css` → `base.css` → `layout.css` → `components.css` → `buttons.css` → `forms.css`.
- **Geen** `<style>`-blokken in Blade. Geen tweede los stylesheet.

### 6.2 Tokens & thema's
- **`tokens.css`** = structurele tokens (radius, schaduw, knop-geometrie, transitie) — thema-onafhankelijk.
- **`themes/modern.css`** = **default** beheer-thema (donkere sidebar, shell-foto + glass via tokens).
- **`themes/simple.css`** = licht “Standaard”. **`themes/dark.css`** = donker (handig op gsm / QR).
- Componenten veranderen **niet** per thema; enkel token-overschrijving + minimale selectors onder
  `[data-theme="..."]`. Geen per-pagina theme-CSS.
- Componenten verwijzen **altijd** naar variabelen, nooit naar harde kleuren.
- **Blur:** moderatie-blur (`.wp-pending-review`) blijft **alleen** op publieke QR-portalen.
  **Decoratieve** `backdrop-filter` (glass) is toegestaan op beheer in thema **Modern**.

### 6.3 Kleuren (Standaard / simple)
- Achtergrond `#e7e8ec` / `#f9fafb`, oppervlak `#ffffff`, rand `#e5e7eb`.
- Tekst: kop `#111827`, body `#4b5563`, secundair `#6b7280`. **Nooit puur zwart `#000`.**
- Accent emerald: `#059669` / `#047857` / `#ecfdf5` / `#bbf7d0`.
- Modern/Donker: zie de tokenwaarden in `themes/modern.css` / `themes/dark.css` (zelfde accentfamilie).

### 6.4 Knoppen, pillen & kaders — ÉÉN definitie, ALTIJD hergebruiken
- **Hard principe (overal, altijd):** knoppen, pillen en kaders/kaarten hebben **één** gedeelde
  stijl-definitie en worden **overal consistent hergebruikt**. **Nooit** per scherm opnieuw stijlen
  met losse utility-combinaties of inline CSS. Eén visuele taal door de hele app — beheer én publiek.
- **Knop:** altijd `.btn` + één variant (`--primary` emerald, `--ghost` secundair, `--warning` amber, `--danger` red). Geometrie uit tokens (hoogte 2.5rem, radius 1rem, `font-weight:700`). Hover `translateY(-2px)` + zachte schaduw; active terug naar 0. **Geen** losse utility-knoppen per scherm.
- **Pil/status:** altijd `.wp-pill` + één variant per status: `--new` (Nieuw), `--progress` (In uitvoering), `--done` (Afgehandeld), `--closed` (Gesloten). **Geen tien stijlen voor dezelfde pil.**
- **Kader/kaart/paneel:** altijd `.wp-card` (oppervlak `#ffffff`, rand `#e5e7eb`, radius 12–16px, zachte gelaagde schaduw, consistente padding). Sectiekop binnen een kaart via gedeelde class, geen ad-hoc varianten. **Geen tien soorten kaders.**
- **Iconen in tegels, knoppen en kaders:** altijd een lijn-icoon uit `<x-wp-icon>` (inline SVG, heroicons-outline, `currentColor`), zoals de andere tegels. **Nooit** een afbeelding (PNG uit `images/icons`, `wp-icon--img`) op een startpagina-tegel of KPI-kader. Bestaat er geen passend lijn-icoon, voeg dan één SVG-pad toe aan `$paths` in `wp-icon.blade.php`.
- Nieuwe variant nodig? Definieer hem **één keer** in de gedeelde CSS (tokens + component-class), hergebruik daarna overal. Wijk je af, dan eerst de gedeelde class uitbreiden — niet lokaal overschrijven.

### 6.5 Apparaat-targeting (responsive)
- **Beheersschermen** (dashboard, meldingen, beheer van locaties/units/teams) → **laptop/desktop-first**. Mogen breed/meerkoloms zijn, maar blijven bruikbaar op kleiner scherm.
- **Veld- en publieke schermen** (publieke QR-meldpagina, Clock Point-portaal, worker-schermen) → **mobiel-first**: één kolom, grote tap-doelen (knoppen min. 2.5rem hoog), belangrijkste actie onderaan binnen duimbereik.
- Zelfde tokens/componenten en **één** CSS-bundel; responsiviteit via eenvoudige breakpoints, geen aparte stylesheet-stack per apparaat.

### 6.5a UI-filosofie
- Voorkeur voor **modals/inline-interacties** boven losse pagina's; minimale navigatiediepte.
- Workers ronden een flow af in **zo weinig mogelijk taps** (veld/portaal, mobiel-first).
- **Modals:** altijd `<x-wp-modal closeMethod="...">` — **Esc** sluit de popup (niet handmatig
  `<div class="wp-modal">` zonder listener). Sluit-methode = dezelfde als Annuleren/X.
  Op computer is elke popup versleepbaar aan zijn `.wp-modal-head` (`resources/js/wp-modal-drag.js`,
  binnen het venster, blijft staan bij een Livewire-hertekening). Een nieuwe popup krijgt dat vanzelf
  zolang hij `.wp-modal` > kaart > `.wp-modal-head` volgt; geen eigen sleepcode per scherm.
- **Paginering / bladerknoppen:** één stijl via `.wp-pagination__control` en `.wp-pagination__page`
  (views `vendor/livewire/tailwind`, `vendor/pagination/tailwind`, component `x-wp-detail-nav`).
  Geen losse `.btn`-varianten voor vorige/volgende/paginanummers.

### 6.6 Na UI-wijziging
- Altijd `npm run build`; vraag bij visuele controle om harde refresh (`Ctrl+F5`).
- **Nooit `vite build` los draaien.** Tailwind scant ook `storage/framework/views` (zie
  `@source` in `resources/css/app.css`), dus een build ná `optimize:clear` mist klassen uit views
  die nog niet gecompileerd zijn. `npm run build` doet daarom eerst `php artisan view:cache`.

---

## 7. Foto-upload (QR-meldingen) — golden path

1. Client-side comprimeren vóór upload (max 1600px, JPEG ~72%) in `.wp-photo-upload-area` (tot 4 foto's).
2. Directe preview via lokale `objectURL`.
3. Upload op achtergrond (queue), UI niet blokkeren.
4. `wire:ignore` op de upload-area; **geen** `wire:model` op de file-input.
5. Server slaat op zonder backend-resize (geen Imagick/GD-resize). Foto's in tabel `issue_photos`.

### 7.1 Moderatie (review vóór publicatie) — verplicht
- Een melding uit een QR-inzending is **niet goedgekeurd** bij aanmaken (`issues.approved_at` is null).
- **Blur geldt UITSLUITEND op publieke QR-pagina's** (na scan): zolang niet goedgekeurd worden
  **beschrijving én foto's geblurd** getoond met overlay "Wacht op controle". Gebruik de klasse
  **`.wp-pending-review`** (blur + overlay).
- **Beheerschermen tonen NOOIT moderatie-blur** op meldingstekst/foto's. Dashboard, meldingen, taken,
  detail enz. blijven onverkort leesbaar om te beoordelen. (Thema **Modern** mag wél decoratieve
  glass-`backdrop-filter` op kaarten/knoppen — dat is geen moderatie-blur.)
- Een beheerder/medewerker keurt goed via **`ApproveIssueAction`** (zet `approved_at`/`approved_by`);
  pas dan unblurt de inhoud ook op de publieke pagina's. Afkeuren = verwijderen.
- Doel: voorkomen dat een malafide melder compromitterende foto's of tekst **publiek** publiceert.

---

## 8. Superuser

- De platform-**superuser** kan een tenant **overnemen/impersoneren** om mee te kijken/helpen.
- Bij impersonatie wordt de tenant-context op die tenant gezet (de global scope filtert dan op die tenant).
- Zonder impersonatie (platformbeheer) wordt de tenant-scope **expliciet en gecontroleerd** omzeild. Nooit ongemerkt data van meerdere tenants mengen.

---

## 9. Tests & compliance-checks

- **Pest** + **factories** voor elk model.
- **Elke Action heeft tests**; voorkeur voor **integratietests** op workflows. Mock alleen externe services.
- Dek de kern-flow: melding aanmaken → taak/taken → statusovergangen → afgeleide meldingstatus → tenant-isolatie → superuser-impersonatie → **API + webhook-dispatch (HMAC)**.
- Vóór merge/PR groen:
  - `php artisan test`
  - `npm run check:locales:parity`
  - `npm run check:architecture`
  - `npm run build` (bij CSS/JS/views)

---

## 10. Git

### Werkwijze (hard)
- We werken **lokaal** (Windows); productie staat op de **server** (Linux, winprox.app).
- Werk op **`main`**, tenzij de gebruiker expliciet een andere branch vraagt.
- Voor de **agent** is een taak af wanneer het **lokaal werkt** en de wijziging
  **gecommit + gepusht** is naar `origin/main`. Push alleen ≠ live.
- **Deploy doet altijd de gebruiker zelf** op de server (`./pull-deploy.sh`).
  De agent mag **niet** SSH’en, niet `pull-deploy.sh` draaien, en niet remote
  deployen — ook niet “voor de zekerheid”.
- Volgorde deploy (gebruiker): **eerst test.winprox.app** (`~/deploy-test.sh`), pas na
  akkoord productie met **`./pull-deploy.sh --van-test`**: dat zet exact de commit van
  test op productie, niet wat er intussen op `main` bijkwam. De draaiende versie
  (commit + datum) staat onderaan de aanmeldpagina en het portaal; zo zijn test en
  productie te vergelijken. Zie `.cursor/rules/test-omgeving.mdc`.
- Niet afsluiten met klaar, uncommitted werk.
- **Toestel-firmware (hard):** alleen nog toestellen met OTA, ook toekomstige (§17).
  Geen flash zonder dat de geflashte binaries in
  `C:\werkmap\winprox-clock\flash\<toestel>\` bewaard, gecommit en gepusht zijn;
  voor de camera in `C:\werkmap\winprox-camera\flash\camera\`. Zie `AGENTS.md` in beide repo's.
  - **`laatst-goed` wijzigt alleen na een groene toesteltest** op het testtoestel:
    `scripts\toesteltest.py` in winprox-clock (ping 200 ≥3x, maxAlloc ≥25 kB na ping,
    werkerlijst en Bluetooth, geen crash/Malloc failed/overgeslagen/json err, Sense 201
    als Sense aan staat, camera statuscheck 200). Het resultaat (GROEN n/n) staat in de
    commit die `laatst-goed` bijwerkt. Rood = niet bijwerken, geen uitzondering.
  - **Klanttoestellen alleen vanuit `laatst-goed`** (Ops-flash in `config/ops.php` wijst
    daarheen, ook voor de camera). Nooit uit `.pio\build` of een datummap.
  - **Een serverwijziging mag de ping nooit breken:** extra's in de ping (telemetrie,
    nieuwe velden) staan in try/catch en werken ook zonder hun migratie.
  - Het testtoestel hangt bij voorkeur aan een test-Clock Point, niet aan een klant
    (anders komen pings, metingen en camerafoto's van thuis bij die klant).
  - **Updates op afstand:** agent bouwt, test en vraagt de gebruiker te ondertekenen;
    goedkeuren en uitrollen doet alleen de superuser. Zie §17.

### Vóór commit
- `php artisan test` (relevante tests)
- `npm run check:locales:parity`
- `npm run check:architecture`
- Bij frontend-wijzigingen (`resources/css/**`, `resources/js/**`, views, Vite): **eerst** `npm run build`, gewijzigde `public/build/**` meecommitten.
- Raakt het `lang/**`: alle talen in pariteit + `fix:locales`/`check:locales`/`check:locales:parity` vóór commit.
- Geen test-artefacten committen (`tests/Avery_*.zip`, `_extract/`, `.env`, logs).
- Klantgerichte release note: §15. Een concept hoort in dezelfde commit; publiceren niet.

### Push (+ deploy door gebruiker)
- Na commit: **`git push origin main`**, tenzij de gebruiker expliciet vraagt om niet te pushen.
- Daarna deployt **de gebruiker** met `./pull-deploy.sh` op de server. Zonder die
  stap blijft productie op de oude code (ook bij productfiches / locales / config).
- Eerst deploy naar **test.winprox.app** (`~/deploy-test.sh`), testen, dan productie.
  Melding na push: “klaar om op test te deployen”. Zie `.cursor/rules/test-omgeving.mdc`.

---

## 11. AI-veiligheid

- Lees bestaande code vóór je hem wijzigt. Minimale diffs; geen grote rewrites zonder vraag.
- **Geen** repo-brede alignment- of “alles schoon”-runs (zie §13).
- Verwijder geen vertalingen/routes/CSS-classes zonder gebruik te checken.
- Bij twijfel: stop en vraag het exacte gewenste gedrag.
- Houd het **simpel**. Lees deze regels regelmatig.

---

## 12. Roadmap & toekomst (achtergrond — niet nu alles bouwen)

WinProx heeft een **lange-termijnrichting** (offline veld, PLG, AI, enterprise-integraties). Die staat
in **`WINPROX_DIRECTION.md`**. Houd die **in het achterhoofd** bij ontwerpkeuzes — bouw ze **niet**
proactief tenzij de taak dat expliciet vraagt.

**Lees `WINPROX_DIRECTION.md` wanneer je:**
- een nieuw datamodelveld, API-contract of veld-flow ontwerpt;
- twijfelt of iets “nu” of “later” hoort;
- V1-code porteert en wilt weten wat we bewust **niet** terugbrengen.

**Onthoud:**
- **Nu:** Facility-pariteit (`docs/FEATURES.md` + `WINPROX_FEATURES.md`).
- **Time + CIAO (aanwezigheid RSZ):** zie §4.5 — golf 1 schoonmaak mag als expliciete taak;
  golf 2 bouw pas na RSZ-specs (zelfde pijplijn). Geen parallelle CAW-rebuild “voor 2027”.
- **Handleiding-screenshots:** runbook `docs/MANUAL_SCREENSHOTS.md` — golden path =
  `.\scripts\capture-manual-local.ps1` (lokaal Windows), PNG's committen; server-capture op Plesk
  shared meestal niet haalbaar.
- **Fundament al in deze regels:** Actions, Events, API v1, webhooks, Policies, audit — dat *is* de
  voorbereiding op integraties; geen aparte “integration rewrite” later als je je aan §3 houdt.
- **Later (roadmap):** offline PWA, PLG-marketingtools, AI, Zapier/SAP/… — elk als **laag boven**
  dezelfde Actions, niet als vervanging van Livewire-logica of DB-hacks.
- **Twee UI-oppervlakken:** beheer (Livewire) vs veld/publiek (QR/worker). Veldlogica altijd in
  Actions — offline komt later via API, niet via Livewire-offline-hacks.

**Prioriteit bij conflict:** `WINPROX_RULES.md` > `docs/FEATURES.md` > `WINPROX_DIRECTION.md` > V1-code.

Roadmap-principes (QR first, worker first, mobile first, simplicity wins) **informeren** keuzes; ze
**overschrijven** geen pariteit- of magerheidsregels uit dit document.

---

## 10a. Productfiches (features + technisch) — up-to-date houden (hard)

Publieke + in-app documentatie voor prospects en IT:

| Fiche | Route | Bron |
|---|---|---|
| Features-overzicht | `/{locale}/docs/features` (+ `.md`) | `lang/*/product_docs.json` → `features` |
| Technische fiche | `/{locale}/docs/technical` (+ `.md`) | `lang/*/product_docs.json` → `technical` |
| API & Webhooks | `/{locale}/docs/api_webhooks` (+ `.md`) | `lang/*/product_docs.json` → `api_webhooks` |

**Links:** welcome-nav/footer · Handleidingen-hub (`/manual`) · sitemap via `MarketingSeo`.
Markdown voor AI-crawlers: zelfde paden met `.md` (`/{locale}/docs/features.md`, …) en `/llms-full.txt`.
Die URL's zijn sessieloos (geen `Set-Cookie`) zodat fetch-tools ze kunnen inlezen.

### Onderhoud (verplicht bij elke relevante wijziging)
Als je iets toevoegt of wijzigt dat de fiches raakt (nieuwe module/feature, hosting/GDPR/backup,
API/webhooks, authenticatie/rechten, spam-limieten, AI, plan-grenzen), dan **in dezelfde taak**:

1. Update **`lang/{nl,en,fr,de,es,it}/product_docs.json`** (alle talen in **pariteit**).
2. Zet **`PRODUCT_DOCS_LAST_UPDATED`** / default in `config/product_docs.php` op vandaag.
3. Houd de tekst in **mensentaal** (geen jargon zonder uitleg) en consistent met handleiding/FAQ/legal.
4. `npm run check:locales:parity` groen.

**Technische fiche (publiek, hard):** klanttekst voor IT — hosting, privacy, beschikbaarheid,
back-ups, rollen, algemene beveiliging, integraties. Geen tabel- of kolomnamen, routes,
klasse- of actienamen, exacte drempels, uitzonderingen per kanaal, of geldigheidsduren van
QR, PIN of cookies. Integratiedetail hoort op API & Webhooks en in `docs/api/`.
Loginlimieten: `docs/internal/beheerlogin.md`.

De oude print-HTML’s in `docs/*-klant.html` zijn **geen** bron van waarheid meer — alleen
eventueel als lokale print-referentie; de app/website-JSON is leidend.

---

## 13. Onderhoud na V2-alignment (hard voor AI & mensen)

De brede architectuur-alignment is **afgerond**. **Geen** repo-brede “alles nalopen”-runs meer —
die leveren kleine winst en grote diffs.

### 13.1 Wanneer wél opschonen
- **Nieuwe feature of bugfix** in een bestand → volg §3 meteen (Action, policy, test).
- **Bestaand bestand dat je toch wijzigt** → fix **alleen** regelovertredingen in dat bestand
  (geen refactor van buren).
- **CI/`check:architecture` faalt** → fix de gerapporteerde plek.

### 13.2 Bewuste uitzonderingen (geen “fix” nodig)
- **`app/Support/Portal/*`** (`WorkerDeviceSession`, `WorkerVerification`, `WorkerIconGuard`):
  cookie/sessie/request horen in de HTTP-laag; DB-mutaties via Actions.
- **E-mailtemplates** (`resources/views/emails/**`, `resources/views/mail/**`): inline styles zijn normaal.
- **Legacy inline `style=` in QR-portalen/settings/manual**: alleen wegwerken **als je dat scherm toch
  aanpast** — verplaats naar `wp-*` in `components.css`.
- **`is_superuser` in platform-blades** voor badges/labels: OK zolang autorisatie via **Policies**
  + `authorize()`/`@can` loopt (geen `isAdmin()` in views).

### 13.3 Definition of done (elke wijziging)
1. Business logic in **één Action** (expliciete tenant + actor).
2. Livewire/API **dun** → Form Request → `app(Action::class)->handle(...)`.
3. Autorisatie via **Policy** — geen losse rolchecks in Blade.
4. Waar zinvol: test + audit; 4 locales in pariteit bij `lang/**`-wijzigingen.
5. `npm run check:architecture` groen.
6. Klantgerichte release note beoordeeld (§15). Zichtbare impact → concept van vandaag.
   Geen schermwijziging → geen nota. Nooit publiceren in deze stap.

### 13.4 Automatische check
`npm run check:architecture` faalt bij:
- `Model::create/update/delete/save` of `DB::` in **Livewire**;
- `DB::` buiten **`app/Actions`**;
- `isAdmin()` in **Blade** (beheer-views; niet e-mail).

---

## 14. Uitgaande e-mail — opstellen & deliverability (hard)

Incident augustus 2026: Telenet (`552 … considered spam`) weigerde de QR-bevestigingsmail terwijl
andere WinProx-mails (zelfde Cloud86 SMTP, `info@winprox.app`) binnen de seconde aankwamen.
**Niet opnieuw uren zoeken naar “SMTP is traag/kapot”.**

### 14.1 Diagnose-volgorde
1. **Andere mail werkt?** → SMTP/Cloud86 is OK; dit is inhoud/headers van **deze** mailable.
2. **Bounce/DSN lezen** — `552 considered spam` = content-filter, geen mailbox-full.
3. **Juiste inbox?** Publieke bevestiging gaat naar het adres op het **formulier**, niet naar
   het account waarmee je het auditlog bekijkt.
4. **`email_unsubscribes`:** hard bounce (`source=undeliverable`) blokkeert nog steeds;
   marketing-uitschrijving mag transactionele bevestiging **niet** blokkeren
   (`X-WinProx-Transactional` + `BlockUnsubscribedEmailRecipients`).
5. Content-spam-bounces (Telenet e.d.) **niet** permanent als onbezorgbaar zetten
   (`MarkPromoCampaignEmailBouncedAction` / `PromoBounceKind::Spam`).

### 14.2 Golden path (kopieer een werkende mail)
Referentie die bij Telenet aankomt: **`NewQrIssueMail`** + `emails/issues/new-qr-body.blade.php`
(+ reserveringsbevestiging voor korte CTA-mails).

Verplicht bij nieuwe/gewijzigde uitgaande mail:
- Template: `emails.contact.winprox-template` (zelfde logo/footer als de rest).
- **Subject vast** — patroon `:tenant — …` of vaste WinProx-zin. **Geen** gebruikerssnippet
  (`— Test`, omschrijving) in het onderwerp.
- Body mag wel: locatie, melder, omschrijving, fototelling, geldigheid — **geen** remote
  `<img>` van issue-foto’s (alleen telling).
- CTA = **groene knop** (inline styles zoals `new-qr-body`), plus korte link-fallback.
- Publieke bevestigings-URL **kort en neutraal** (bv. `/melden/e/{token}`), geen
  `/…/bevestig-email/…` of andere phishing-achtige padnamen.
- **`List-Unsubscribe` + uitschrijffooter altijd** via `AppendEmailUnsubscribeFooterToMessage`
  — nodig voor deliverability. Header `X-WinProx-Transactional` slaat die footer **niet** over;
  die header dient enkel om marketing-opt-out transactionele bevestiging niet te laten blokkeren.
- **Uitzondering albumfoto's (`UnitAlbumPhotosMail`):** simpele HTML, foto's ingesloten,
  géén winprox-template, géén uitschrijffooter, géén `List-Unsubscribe`
  (`AppendEmailUnsubscribeFooterToMessage::SKIP_HEADER`). Telenet weigerde de fotomail mét
  die header als spam; een gewone mail van hetzelfde adres kwam wel aan (2026-11-12).
  Een afgemeld adres blijft geblokkeerd: geen `X-WinProx-Transactional`.
- Bevestigingsmails **synchroon** versturen (`Mail::send`), niet via de promo-queue/throttle
  (promo = 20 s; shared hosting `queue:work` is geen betrouwbare “binnen de seconde”).

### 14.3 Promo vs transactioneel
- **Promo:** Cloud86 `municipal_promo`, 20 s throttle, IMAP-bounces — zie §1 / `.cursor/rules/promo-mailer.mdc`.
- **Transactioneel** (QR-bevestiging, account-verify, reservering): zelfde default-mailer als
  staff/notificaties; markeer met `X-WinProx-Transactional: 1`.
- Geen Amazon SES opnieuw inbouwen.

---

## 15. Klantgerichte release notes (hard voor AI)

Na **elke afgeronde ontwikkelopdracht** beoordeel je of de eindgebruiker iets merkt:
een beheerder, medewerker, uitvoerder, of iemand op een meldpagina of de website.
De nota schrijf je **vanzelf**, in dezelfde taak. Niet wachten tot iemand erom vraagt.

Dit is **geen** productfiche (§10a), **geen** `docs/FEATURES.md` en **geen** pagina-hulp.
Die blijven apart. Klanten lezen de gepubliceerde nota’s op **Hulp → Nieuw**
(`/nieuw`). Bouw daar geen tweede scherm naast.

### 15.1 Wel of niet
Schrijf een punt alleen als alles hier waar is:

- De gebruiker ziet het, of een bestaande stap werkt merkbaar beter.
- Het is af en getest (lokaal; de checks van §9 en §10 zijn groen).
- Het hoort bij deze opdracht, niet bij werk dat nog openstaat.

Geen nota bij louter technische wijzigingen: refactor, test, stijl, vertaalbestanden,
interne documentatie, checks, of een herbouw zonder ander schermgedrag.

### 15.2 Hoe de tekst klinkt
Nederlands, zoals je het aan een beheerder zou zeggen. Kort, meestal één zin:
wat hij merkt of wat er beter werkt.

Wel: «Bij een uitvoerder zie je hoeveel documenten er zijn. Tik erop om ze bij het team te beheren.»
Niet: klassenaam, bestand, route, commit, of woorden als component, query, middleware.

Eén punt, één categorie. **Belangrijk** alleen als hij het moet weten of iets moet
doen, ook zonder dat hij erom vroeg. Anders Nieuw, Verbeterd of Opgelost.
Gerelateerde wijzigingen van dezelfde dag worden **één** zin, niet een lijst per commit.

### 15.3 Eén nota per dag
Map: `docs/release-notes/`. Dag = kalenderdag **Europe/Brussels**. Bestandsnaam
`YYYY-MM-DD.md`. Nooit een tweede nota op dezelfde dag.

```markdown
# 17 november 2026

Status: concept

## Nieuw

- …

## Verbeterd

- …
```

Categorieën, in deze volgorde, lege categorie weglaten: **Nieuw**, **Verbeterd**,
**Opgelost**, **Belangrijk**.

Zolang het bestand `Status: concept` heeft, voeg je nieuwe zichtbare punten van
die dag eraan toe. Werk van vandaag hoort bij de nota van **vandaag**, ook als die al
gepubliceerd is: noteer het dan als concept in `draft/` met **dezelfde datum**. Zodra de
gebruiker bevestigt dat dat werk op productie staat, voeg je de punten toe aan de
gepubliceerde nota van die dag (zelfde categorieën, gerelateerde punten in één zin) en
verwijder je het concept. Wijzigingen niet tot morgen verzwijgen. Een nota met een datum
**na vandaag** publiceer je nooit.

### 15.4 Publiceren pas na productie
`git push` is niet live. De gebruiker deployt zelf (`./pull-deploy.sh`, §10).

- Concept blijft in `docs/release-notes/draft/`. Dat bestand mag mee in de commit.
  Het verschijnt **niet** op Hulp → Nieuw.
- Publiceren = het bestand verplaatsen naar `docs/release-notes/published/` en
  de statusregel zetten op `Status: gepubliceerd`. Daarna toont de pagina het,
  nieuwste dag bovenaan, onder Nieuw, Verbeterd, Opgelost en Belangrijk.
  Alleen nota’s van de laatste week (vandaag en de zes dagen ervoor). Oudere
  dagen blijven in `published/` staan, maar verschijnen niet op de pagina.
- Dat doe je **alleen** nadat de gebruiker bevestigt dat díe wijzigingen op
  productie staan. Niet na de push, niet aan het eind van de dag, niet per mail,
  en niet door de tekst in de productfiches of de website te zetten.
- De agent deployt niet zelf en vraagt niet om te publiceren.
- Op het beginscherm staat de kaart **Wat is er nieuw?** zolang de nieuwste
  gepubliceerde nota hooguit een week oud is en deze gebruiker de pagina nog
  niet opende. Openen haalt de kaart weg. Een nieuwere nota toont ze opnieuw.

---

## 16. Foutafhandeling & logging (hard)

- **Productie-`.env`** (zet alleen de gebruiker, nooit via code of `pull-deploy.sh`):
  `APP_ENV=production`, `APP_DEBUG=false`, `LOG_STACK=daily`, `LOG_LEVEL=warning`,
  `LOG_DAILY_DAYS=14`, daarna `php artisan config:cache`.
- **Foutreferentie:** elke gelogde fout krijgt `WP-XXXXXX` (willekeurig, geen teller of
  tabel) via `$exceptions->context()` in `bootstrap/app.php` (`ErrorReference`). De
  500/503-pagina, de Livewire-foutpopup en het API-500-antwoord tonen dezelfde code als het
  log. 401/403/404/419/429 worden niet gelogd en krijgen dus geen referentie.
- **Logcontext:** referentie, tenant-ID, `userId`, methode, URL zonder querystring
  (token/hash-parameters gemaskeerd), Livewire-component; plus class, melding en stack
  trace. Tenant en URL alleen bij een HTTP-request, niet in queue/cron. **Nooit**
  formulierinhoud, headers, cookies, sessie, wachtwoorden of tokens aan de context toevoegen.
- **Nooit `$e->getMessage()` aan een gebruiker tonen** voor een onverwachte fout. Een Action
  gooit een **code** (bv. `qr_link_already_linked`); de UI vertaalt die naar een sleutel,
  onbekend → algemene vertaalde melding. Een opgevangen `\Throwable` → `report($e)` plus
  algemene vertaalde melding. Bewuste uitzonderingen: API-422-foutcodes voor integraties en
  de promo-bouncemelding voor de superuser.
- **Privacy & retentie:** applicatielogs max. **14 dagen**. SQL-fouten kunnen
  persoonsgegevens bevatten (ingevulde waarden); logs zijn alleen voor serverbeheer
  (`storage/logs`, buiten de webroot). Zie `docs/legal/data-retention-policy.md`.
  In productie zet `AppServiceProvider` `zend.exception_ignore_args` aan (web én CLI), zodat
  stack traces geen argumentwaarden zoals wachtwoorden bevatten.
- **Foutmail:** op productie mailt `SendErrorAlertAction` elke gelogde fout naar
  `WINPROX_ERROR_ALERT_EMAIL` (standaard info@winprox.app; leeg = uit): referentie,
  foutmelding, bestand:regel, URL, tenant, gebruiker. Max. 1 mail per fouttype per uur
  (met het aantal herhalingen) en 10 per uur in totaal; teller in de `file`-cache, zodat een
  databasefout de mail niet tegenhoudt. Op het web vertrekt de mail na het antwoord. Een
  mislukte mail wordt alleen als waarschuwing gelogd (geen nieuwe foutmail). Geen stack trace
  in de mail; die blijft in het log.
- Geen externe of betaalde monitoringdienst zonder kostenmelding (`disclose-costs.mdc`).

---

## 17. Prikklok-updates op afstand (hard voor AI)

**Alleen nog toestellen met OTA (beslist 14 december 2026, hard).** Elk toestel van WinProx
bij een klant is op afstand bij te werken via dit pad: prikklok (D1, D1S), camera en elk
toekomstig toestel. Ondertekend, met terugkeer naar de vorige versie, goedgekeurd door de
superuser. Firmware zonder OTA gaat niet meer naar een klant. Een nieuw toesteltype krijgt
OTA vóór de eerste levering. USB-flashen dient alleen nog voor de eerste installatie, de
overstap naar een indeling met OTA en herstel van een toestel dat niet meer start.
De camera (XIAO) heeft nog geen OTA: die wordt gebouwd (december 2026). Tot dan geen nieuwe
camerafirmware naar klanten, behalve de eerste versie met OTA.

Nieuwe prikklokversies komen vanzelf klaar te staan. **Alleen de superuser keurt goed.**
Zie ook `AGENTS.md` en `docs/ota.md` in winprox-clock.

**De agent mag:**
1. bouwen (zonder `src/secrets.h`), back-up in `flash/<toestel>/<datum>-<commit>/`, committen en pushen.
   Back-up van wat nu op het toestel staat = de flashmap van die versie in `flash/`: vóór een flash
   alleen nakijken dat die bestaat en gepusht is. Het toestel niet via USB uitlezen, behalve als er
   iets onbekends op staat, en dan eerst de gebruiker vragen;
2. de toesteltest draaien op het testtoestel (`scripts\toesteltest.py --flash …`);
3. `laatst-goed` bijwerken, **alleen** bij **GROEN n/n** (resultaat in de commitboodschap);
4. daarna de gebruiker vragen **één** opdracht te typen:
   `python scripts\sign_release.py d1s --upload`. Die vraagt het **wachtwoord** van de sleutel,
   toont de veranderingstekst, tekent alles en laadt de versie op. Ze staat dan in WinProx als
   **Wacht op goedkeuring**.

**De agent mag nooit:**
- een versie goedkeuren of afwijzen, een tijdstip kiezen of een uitrol starten;
- de noodrem **Alle updates stoppen** lossen;
- een klanttoestel flashen (ook niet via USB of Ops);
- de privésleutel, het wachtwoord of de uploadsleutel in git, chat, log, commit of
  testuitvoer zetten. De uploadsleutel staat alleen in
  `C:\werkmap\winprox-signing\upload_token.txt` (buiten git).

**Elke versie** heeft een tekst **"Wat is er veranderd"** in mensentaal, in de stijl van de
release notes (§15.2): voor een beheerder zonder technische kennis, kort, geen codes,
bestandsnamen of vaktaal. De tekst wordt mee ondertekend (`veranderingen_sig`); de server
weigert een versie zonder geldige tekst. Ondertekenen kan **alleen uit `laatst-goed`** met
**GROEN n/n** in `LEESMIJ.txt`.

**Verloop op de server (Toestellen › Updates op afstand):**
- Opladen via `POST /api/v1/platform/firmware-releases` met de uploadsleutel (alleen
  `firmware:upload`; de superuser maakt of trekt ze in op Toestellen, ze wordt één keer
  getoond). Zelfde controles als het formulier. Status: wacht op goedkeuring / goedgekeurd /
  afgewezen (met reden).
- Na het opladen: melding bovenaan Tenants en Platform-dashboard + e-mail aan alle superusers.
- Goedkeuren = één klik met **Vannacht** (standaard, 02:00–05:00), **Op een tijdstip**
  (Europe/Brussels) of **Onmiddellijk**. Fase 1 = prikklokken met het vinkje **Testtoestel**;
  pas als die allemaal gezond terug zijn volgt fase 2: klanten in groepjes (grootte instelbaar),
  één groep per nacht of venster; bij Onmiddellijk eerst ~10 minuten wachten, daarna om de paar
  minuten een groep.
- Automatische stop bij een slecht beeld, noodrem en terug naar de vorige versie blijven.
  Een automatische stop geeft een melding en een e-mail aan alle superusers.
- Een prikklok kan een eigen tijdvenster krijgen (geen stroom 's nachts).
