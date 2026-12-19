# WinProx — Functionele specificatie (Facility-pariteit)

Levende specificatie, opgebouwd door het menu **top‑down** te doorlopen met de gebruiker.
Doel: dezelfde functionaliteit als de oude WinProx Facility, **schoon herschreven**, in de
minimale WinProx-stijlen (Modern default, Standaard, Donker — kleuren NIET uit de oude app
overnemen — zie `WINPROX_RULES.md`).

Per scherm: doel · weergave · acties · data · rollen · device · bijzonderheden.

> **Hergebruik-principe:** oude code uit `winprox_old` mag (en moet, om niet alles opnieuw uit te
> vinden) als basis dienen, **maar moet voldoen aan de WinProx V2-regels** (`WINPROX_RULES.md` +
> `.cursor/rules/*`): token-CSS/`wp-*`, thin Livewire → Actions, Form Requests, 4 locales met
> pariteit, case-sensitive paden, foto-golden-path, géén blur op beheer. **Regels regelmatig
> herlezen** vóór en tijdens het bouwen.

> **Moderatie/blur (hard):** Het bluren van foto's én tekst geldt **uitsluitend op de publieke
> QR-pagina's** (na scan), om compromitterende inhoud vóór goedkeuring te verbergen. De
> **beheerschermen** (dashboard, meldingen, taken, …) zijn alleen voor **beheerders en
> medewerkers** en tonen alles **onverkort** — zij moeten de inhoud juist kunnen beoordelen en
> goedkeuren. Dus: **geen blur op desktop/beheer**.

**Beheer als venster (desktop):** in de zijbalk, onderaan, **Zet op het bureaublad**.
Chrome of Edge installeert het beheer als eigen venster (geen adresbalk) en kan een
snelkoppeling op het bureaublad of in het startmenu zetten. Het venster is te maximaliseren.
Geen App Store. De prikklok-app op de gsm blijft een aparte installatie; een scan opent die,
niet het beheervenster. In Firefox blijft de knop verborgen: die browser installeert geen
bureaubladvenster. In Safari blijft de knop ook verborgen: Apple laat de installatie niet
vanuit de pagina starten. Op een Mac zet de beheerder het zelf via **Bestand → Zet in Dock**.
Op iPhone of iPad gaat een beginscherm-icoon via **Deel**, niet via deze knop.
In dat bureaubladvenster, en alleen daar, staat op de plek van Home: terug, verder,
vernieuwen en home. Op de gsm en in de gewone browser blijft Home staan.

**Inhoudsbreedte (breed scherm).** Op een breed scherm sleept de gebruiker de rechterrand van de
inhoud (greep met twee driehoekjes, verticaal in het midden) om de inhoud smaller of breder te maken.
De breedte blijft in de browser bewaard (`localStorage` `wp_content_width`). De assistent blijft
naast die rand. Hoger of lager slepen bestaat niet meer.

**Klok in de paginakop.** Rechts bij de titel staat op elk beheerscherm één flipklok
(`x-wp-flip-clock` in `wp-page-head-title`), verticaal in het midden, ook naast een knop. Eén klok
per scherm.

**Talen (gesplitst).** Beheer, website en automatische inhoudsvertaling (Ollama):
`nl`, `en`, `fr`, `de`, `es`, `it` (`locales.supported`). Het uitvoerdersportaal
(Clock Point en QR) gebruikt die zes plus `pt` (PO), `ro` (RO) en `pl` (PL),
in die volgorde onderaan de keuzelijst. Meer portaal-talen kunnen later bijkomen
zonder de zes uit te breiden. Extra portaal-talen vertalen alleen de schermteksten
en de hulp (`lang/{code}/`: minstens `portal.json`, de portaal-sleutels van
`time.json` en de portaalpagina’s in `page-help.json`). Geen Ollama-slots, en ze
verschijnen niet in beheer of op de website. Onder **Instellingen → Je organisatie** staat **Vertalingen aan**, standaard uit. Uit: geen vertaalslots (Ollama blijft met rust). Aan: namen en teksten gaan weer de vertaalpijplijn in, ook wat er al stond. Publiek: `product_docs` (features +
technische fiche), FAQ-item `languages`, handleiding (internetportaal + pagina-hulp).

Menu-volgorde (sidebar, accordion): Home · **Werk** (Meldingen, Taken,
Inspectierondes, Checklists, Unit checks, Werkbezoeken, Kalender,
Reserveringen, Unitmetingen) · **Plaatsen** (Categorieën, Locaties, Units tenant-breed) · **Personen** (Backoffice = Beheerder/Medewerker;
Teams = Uitvoerder/Teamleader) · **Time** (module) · **Automatisering** (IoT Connect
Corporate — groep alleen als minstens één module aan staat) ·
**Organisatie** (Instellingen, API, Abonnement) · **Hulp** (FAQ, Handleiding, Juridisch,
Contact).

**Werkmenu instellingen** (Organisatie → Instellingen, admin): **Meldingen & taken is de
hoofdschakelaar** van het Werk-menu — uit = alle andere Werk-items (Inspectierondes, Checklists,
Unit checks, Kalender, Reserveringen, Unitmetingen) vallen mee weg en worden in het
instellingenblok verborgen; opgeslagen vlaggen blijven bewaard en herstellen mee bij het
terug aanzetten. Per tenant Kalender, Reserveringen,
Inspectierondes en Unitmetingen in/uit in de sidebar; uit = geen backoffice-routes (403).
Bestaande unit/categorie-vlaggen op het QR-portaal blijven werken (grandfather); nieuw
inschakelen op units/categorieën kan niet zolang het werkmenu-item uit staat. Inspectierondes
uit heeft geen invloed op unit checks. Unit checks staan in de sidebar pas als er
minstens één check is; Werkbezoeken pas bij GPS-werkbezoeken én minstens één bezoek.
De Unit-checks-pil op de Units-lijst valt weg zolang het werkmenu-item uit staat.
Een starttemplate toont de keuze in preview en op
**Starttemplate aangemaakt**; verwijderen van het template zet het werkmenu niet terug.

**Foutafhandeling (productie).** Bij een onverwachte serverfout toont WinProx de eigen
foutpagina in de taal van de gebruiker, met een korte referentie `WP-XXXXXX` en de vraag die
door te geven aan de beheerder of WinProx. Bij een klik in een scherm (Livewire) verschijnt
die pagina in de foutpopup; de API antwoordt `{"message":"Server error.","reference":"WP-…"}`.
Dezelfde referentie staat in het serverlog, met tenant, gebruiker, methode, URL (zonder
querystring) en stack trace. 401/403/404/419/429 tonen een vertaalde uitleg zonder
referentie (die worden niet gelogd). Technische foutteksten (SQL, Engelse meldingen) komen
nooit op het scherm: QR koppelen (portaal en QR Connect), contactberichten en de CSV-import
en het terugdraaien ervan tonen een vertaalde melding en loggen de fout. Logs: één bestand
per dag, max. 14 dagen bewaard; SQL-fouten kunnen persoonsgegevens bevatten. Op productie
krijgt WinProx (info@winprox.app, `WINPROX_ERROR_ALERT_EMAIL`) meteen een mail per gelogde
fout met referentie, foutmelding, bestand:regel, URL, tenant en gebruiker; max. 1 mail per
fouttype per uur (met het aantal herhalingen) en 10 per uur in totaal. Zie
`WINPROX_RULES.md` §16.

---

## 1. Dashboard

**Doel:** eerste scherm na login; overzicht van locaties, units, meldingen en taken.

**Intent-hub (“Wat wil je doen?”)** — bovenaan, vóór de KPI’s:
- Begroeting via dezelfde **`x-wp-page-head-title`** als de Dashboard-kop (zelfde lettergrootte/glass).
- Snelkoppelingen als **`.wp-kpi`-tegels** (zelfde raster/icoon-eerst als de overzicht-KPI’s; geen aparte tegel-component):
  - Volgorde (4 kolommen): **Nieuwe dagtaak** (favorieten) → **Nieuwe dagtaak** (planmodal) → **Locatie** → **Uitvoerder toevoegen** / **Wie werkt waar vandaag?** → **Welke taken vandaag?** → **Uurrooster** → **Overuren bekijken** → **Overurencorrectie** → **Uitvoerders bekijken** (onder uitvoerder toevoegen)
  - **Nieuwe dagtaak** (favorieten, oranje ster) → Inspectierondes gefilterd op favorieten (`favorite_rounds`)
  - **Nieuwe dagtaak** → Inspectierondes-planmodal (`round_create`)
  - **Locatie toevoegen** → Locaties + create-modal
  - **Uitvoerder toevoegen** → Personen → Teams + worker-modal
  - **Uitvoerders bekijken** → Personen → Uitvoerders (`/workers`)
  - **Wie werkt waar vandaag?** → Time → Aanwezigheid (alleen met Time-module)
  - **Manueel inklokken** → venster op het dashboard om iemand in te klokken die zelf niet kon (admin of medewerker, Time aan; niet op Checkmate)
  - **Welke taken vandaag?** → Kalender dagweergave (taken van vandaag); alleen als kalender in het werkmenu aan staat (geen briefing-fallback)
  - **Uurrooster bekijken** → Time → Planning (alleen met Time-module; rooster-icoon, geen kalender)
  - **Overuren bekijken** → Time → Overuren (wie uren mag bekijken, uurrooster aan; niet op Checkmate)
  - **Overurencorrectie** → Time → Overuren met de popup Overurencorrectie open (`?correction=1`; admin of medewerker, uurrooster aan; niet op Checkmate)
  - **GSM vrijgeven** → popup (`ReleasePhones`): zoek een uitvoerder die je mag beheren en geef in één klik gsm, pincode en passkey vrij
  - Volle titel/omschrijving op intent-tegels (geen ellipsis-afkorting); uitleg klein, titel normaal
  - Volgorde per gebruiker: een tik opent de tegel. Vasthouden tilt hem los (schaduw) en hij volgt de aanwijzer; een leeg vak toont waar hij neerkomt. Die volgorde blijft bewaard. Een nieuwe tegel komt achteraan tot u hem verplaatst. Zolang er nog niet verschoven is, staat vooraan een tijdelijke tegel met een handje in het icoonkader. Die tegel pulseert zacht, legt het uit en verdwijnt na de eerste keer. **Wat is er nieuw?** blijft de eerste tegel en schuift niet mee. Een vast kader **Weggezette kaders** blijft in het raster, ook leeg, altijd rechts in de laatste rij. Een snelkoppeling erop loslaten zet die weg voor die persoon. Een tik toont ze; vasthouden en loslaten op het raster zet er een terug. Het kader zelf, de hint en **Wat is er nieuw?** gaan er niet in.
- Tegels volgen rechten/werkmenu; icoontinten via bestaande KPI-tokens.
- **Ontgrendelen** (KPI-kaart, alleen als er iemand geblokkeerd is): één naam → ontgrendelen met bevestiging; meerdere → lijst (`UnlockWorkers`). Zie Personen → Teams (Ontgrendelen).
- **Nieuwe foto's in het fotoalbum** (KPI-kaart): aantal albumfoto's sinds het laatste bezoek van deze gebruiker aan het fotoalbum; klik opent het fotoalbum.
- **Looncode ontbreekt** (KPI-kaart): afwezigheidsdagen zonder looncode → Time → Alarmen, type Code ontbreekt.
- **Wat is er nieuw?**: eerste tegel zolang de nieuwste gepubliceerde nota hooguit een week oud is
  en deze gebruiker Hulp → Nieuw nog niet opende. Een klik opent die pagina en haalt de tegel weg.
  Een nieuwere nota toont de tegel opnieuw, opnieuw voor een week.
  Hulp → Nieuw toont alleen diezelfde week: vandaag en de zes dagen ervoor.
- Extra ruimte tussen intent-sectie en **Dashboard**-kop; daaronder KPI’s, recente meldingen, briefing en starttemplate.
- **Toestel toevoegen** (beheerder of medewerker, niet Checkmate, niet zolang de startstappen het dashboard blokkeren): dezelfde tegel als de andere, meteen na **Uitvoerders bekijken**. Een medewerker ziet alleen de locaties uit haar lijst; zonder lijst gelden alle locaties, zoals op Locaties. Popup: type **prikklok**, **lokaalscherm** of **camera** → eerst de locatie, dan het Clock Point of de unit van die locatie. Een locatie zonder Clock Point staat ook in de lijst; bij de code wordt dat Clock Point aangemaakt, met de naam van de locatie. Daarna de bestaande koppelcode → het toestel vraagt om te koppelen → bevestigen of weigeren in hetzelfde venster. Geen nieuwe koppeling; de bestaande issue/confirm-actions. De pagina’s Scherm en Camera blijven voor de beheerder.

**Starttemplate (optioneel, nieuwe organisaties)**
- Op het dashboard zolang er nog geen teams/categorieën/units zijn: **welkomkaart**
  met intent **Waar werkt je team?** → **Eigen sites** · **Bij klanten** · **Fleet**
  (+ zelf beginnen). Bij **Bij klanten** follow-up: **Checkmate** (aanwezigheid/RSZ)
  of **Facility** (`on_site`, met grootte 1–5 / 6–20 / 21+). Eigen sites / fleet zetten
  `customers_on_location` uit; Checkmate / Facility-bij-klanten zetten die aan.
  Preview van teams/categorieën/locatie/units (of Checkmate-demo klanten). Knop
  **Voorbeeldomgeving maken**. Een bestaande locatie zonder units wordt bij het laden
  van het template vervangen.
- Na aanmaken: kaart **Je omgeving is klaar** met een korte uitleg, knop **Bekijk mijn omgeving** en optioneel **Verwijder starttemplate**. De kaart verdwijnt automatisch na 7 dagen (of eerder via **Sluiten**).
- Stelt een beperkt **werkmenu** in (sidebar): meldingen en taken centraal; extra’s (reserveringen, unitmetingen, …) later zelf aanzetten via **Organisatie → Instellingen → Werkmenu instellingen**. Kleine ploegen bij klanten: één team, extra-werkmenu uit.
- Namen van teams/categorieën/locatie/units worden in **alle talen** in de DB gezet. Hernoemen blijft altijd mogelijk. Zodra er meldingen zijn, kunnen units alleen nog **gedeactiveerd** worden; het template blijft dan bestaan.

**Header**
- Titel "Dashboard" + subtitel over open meldingen, taken en aanwezigheid.
- Knop **"Briefing afdrukken"** → printbare briefing met **alle taken die de teams vandaag
  moeten afhandelen** (dagoverzicht per team).
- **Proefperiode-capsule**: "Proefperiode nog X dagen." (zie §Abonnement).

**KPI-kaarten** (neutraal/minimaal, emerald enkel als subtiel accent) — **klikbaar** (elke tegel
linkt naar zijn lijst). Een vast kader **Weggezette kaders** staat in dat raster, altijd rechts in de laatste rij. Een telling erop loslaten zet die weg voor die persoon. Een tik toont ze; vasthouden en loslaten op het raster zet er een terug op zijn gewone plek. Loslaten naast het kader verplaatst een telling niet. De snelkoppelingen bovenaan gaan daar niet in, en een telling gaat niet in het kader bovenaan. Sense-aandacht blijft buiten die container. Hulp, handleiding, FAQ en de assistent beschrijven dezelfde twee kaders.
- Nieuwe meldingen — aantal nieuw/open → meldingen (status=nieuw). **Alert-accent** als > 0.
- Open taken — "In uitvoering" → taken (open/in uitvoering).
- Nu aanwezig — open shifts zonder pauze → Time-aanwezigheid (Time-module; inbegrepen in elke WinProx-formule).
- **Conditioneel** (alleen tonen als telling **> 0** — geen vaste nullen / geen lege grid-gaten):
  - Te beoordelen — QR-wachtlijst → meldingen
  - Time-aandacht — open shifts met uitzondering (ook inklokken tijdens verlof, recup, ziekte of feestdag), of evacuatielijst-raadpleging vandaag → Time-alarmen
  - Nieuwe uitvoerder — aangemaakt door een teamleader (alleen naam), tot beheer die persoon
    opslaat of deactiveert → Personen → Uitvoerders, gefilterd op te controleren.
  - Aanvragen — open verlof-/recup-/ziek-/Andere-aanvragen, geteld per soort (bijv. 1 Verlof, 1 Ziek, 1 Andere) → Time → Aanvragen (Time-module).
    Features-fiche, FAQ en handleiding beschrijven dezelfde flow.
  - IoT-alarmen — open IoT-meldingen → IoT Connect (alleen bij IoT-module)

**Recente meldingen** (kaart met lijst)
- "Laatste activiteit door melders of team", met nadruk op **nieuwe** meldingen; laatste **5**.
- Rij: omschrijving · locatie — unit · adres · datum/tijd + "gemeld door {naam}" · status-pill ·
  **Melder bevestigd** als de QR-melder de e-maillink heeft bevestigd.
- **Net-aangemaakte melding** krijgt kort een highlight-accent in de lijst.
- Lege staat: nette "nog geen meldingen"-tekst (géén onboarding-CTA-blok uit V1).
- Knop **"Meldingen openen"** → meldingenlijst.

**Zwevende elementen**
- **WinProx-logo** staat in de **sidebar** (niet zwevend rechtsboven).
- **WinProx-assistent** zweeft rechtsonder (chat), in het beheer en op het Clock Point-portaal:
  - Gebruiker stelt een vraag.
  - Staat het antwoord in de DB → toon antwoord.
  - Na elk antwoord kan de gebruiker **zelf** doorsturen naar helpdesk (ook als er wél een
    antwoord kwam); pas dan opslaan in doorgestuurde-vragen (superuser-overzicht).
  - Assistent is **gekoppeld aan de FAQ & kennisbank**.
  - **NL-UI (alleen beheer):** onderschrift toont ook de hulplijn (+32 451 09 58 72, plain text); andere talen niet. Op Clock Point staat die regel niet.

**Device:** computer of tablet. Een smartphone krijgt op `/login` en in het beheer geen formulier en geen schermen: een korte uitleg om een computer of tablet te gebruiken. Een tablet (ook iPad) mag wel. Wachtwoord herstellen en e-mail bevestigen blijven op de gsm werken. Clock Point, unit-QR en de website blijven op de gsm.

**Aanmelden (beheer):** wachtwoord minstens 12 tekens en niet voorkomend in bekende lekken (Have I Been Pwned; bij een onbereikbare dienst mag het wachtwoord toch gezet worden). Bestaande kortere wachtwoorden blijven geldig tot ze gewijzigd worden. Sessie: 2 uur inactiviteit én uiterlijk 12 uur. De beheerder zet aanmelden met Windows Hello of Touch ID (passkeys) aan of uit onder Instellingen → Je organisatie. Het beginscherm stelt het voor zolang er nog niet gekozen is; wie eerder Nee koos bij de oude telefoonvraag, krijgt de vraag opnieuw. Aan: na een aanmelding met wachtwoord of Microsoft vraagt het beginscherm of dit toestel een passkey krijgt (Ja / Later / Niet op dit toestel; Niet op dit toestel wordt in een cookie onthouden, aangeraden op een gedeelde Windows-account). Eén passkey per toestel, meerdere per persoon. Op het loginscherm staan de knop Aanmelden met passkey en het voorstel in het e-mailveld alleen op een toestel dat al een passkey heeft (cookie, gezet bij registreren of aanmelden met passkey). Zo opent Windows nooit het venster met alleen telefoon of USB-sleutel. Meldt Windows bij Ja dat dit toestel al een passkey van die persoon heeft (cookie verloren), dan onthoudt WinProx het toestel weer. De browser krijgt de hint om de passkey van dit toestel te verkiezen. Boven Ja, Dit toestel toevoegen en Aanmelden met passkey staat een ballon (bij muis erop en zolang Windows vraagt) die zegt wat het Windows-venster vraagt: Doorgaan (Continue), dan vinger, gezicht of pincode. Een passkey toevoegen kan alleen binnen 10 minuten na een aanmelding met wachtwoord of Microsoft, niet na een aanmelding met een passkey. Instellingen → Mijn passkeys: lijst, verwijderen en Dit toestel toevoegen. Een beheerder trekt de passkey van een collega in via Teams → collega; een medewerker kan dat niet. Een gedeactiveerde gebruiker krijgt dezelfde melding als bij een fout wachtwoord. Elke mislukte passkey-poging van een bekende sleutel telt mee voor de vergrendeling op dat e-mailadres; onbekende sleutels hebben een eigen teller per IP (20 per 15 minuten). Staat de organisatie op uit, dan weigert de passkey ook na een geldige controle. Auditlog: `auth.passkey_login` (naast `auth.login`), `auth.passkey_registered`, `auth.passkey_revoked`. De passkey hoort aan het app-domein (`winprox.app`), niet aan `.be` of `.nl`. Aanmelden met de telefoon via QR bestaat niet meer.

**Aanmeldkaart (alleen beheerder, alleen als er iets is, laatste 24 uur):** aanmelding binnen het uurvenster uit de instellingen (standaard uit, blokkeert niet), vergrendeling na te veel mislukte pogingen, nieuwe passkey, meerdere nieuwe aanmeldingen van dezelfde persoon binnen 15 minuten. Geen land- of IP-alarm.

**Nieuw t.o.v. huidige bouw (backlog):** Briefing-print (taken van vandaag per team),
WinProx-assistent (DB-Q&A + doorgestuurde-vragen-tabel + FAQ-koppeling),
klikbare KPI-tegels + alert-state, highlight net-aangemaakte melding, proefperiode-capsule.

**NIET overnemen uit V1-dashboard:** `facility-setup-panel` (onboarding-checklist), contractor-
panelen ("offerte-documenten" + "wacht op aannemers-reacties"), onboarding-banners,
proefperiode-battery-widget als losse kaart (wij houden de compacte capsule + dezelfde 5 PNG's), zwevend WinProx-logo rechtsboven,
`SectorCapabilities`/`SectorUiCopy`/
`appMarketingFlow`, alle sector-/property-conditionals. Property → **Location** in copy en data.

---

## 2. Plaatsen (Categorieën, Locaties, Units)

**Doel:** beheer van **categorieën**, **locaties** en de **units** daaronder (machines, installaties, zones).
Drie submenu’s onder Plaatsen: **Categorieën** (alleen categorieën) · **Locaties** (alleen locaties) · **Units** (tenant-breed).
Locatie-lijst → klik op een locatie → **locatie-/unit-detailscherm**.
**Units** (tenant-breed): zonder categorieën → **Naar Categorieën**. Met categorieën zonder locaties → locatie-onboarding (**Locaties beheren**). Met locatie zonder units → unit-onboarding (**Units toevoegen**, naar de locatie).

### 2.0 Categorieën
- Header: titel "Categorieën" + **"Categorie toevoegen"**.
- Lijst van categorieën (naam, bewerken, verwijderen). Geen locaties op dit scherm.
- Superuser **support view**: categorie **bekijken** (alleen-lezen popup); geen toevoegen, opslaan of verwijderen.
- **Alleen de beheerder** voegt categorieën toe, bewerkt ze (naam, vertaling, portaal-vinkjes, teams) en verwijdert ze (`CategoryPolicy`). Een medewerker ziet de lijst en opent een categorie met **Bekijken** (alleen-lezen popup). Op Teams kan een medewerker een team bewerken, maar de categorie-vinkjes staan uit (`InternalTeamPolicy::syncCategories`); de bestaande koppeling blijft.
- Lege staat: onboarding-kaart (één team mag aan alle categorieën) + pulserende **Categorie toevoegen**.
- Modal: naam, teams, **positie van de unit laten doorgeven via QR** (`allow_gps_location`; vult de GPS-geschiedenis van de unit, los van GPS bij het klokken), reserveerbaar, unit checks, contactgegevens verplicht, e-mailbevestiging verplicht, vroegere meldingen (standaard aan; uitzetten verbergt de meldingenlijst op de unit-QR).
- **Portaal-vinkjes** (checks, reserveringen, contact, e-mailbevestiging, metingen) gelden primair op **categorie**. Units **erven** bij categoriekeuze; bij categorie-wijziging krijgen units die nog de vorige categorie-defaults hadden automatisch de nieuwe waarden. Per-unit afwijkingen in uitklap **Geavanceerde portaal-opties** op unit bewerken.

### 2.1 Locatie-lijst
- Header: titel "Locaties" + subtitel "Beheer je locaties. Klik op een locatie om units te beheren."
- Knop **"+ Nieuwe locatie toevoegen"** → modal (§2.2).
- **Locaties importeren** (CSV/Excel, zelfde plan als units-import): kolommen
  `name`, `street`, `house_number`, `postal_code`, `city`, `country_code`, `notes`,
  `contractual_relationship_reference`, `latitude`, `longitude`. Per rij: **naam** óf
  volledig adres (straat + postcode + plaats). Voorbeeld-CSV/xlsx + **recente imports**
  (30 dagen) met **Import terugdraaien** (alleen locaties zonder *echte* units/meldingen/
  documenten/mededelingen/ESG-metingen/werkbezoeken — een onaangeroerde
  **Hele locatie**-unit mag mee).
  Elke nieuwe/geïmporteerde locatie krijgt automatisch één site-unit **Hele locatie**
  (`is_site_unit`, unit checks aan) zodat QR/unit checks/rondestops meteen kunnen.
  Knop **Hele locatie-units toevoegen** voor bestaande lege locaties (bulk).
- **Zoek-kaart**: zoekveld "Zoek op locatie, plaats, postcode of straat" (zoekt op naam,
  plaats, postcode én straat). Hint "Klik op een locatie om te beheren". Checkbox
  **"Toon ook inactieve locaties"** (standaard verbergt inactieve).
- Locatie zonder units: unit-onboarding (**Units toevoegen**) boven de lijst, knop naar de locatie
  (zeldzaam na auto site-unit; knop bulk hierboven dekt import-legacy).
- **Lijst-rij** per locatie: naam · badge **"{n} units"** · adres (straat nr, postcode plaats).
  Klik op de rij → locatie-detail (§2.3). Rechts knop **"Deactiveren"** (soft-delete/inactief
  zetten, niet hard verwijderen).

### 2.2 Modal "Nieuwe locatie toevoegen" / "Locatie bewerken"
Velden:
- **Locatienaam** (optioneel)
- **Straat** + **Huisnummer**
- **Postcode** + **Plaats**
- **ISO-landcode** (geldige tweeletterige landcode, bv. BE)
- **Interne notities** (textarea)

Acties: **Annuleren** / **Locatie opslaan**. Validatie via Form Request; logica in een Action.

### 2.3 Locatie-/unit-detailscherm
- Header: locatienaam + **"Briefing afdrukken"** + **vorige/volgende**-navigatie (‹ ›) om snel
  tussen locaties te bladeren. Subtitel "Overzicht van locatie en units".
- Kaart **"Gegevens van de locatie"**: adres + knoppen **"Locatie bewerken"**,
  **"Deactiveren"**, **"QR-code locatie (algemeen)"** (algemene locatie-QR, los van unit-QR's).
- Kaart **"Units"** met badge **"{n} Totaal"** + "Beheer units gekoppeld aan deze locatie."
  Knoppen:
  - **"QR-stickerblad downloaden"** → **MS Word (.docx)** met **Avery 55×55 mm, 15 stickers/A4**
    (zie §2.5 — werkt perfect in oude app, **overnemen i.p.v. herbouwen**).
  - **"+ Unit toevoegen"** → unit per stuk (pulst wanneer de locatie nog geen units heeft).
  - **"Bulk units toevoegen"** → modal (§2.4).
- **Units importeren** (CSV/Excel, Corporate): verplicht `unit_name`; optioneel `description`,
  `category_name`, `external_id`, en vinkjes `allow_reservations`, `allow_unit_checks`,
  `allow_unit_measurements`, `require_reporter_contact`, `require_reporter_email_verification`,
  `public_reports_enabled` (1/0, ja/nee — leeg = zelfde default als handmatig aanmaken).
- **"Recente bulk-aanmaak"**: lijst van bulk-batches (datum/tijd · aantal · unitnaam-bereik),
  met per batch **"Bulk verwijderen ({n})"**. Regel: *"Verwijder per bulk alleen units zonder
  melding of taak. Oudere bulks blijven apart staan."* Units in een bulk die al een melding/taak
  hebben **blijven staan** (melding per batch: "{n} unit(s) in deze bulk hebben al een melding of
  taak en blijven staan").
- **Unit-rij**: unitnaam · gekoppeld **team** · status-badge (bv. "Open melding") + knoppen
  **Bewerken** · **Deactiveren** · **Verwijderen** (uitgeschakeld als de unit een melding/taak
  heeft) · **Unit-QR** (individuele QR-code = publieke meld-link `/melden/{token}`).

### 2.4 Modal "Bulk units toevoegen"
Genereert in één keer meerdere units via **één reeks**.
- **Startnummer** (string, leidende nullen behouden, bv. `01` / `20` / `201`),
  **Aantal**, optioneel **Cijfers** (padding; leeg = auto uit startnummer), **Prefix**
  (bv. `Kamer `) en **Suffix** (bv. `-A`).
- **Voorbeeld**-blok (vóór categorie): live lijst van namen; **duplicaten** rood
  gemarkeerd → Aanmaken disabled.
- **Categorie** (optioneel, globaal voor de hele bulk).
- **Geavanceerde portaal-opties** (optioneel, globaal voor de hele bulk): dezelfde
  vinkjes als het unit-formulier (publieke meldingen, reserveringen, unit checks +
  checklist, metingen + meetvelden, contact/e-mailbevestiging). Standaard = gekozen
  categorie. Roster-code, externe ID, foto’s en GPS-pin blijven per unit (uniek /
  niet deelbaar over een reeks). De werkbezoek-pin van het gebouw staat op de locatie.
- Acties: **Annuleren** / **Alle :count units aanmaken** (max. 500).

**Data (te bevestigen tegen schema):** `locations` (naam, straat, huisnummer, postcode, plaats,
iso_landcode, interne_notities, actief/inactief) en `units` (naam, location_id, internal_team_id,
qr_token, bulk-batch-referentie t.b.v. "recente bulk-aanmaak", actief/inactief).

**Device:** desktop-first (beheer).

**Nieuw t.o.v. huidige bouw (backlog):** locatie-CRUD + (de)activeren, zoek/inactief-filter,
locatie-detail met vorige/volgende, algemene locatie-QR, QR-stickerblad (QR-pack) downloaden,
unit-CRUD per stuk, **bulk-aanmaak met reeks + preview**, recente-bulk-beheer met veilige
verwijderregels (niet verwijderen wat een melding/taak heeft), unit-QR → publieke meld-link.

### 2.5 QR-stickerblad (.docx) — OVERNEMEN uit `winprox_old`
De Word-export werkt perfect in de oude app → **bijna 1-op-1 porten**, niet herbouwen. Formaat:
**Avery 55×55 mm, 15 stickers per A4** (5 rijen × 3 labelkolommen + gutterkolommen), QR ±42 mm met
WinProx-logo-overlay in het midden, unitnaam onder de QR (geen scan- of locatietekst).

**Bron (kopiëren, `App\Support\Qr\…` namespace behouden):**
- `app/Support/Qr/Word/Avery55x55WordStickerSheetBuilder.php` — bouwt de .docx (PhpWord, vaste
  Avery-marges/maten, 5×5 tabel met label-kolommen [0,2,4]).
- `app/Support/Qr/Word/QrStickerWordExporter.php` — orchestratie/entry-point.
- `app/Support/Qr/Word/WordDocxStickerExportSanitizer.php` — post-processing van de .docx.
- `app/Support/Qr/QrStickerSheetTemplate.php` (enum: labels-per-pagina), `QrStickerEntry.php`
  (DTO: reportUrl + primary/secondary label), `FacilityQrPackStickerEntries.php`
  (units → sticker-entries).
- `app/Support/Qr/QrCodePngWriter.php` — QR-PNG met logo-overlay (bacon/bacon-qr-code + GD/Imagick).
- `app/Http/Controllers/FacilityQrPackDownloadController.php` — download-route.
- Tests: `FacilityQrPackWordDownloadTest`, `FacilityQrPackStickerEntriesTest`,
  `WordDocxStickerExportSanitizerTest` (mee overnemen).
- Asset: `public/images/Winprox_logo_200.png` (logo-overlay).

**Dependencies (toevoegen):** `phpoffice/phpword: ^1.1`, `bacon/bacon-qr-code`, en PHP-extensie
**gd** of **imagick** voor PNG-rendering. ⚠️ Let op: de "geen server-side resize"-regel geldt voor
**foto-uploads**, niet voor QR-generatie — GD/Imagick is hier legitiem nodig.

---

## 3. Meldingen

**Doel:** beheerlijst van alle meldingen (issues) van de tenant, met filters, statusgroepering en
de aanmaak-flow. Bron: V1 `app/Livewire/Issues.php` + `resources/views/livewire/issues.blade.php`
(sterk uitgedund: geen onboarding/demo, contractors/invitations/quoting, hospitality-triage,
fulfillment-routing of trades). **Beheerscherm = nooit blur.**

### 3.0 Statusmapping (V1 → V2, 4 verminderde statussen)
| V1-status | V2 |
|---|---|
| `new` + `open` | **Nieuw (Open)** (`new`) |
| `in_progress`, `on_hold` | **In uitvoering** (`in_progress`) |
| `completed` / afgehandeld | **Afgehandeld** (`done`) |
| `closed`, `not_executed` | **Gesloten** (`closed`) |

Taken hebben hun eigen status; de **meldingstatus rolt af** uit de taken (bestaande
`Issue::recalculateStatus`). Geen losse `open` meer naast `new`.

### 3.1 Lijst
- Header: titel + primair **"+ Melding toevoegen"** (opent aanmaak-flow §3.3) + ghost
  **"Briefing afdrukken"**.
- **Filterkaart**: status-select (de 4 statussen + "alle") + **GO!**, **team**-select, **zoek**veld,
  checkbox **"terugkerend"** (alleen recurring tonen). Zoeken over: omschrijving, melder, en
  locatie (naam/adres/straat/nr/postcode/plaats) + unitnaam.
- **Download rapport** (gedeeld `x-wp-list-export`): CSV + afdrukken (print-HTML → Ctrl+P PDF)
  van de **gefilterde** set (niet alleen de zichtbare pagina; harde rijlimiet). Zie §Rapporten.
- **Groepering per status** met accent-header + telbadge, volgorde
  **Nieuw → In uitvoering → Afgehandeld → Gesloten**, daarbinnen nieuwste eerst.
- **Meldingskaart**: NR (id), omschrijving (onverkort — beheer), locatie · unit · adres,
  herkomst (QR/handmatig) + "gemeld door", toegewezen **team(s)**, status-pill, bij
  e-mailbevestigde QR-melders de pil **Melder bevestigd**. Net aangemaakte
  melding kort **gehighlight** (query `highlight_issue` / sessie).
- Klik → detail (`issues.show`).

### 3.2 Teamscope (later)
V1 kan de lijst scopen tot teams die een beheerder mag zien (`FacilityTeamAccess`). V2: optioneel
later; standaard ziet een tenant-beheerder alles binnen de tenant.

### 3.3 Aanmaak-flow (Facility = 2 stappen)
V1 "easy flow" voor facility, ontdaan van contractor/hospitality-stappen:
1. **Stap 1** — locatie + (optioneel) unit + **omschrijving** (min 3) + tot 4 foto's
   (+ optioneel **terugkerend**, §3.4). → maakt `Issue` (`source=manager`, `status=new`).
2. **Stap 2** — **taaknotitie** + **team** kiezen (optioneel **worker** van dat team) → maakt `Task`
   (status `new`/assigned-equivalent); melding → **In uitvoering**. Voor Facility sluit de flow
   hierna af (geen stap 3).
Logica in Actions (`CreateIssueAction` + taak-aanmaak), validatie via Form Request. Foto-golden-path.

### 3.4 Terugkerende meldingen (recurring) — **BESLIST: nu meenemen**
V1: een melding kan **terugkerend** zijn (interval **waarde** + **eenheid** dag/week/maand/kwartaal/jaar,
**lead days**, **eerste vervaldatum**) en genereert periodiek taakcycli (koppelt aan **Kalender**).
Samen bouwen met **Meldingen + Kalender** (volgende fase, na het QR-portaal).
- Schema (nieuwe migratie, greenfield): `issues.is_recurring`, `recurrence_interval_value`,
  `recurrence_interval_unit`, `recurrence_lead_days`, `recurrence_next_due_at`,
  `recurrence_last_task_created_at`; op `tasks` velden voor cyclus (`due_at`, `scheduled_for`,
  `is_recurring_cycle`, `cycle_number`, `recurrence_issue_id`).
- Filter **"terugkerend"** wordt een echte filter (niet langer no-op); aanmaak-flow krijgt de
  recurring-opties; cycli verschijnen in de Kalender.
- **Pauzeren** stopt tijdelijk nieuwe cycli (`recurrence_paused_at`); **Gesloten**
  (`common.status.closed`, zelfde label als taakstatus) zet `recurrence_active = false`,
  sluit openstaande taken en de melding op **Gesloten** (heropenen reactiveert de reeks).

### 3.5 NIET overnemen (cruft / vereenvoudiging)
Onboarding/demo quick-flow, contractors + `TaskInvitation`/quoting/assignment-modes,
hospitality-triage (`awaitingTriageOnly`, `fulfillment_routing`), trades/work-types,
desktop-handoff-login, `report_finalized_at`, categorie-verplichting. Property→Location.

---

## 4. Taken

**Doel:** beheerlijst van alle **taken**. Een taak = werk onder een melding, toegewezen aan **één
team** en optioneel aan **één worker** van dat team (alle tenants; geen sectorswitch). Beheer kan
de worker altijd wijzigen of leegmaken (bv. ziekte). Bron: V1 `app/Livewire/Tasks.php` +
`app/Support/FacilityTaskStatus.php` + `app/Livewire/TaskDetail.php` (uitgedund: geen
contractors/invitations/quoting, onboarding, hospitality, trades/work-types).
**Beheerscherm = nooit blur.**

### 4.0 Statusmapping (V1 → V2, verminderd)
| V1-taakstatus | V2 |
|---|---|
| `assigned` (+ legacy `open`/`invited`/`quoting`) | **Nieuw (Open)** (`new`) |
| `in_progress`, `on_hold` | **In uitvoering** (`in_progress`) |
| `completed` | **Afgehandeld** (`done`) |
| `not_executed` | **Gesloten** (`closed`) |

- Onze `TaskStatus`-enum (`new/in_progress/done/closed`) is leidend. `on_hold` (pauze, bv. "wacht op
  onderdeel") en `not_executed` (niet uitgevoerd) verdwijnen als **aparte** status maar blijven als
  **reden-notitie** behouden (zie 4.3).
- Een nieuwe taak start op **Nieuw** (team is al gekoppeld bij aanmaak/intake).

### 4.1 Lijst
- Header: titel + ghost **"Briefing afdrukken"** (taken van vandaag per team).
- Optioneel **"Nieuwe taken"**-snelblok bovenaan (recent aangemaakte taken met status Nieuw).
- **Filterkaart**: status-select (4 statussen + "alle") + GO!, **team**-select, **zoek**veld,
  checkbox **"terugkerend"** (alleen recurring-cycli). Zoeken over: taaknotitie/omschrijving,
  melding-omschrijving + melder, en locatie (naam/adres/postcode/plaats) + unitnaam.
- **Download rapport** (`x-wp-list-export`): CSV + afdrukken van de gefilterde set — zie §Rapporten.
- **Groepering per status** met accent-header + telbadge, volgorde
  **Nieuw → In uitvoering → Afgehandeld → Gesloten**, nieuwste eerst.
- **Taakkaart**: melding-omschrijving (onverkort — beheer), locatie · unit · adres, **team**
  (+ optionele **worker**), status-pill, evt. **gepland/vervaldatum** (recurring), "aangemaakt door".
  Klik → taakdetail.

### 4.2 Taakdetail
- Toont de melding-context + de taak; **team** en optionele **worker** (wijzigbaar); statuswijziging
  (4.3); notities/voortgang (`IssueUpdate`); evt. foto's van melder/worker (onverkort in beheer).
- **Veldzichtbaarheid:** zonder worker ziet het hele team de open taak (Clock Point / unit-QR).
  Met worker ziet **alleen die worker** de taak; beheer wijzigt de toewijzing vrij.

### 4.3 Statuswijziging (verminderde transities + reden-notitie)
Toegestane overgangen tussen de 4 statussen (afgeleid van V1):
- **Nieuw** → In uitvoering · Afgehandeld · **Gesloten** (= niet uitgevoerd, reden vereist).
- **In uitvoering** → Afgehandeld · **Gesloten** (reden vereist) · terug naar In uitvoering met
  "pauze"-notitie (was `on_hold`).
- **Afgehandeld** → (eind) — geen verdere overgang.
- **Gesloten** → heropenen naar Nieuw (correctie) toegestaan.
- **Verplichte reden-notitie** bij: pauzeren (oud `on_hold`) en sluiten-zonder-uitvoering
  (oud `not_executed`). Logica in een Action; notitie als `IssueUpdate`.
- Bij **Afgehandeld** → meldingstatus rolt mee op (alle taken klaar → melding Afgehandeld/Gesloten,
  bestaande `Issue::recalculateStatus`).

### 4.4 Terugkerende taakcycli
Taken die uit een **terugkerende melding** (§3.4) komen zijn `is_recurring_cycle` met `due_at`/
`scheduled_for`/`cycle_number`; verschijnen in de **Kalender** (§5). Samen bouwen met recurring.
Een **nieuwe cyclus** wordt alleen geopend als er geen openstaande cyclus-taak meer is
(`new` / `in_progress`). Onafgehandelde vorige taken worden **niet** automatisch gesloten;
`recurrence_next_due_at` schuift pas op bij het openen van de nieuwe cyclus.

### 4.5 NIET overnemen
Contractors + `TaskInvitation`/quoting/`expired_invitations`-filter, assign/invite-modi, onboarding/
demo, hospitality, trades/work-types, complexe morning-briefing-routing. Property→Location.

---

## 5. Kalender (Facility-only)

**Doel:** geplande taken en meldingen in een kalender. Bron: V1 `app/Livewire/Calendar.php`
(alleen de **Facility**-takken behouden; hospitality/contractor/onboarding eruit).
**Beheerscherm = nooit blur.**

### 5.1 Weergave & navigatie
- **Views:** maand / week / dag (toggle). Knoppen **vorige / volgende / vandaag**; periodelabel
  (bv. "mei 2026", "maandag 4 mei 2026", "Week 04/05 – 10/05"). Maandgrid start op **maandag**.
- **Type-toggle:** **Taken** (standaard), **Meldingen** of **Reserveringen**.
- **Locatie-filter:** toon alles of één locatie.
- **Categorie-filter** (alleen bij Reserveringen): alleen categorieën met `is_reservable`.
- Per dag: kleine entries met **status-badge** + titel/omschrijving; klik → detail (of
  reserveringenlijst). Maand toont max. **5** items per dag (+meer); week/dag = lijst;
  dagweergave paginert bij >50 items.
- URL onthoudt `view`, `type`, `date`, `location`, `category`.

### 5.2 Wat verschijnt waar
- **Taken-modus:** taken met **`scheduled_for`** of **`due_at`** (recurring-cycli §3.4/§4.4 +
  handmatig geplande taken), alleen van goedgekeurde meldingen, gesorteerd op prioriteit.
- **Meldingen-modus:** meldingen op **aanmaakdatum**.
- **Reserveringen-modus:** actieve pending holds + bevestigde boekingen (`blocking()`),
  gegroepeerd op startdatum; unit + tijdvak (+ gastnaam in week/dag).

### 5.3 Status-badges (verminderd)
- Taken/meldingen: onze pill-modifiers `new`→Nieuw, `in_progress`→In uitvoering,
  `done`→Afgehandeld, `closed`→Gesloten.
- Reserveringen: lifecycle-pillen pending / confirmed (cancelled/expired niet op de kalender).

### 5.4 Briefing
Vanuit de kalender: **Briefing afdrukken** — taken van die dag per team. In Taken-modus volgt
de briefingdatum de geselecteerde kalenderdag — zie Dashboard §1 / Taken §4.1.
**Inspectierondes** verschijnen in een aparte sectie: **locaties in stopvolgorde** (eerste
keer dat de locatie in de ronde voorkomt), niet als «Algemene zone».

### 5.5 NIET overnemen
Hospitality-takken, contractor-taaktypes (`type != internal`-splitsing), onboarding/demo, complexe
`FacilityTeamAccess` manager-scoping (optioneel later). Property→Location.

---

## 5c. Unit-reserveringen (Facility)

**Doel:** eenvoudig reserveren van units (vergaderzaal, voertuig, sleutel, …) via de unit-QR,
zonder SSO of verplichte account-login.

### Instellingen
- **Categorie:** vinkje `is_reservable` schakelt reserveren in voor alle units in die categorie.
- **Unit:** vinkje `allow_reservations` (standaard **uit**) kan reserveren per unit aanzetten.

### Gastflow (unit-QR)
- Tegel **Reserveren** op het portaal wanneer de unit reserveerbaar is.
- Gast vult voornaam, achternaam, e-mail, start/eind in → pending hold **30 minuten**.
- Bevestiging via e-mail (magic link). Na bevestiging: manage-link om te wijzigen/annuleren.
- Zelfde acties ook via QR (herkenning via cookie + e-mail).
- Overlap-check op bevestigde én actieve pending holds. Geen statusmachine daarbuiten
  (pending / confirmed / cancelled / expired).

### Beheer
- Sidebar **Reserveringen**: lijst met **zoekscherm** (`wp-filter-panel`: status, locatie,
  zoekterm + GO!), aanmaken (direct bevestigd), wijzigen, annuleren (admin + medewerker via Policy).
- **Download rapport** (`x-wp-list-export`): CSV + afdrukken (kaartlayout) van de gefilterde
  set — zie §Rapporten.
- Kalender: derde type-toggle **Reserveringen** naast taken/meldingen.

### API & webhooks
- `/api/v1/reservations` (CRUD/cancel) + events `reservation.created|confirmed|updated|cancelled`.

---

## 5d. Unit checks (Facility)

**Doel:** snelle OK / Niet OK-controle op de unit-QR (security, schoonmaak, techniek) zonder
de meldingenlijst te vervuilen. Los van ESG.

### Portaal (geverifieerde worker)
- Alleen zichtbaar als **categorie én unit** Unit checks toestaan (beide standaard uit;
      Plaatsen → Categorieën / unit bewerken).
- Tegel **Unit check** even breed als **Melding maken** (primaire tegel).
- Keuze **OK** of **Niet OK**; optioneel GPS als locatiebewijs.
- Optioneel per unit een **opmerking** (max. 500) en tot **4 foto’s** (eerst rechthoekig
  bijsnijden, daarna client-side compressie, golden path). Bewijs hangt aan de `unit_checks`-rij van die cyclus,
  niet aan de meldingenlijst. **Niet OK** blijft de bestaande meldflow openen.
- **OK** → rij in `unit_checks`, terug naar home.
- **Niet OK** → rij in `unit_checks`, daarna bestaande meldflow (`new`) blijft beschikbaar.
- Optionele **checklist** (indien gekoppeld aan de unit; templates onder **Werk → Checklists**):
  vinkjes vóór OK. Niet-afgevinkte punten worden als snapshot op de check bewaard
  (`checklist_failed`) en getoond op de **ronde-taak** (niet de afgevinkte punten).

### Beheer (`/unit-checks`)
- Sidebar **Werk → Unit checks**, alleen als er minstens één check is. Historiek: tijdstip, resultaat, locatie/unit, uitvoerder/team, GPS-link, optionele opmerking en foto’s,
  plus niet-OK checklistpunten.
- Filters: resultaat, locatie. Admin + medewerker via Policy.
- **Download rapport** (`x-wp-list-export`): CSV + afdrukken van de gefilterde historiek — zie §Rapporten.
- **Aan/uit:** Plaatsen → Categorieën (`allow_unit_checks`) én unit bewerken (`allow_unit_checks`);
  beide nodig, beide default uit.

### Checklists (Werk)
- Templates met vinkpunten: sidebar **Werk → Checklists** (optioneel gekoppeld aan een
  team, of gedeeld voor alle teams). Starters (schoonmaak / techniek / security) zijn
  kopieerbaar. Checklists zonder gekoppelde units kun je verwijderen; anders deactiveren.
- Koppelen aan unit via Locaties → unit bewerken. Dropdown toont gedeelde checklists én
  checklists van teams die aan de categorie van de unit hangen.
  Op de unit-QR verschijnen de vinkjes; bij **OK** moeten alle punten afgevinkt zijn.
- Checklistnaam en vinkpunten zijn **tenant-content**: brontaal in `original_language`,
  overige talen via Ollama alleen als **Vertalingen aan** aanstaat bij Je organisatie
  (`unit_check_list_translations`, pending →
  completed/failed) zoals meldingen, locaties en ESG-indicatoren. Bij bewerken: uitklap
  **Vertaling** (zoals teams/categorieën) om per taal naam + punten te bekijken of te
  corrigeren. Het portaal toont de vertaalde labels; opgeslagen check-snapshots gebruiken
  altijd de **bronlabels**.

### Dagelijks terugkeren
- Interval-eenheid **dag** beschikbaar op terugkerende meldingen (naast week/maand/…).
- Bij Unit check **OK** met open goedgekeurde taak voor het team (zonder ESG-indicator):
  taak wordt gestart én afgehandeld; `task_id` staat op de check-rij.

### API & webhooks
- `POST /api/v1/units/{unit}/checks` — ability `units:update`; zie `docs/api/unit-checks.md`.
  Vereist `allow_unit_checks` op categorie én unit. `source=api`. Optioneel `description`.
- `POST /api/v1/units/checks` — inbound sync via `external_unit_id` (unit-mapping
  `units.external_id`, alleen invulbaar door de superuser in de supportweergave; de beheerder ziet het veld niet en een bestaand nummer blijft staan);
  optioneel `external_id` op de check (idempotent). `source=external`.
- Webhook `unit.check.recorded` bij elke **nieuwe** rij (payload bevat `external_id` /
  `unit_external_id` indien gezet).

### Fasering (afgerond)
| Fase | Levert | Status |
|------|--------|--------|
| **1** | Portaal OK/Niet OK → `unit_checks` + beheerlijst; Niet OK → meldflow; GPS optioneel | Klaar |
| **2** | Webhook `unit.check.recorded` + API POST | Klaar (meegeleverd met fase 1) |
| **3** | Interval **dag** + checklists + taakkoppeling via `task_id` | Klaar |
| **4** | Externe ID-mapping op unit + inbound `POST /units/checks` (IWMS/CMMS/ERP) | Klaar |

---

## 5f. Unitmetingen (Facility)

**Doel:** meetwaarden op een unit vastleggen (kilometerstand, temperatuur, status, …)
zonder ESG. Los van unit checks.

### Portaal (QR)
- Alleen zichtbaar als **categorie én unit** unitmetingen toestaan (beide standaard uit)
  én er actieve meetvelden aan de unit gekoppeld zijn.
- Tegel **Meting**: velden per type (numeriek + eenheid, ja/nee, tekst, keuze).
- Worker optioneel (als geverifieerd); anders anonieme portaalmeting. `source=portal`.

### Beheer
- **Beheer** (`/unit-measurements`): pagina Unitmetingen — uitvouwbare Meetvelden + zoekfilters + resultaten.
  Meetvelden: naam, type, eenheid/min/max/opties; actief/inactief. Bij **Veld toevoegen**: voorbeeldsjablonen
  (km, temperatuur, urenstand, status, brandstof, voorraad, bezetting) vullen het formulier voor via dropdown.
- **Download rapport** (`x-wp-list-export`): CSV + afdrukken (kaartlayout) van de gefilterde
  historiek — zie §Rapporten.
- **Aan/uit:** Plaatsen → Categorieën (`allow_unit_measurements`) én unit bewerken
  (`allow_unit_measurements` + gekoppelde meetvelden).

### API & webhooks
- `POST /api/v1/units/{unit}/measurements` — ability `units:update`;
  zie `docs/api/unit-measurements.md`. `source=api`.
- Webhook `unit.measurement.recorded` bij elke nieuwe meting.

---

## 5h. Fotoalbum per unit (alle formules behalve Checkmate)

**Doel:** uitvoerders nemen per dag foto's van een unit (bv. het lokaal van een groep); de
backoffice kiest welke foto's naar één e-mailadres gaan. Algemeen, niet sectorgebonden.

### Aan/uit
- Eén vinkje voor de hele organisatie: **Instellingen → Je organisatie** (`tenants.photo_album_enabled`, standaard uit).
- Nooit in Checkmate (geen tegel, geen sidebar, Policy weigert).

### Unit-QR (ingeklokte uitvoerder)
- **Fotoalbum** staat bij de fotokaarten op de unit-QR, niet tussen de
  navigatietegels. Zichtbaar voor een uitvoerder die op de locatie van dat lokaal is
  ingeklokt, het album voor de organisatie aan staat, en `canClockAt` de locatie toelaat.
  Een bezoeker of een uitvoerder die niet is ingeklokt, ziet het niet. Dit zijn foto's van
  vandaag om te mailen, niet de vaste foto's van de unit.
- De gescande unit is de enige unit. Locatie en unitnaam staan op het scherm. Geen dropdown
  en geen thuisgroep als fotokeuze.
- Max. **24 foto's per unit per dag** (`config/unit_photo_album.php`); eerst rechthoekig bijsnijden, daarna client-side compressie
  (golden path, max. 1000 px). De server verkleint de foto niet. Onder het beeld komt een
  zwarte balk in het bestand (witte tekst, gecentreerd): datum en tijd, uitvoerder, unit en
  organisatie. De balk en de letters schalen mee met de breedte. Eigen foto's van vandaag wissen kan.

### Clock Point in een lokaal (ingeklokte uitvoerder)
- Hangt een Clock Point aan een lokaal (`clock_points.unit_id`), dan toont het prikportaal
  de tegel **Fotoalbum** zolang de uitvoerder op die locatie is ingeklokt. De aanmeldlink
  alleen volstaat niet. Die opent hetzelfde formulier als op de unit-QR (gedeelde
  partial `wp-portal-unit-album`, trait `ManagesPortalUnitAlbum`, `UploadUnitAlbumPhotoAction`):
  zelfde compressie, max. per dag, foto's van vandaag en eigen foto's wissen. De foto's gaan
  naar het album van dat lokaal. Zonder open dienst op die locatie is er geen tegel.
- Per Clock Point: **Albumfoto's na scan** (`clock_points.album_photos_enabled`, standaard aan,
  ook voor bestaande Clock Points). Geen tegel als de instelling uit staat, de Clock Point
  geen lokaal heeft, de uitvoerder niet op die locatie is ingeklokt, het album voor de
  organisatie uit staat, in Checkmate, of als `canClockAt` de locatie van het lokaal niet toelaat. `ClockPoint::albumUnit()` bundelt die
  voorwaarden. Opslaan via `UpdateClockPointAction`/`CreateClockPointAction`; de audit
  (`clock_point.created|updated`) bevat de waarde.

### Beheer (`/photo-album`, Plaatsen → Fotoalbum, onder Units)
- Alleen units en dagen waarop nog foto's staan (binnen de bewaartermijn). Een medewerker met gekozen locaties ziet alleen de units van die locaties. Foto's als kleine thumbnails, zoals bij meldingen: aanvinken en wissen.
- **Eén ontvanger per verzending**; adres + vrije omschrijving worden per unit bewaard
  (`unit_album_recipients`) en voorgesteld; beheren/verwijderen in hetzelfde scherm.
- Max. **8 foto's per mail**, ingesloten (CID), onder elkaar in simpele HTML, geen links; meer foto's = meerdere mails.
  De stempel zit in het fotobestand, niet als losse tekst in de mail.
- Wachtrij met limieten: **25 mails/uur per tenant**, **150/uur globaal** (Cloud86: 250/uur per
  hostingpakket voor alle mails samen). Overloop wordt later ingepland, niet geweigerd.
- Geen afmeldfooter en geen `List-Unsubscribe` in deze mail (Telenet weigerde die fotomail als spam).
  Afgemeld adres → meteen foutmelding; wordt het adres na het inplannen afgemeld → status
  **Niet verstuurd: afgemeld** in Verzendingen.
- Statussen (`UnitAlbumSendStatus`): queued, sent, blocked_unsubscribed, failed. Audit op upload,
  wissen, versturen, downloaden en ontvangers.
- **Foto's downloaden**: de aangevinkte foto's (zelfde max. als versturen) als één zip
  (`BuildUnitAlbumZipAction`, Policy `download`). Namen in de zip `<unit>-<dag>-<volgnr>.jpg`,
  zip `fotoalbum-<unit>-<dag>.zip`. Alleen foto's van die tenant en unit; ontbreekt er één (ook op
  de disk), dan geen zip maar een foutmelding. Tijdelijk bestand wordt na het versturen gewist.
  Audit `unit_album.photos_downloaded` (unit, aantal, foto-ids). Selectie blijft staan.

### Opslag en bewaring
- Privé-disk `local` (`unit-album/{tenant}/{unit}/{dag}`), tonen via route met Policy.
- Telt niet mee voor `photos_org_limit`.
- `winprox:retention-prune` wist foto's + bestanden na **7 dagen** (`data_retention.unit_album_photos_days`).
- Tenant-purge wist foto's (ook verweesde bestanden), ontvangers en verzendingen.
- Toestemming van betrokkenen: verantwoordelijkheid van de tenant.

## 5e. Inspectierondes (Facility)

**Doel:** melding met geordende stop-lijst (units) — **terugkerend of eenmalig**.
Eén taak per cyclus (of de enige taak bij eenmalig); voortgang via Unit check OK
(en optioneel skip) per stop. Compleet als er geen open stops meer zijn voor **deze**
cyclus-taak. Site-units (**Hele locatie**) tonen in voortgang/print de **locatienaam**.

**BESLIST (fase 1):**
- Stops op de melding (`issue_round_stops`); ronde-issue heeft `unit_id = null`.
  `location_id` alleen als alle stops dezelfde locatie delen, anders null.
  Create- én show-picker: actieve units met unit checks, gegroepeerd per locatie
  (stops mogen over locaties heen). **Split-UI:** links catalogus (zoeken +
  aanvinken), rechts **route** (alleen gekozen, genummerd; sleep daar). Locaties
  met alleen een site-unit (**Hele locatie**) verschijnen als **één regel** (geen
  nest). Zoeken op naam/plaats/postcode/unit. “Selecteer alle” blijft.
- **Favoriet + kopiëren:** op Werk → Inspectierondes een ronde markeren als
  tenant-brede favoriet (`is_favorite_round`). Favorieten staan bovenaan; filter
  **Alleen favorieten** toont ook gesloten favorieten. **Kopiëren** (of
  **Vanuit favoriet** in de plan-modal) opent de plan-popup met stops/titel
  vooringevuld; default **eenmalig** met vervaldatum vandaag, zonder uitvoerder
  (planner kiest). Geen aparte template-entiteit.
- **Beheer — intentie-flow:** knop *Inspectieronde plannen* op **Werk → Inspectierondes**
  (primaire plek) en nog op Meldingen (naast Nieuwe melding): stops + team
  (+ optionele worker) in één modal; keuze **terugkerend** (interval + lead + eerste
  vervaldatum) of **eenmalig** (alleen vervaldatum, geen volgende cyclus). Onder water:
  melding + stops + eerste taak. Nieuwe cycli (alleen terugkerend) kopiëren team én
  worker van de vorige cyclus. Beheer kan de worker op de open cyclus-taak altijd
  wijzigen. Bestaande melding-wizard blijft; rondestops daar optioneel (nog steeds
  gekoppeld aan terugkerend in die wizard).
- **Beheer — lijst:** sidebar **Werk → Inspectierondes** is een eigen scherm (zelfde
  Livewire als Meldingen, `?inspection_round=1`): titel/ondertitel/lege
  staat voor rondes (terugkerend **én** eenmalig). Geen “+ Melding toevoegen”, geen
  vinkjes terugkerend/alleen inspectierondes, geen klik-hint. Paginahulp is
  **Hulp — Inspectierondes**. Optioneel `?round_create=1` opent direct de plan-modal.
  Checklists staan in de sidebar onder **Werk**; Unit checks alleen als er historiek is.
- Label: **Ronde · N stops**. Geen ESG op ronde-issues.
- Unit check OK: single-unit taak eerst, daarna ronde-voortgang (één transactie).
- Taak↔unit (2b): `issue.unit_id = U` **óf** U is stop — via `TaskBelongsToUnitAction`
  + Eloquent `Issue::belongsToUnit` (open unittaken + banner-exclude).
- Completion (4/4b): stops − (OK ∪ Niet OK ∪ skipped **voor huidige `task_id`**). Skips in
  `task_round_stop_skips` per task. Indexen `(task_id, unit_id)` op checks én skips.
- Unit check **Niet OK**: rij in `unit_checks` + meldformulier; stop telt mee als
  afgehandeld in de ronde (label **Niet OK**), daarna volgende stop. Bij openen van
  het meldformulier na Niet OK op een rondestop wordt de omschrijving vooringevuld
  (datum/tijd + “Reden: ”) via `SuggestNotOkReportPrefillAction` (resultaat van
  `RecordUnitCheckAndApplyTasksAction`), zodat de herkomst zichtbaar blijft op de melding.
- ≥2 stops: Form Request `min:2` bij opslaan.
- Impliciet meetellen (geen “start ronde”).
- Units zonder unit checks (unit uit, of categorie uit wanneer de unit een
  categorie heeft): niet in de stop-picker; een regel toont hoeveel units
  verborgen zijn. Is er geen enkele unit selecteerbaar, dan vervalt de picker
  (geen vinkjes, geen opslaan) en blijft een korte uitleg. Unit zonder categorie
  volgt alleen de unit-vlag. Bestaande stops worden verwijderd bij uitschakelen
  (en self-heal bij openen melding). Ronde met <2 stops over houdt geen stops meer.
- **Fase 2:** strikte stop-volgorde (alleen de eerstvolgende open stop mag OK/skip);
  rijke progress-UI (balk + genummerde stops met status; compacte datum/uur en uitvoerder;
  **niet-OK checklistpunten**; optionele opmerking en foto’s van de unit check)
  op **unit-QR (elke stop)** én op **taakdetail in beheer**. Knop **Afdrukken** op de
  ronde-taak: printbare pagina van **deze cyclus** (stops, Niet OK, opmerking, foto’s)
  voor de klant. Met Time + GPS-werkbezoeken ook op Clock Point ter plaatse (volgende
  stop).

### Fasering
| Fase | Levert | Status |
|------|--------|--------|
| **1** | Stops CRUD, match, progress, complete, skip, portal 2b | Klaar |
| **2** | Strikte stop-volgorde + rijkere progress-UI | Klaar |

---

## 5b. ESG & Compliance (optionele module)

**Doel:** meetwaarden vastleggen bij terugkerende inspecties (duurzaamheid, compliance, meters).
Zichtbaar in de sidebar zodra `has_esg_module` aan staat (superuser: Platform → Tenants). **Alleen
admin**-accounts; medewerkers zien ESG niet.

### 5b.1 Indicatoren (`/esg/indicators`)
- **Meetdefinitie:** naam, type, optionele eenheid (getal) en min/max-drempels (getal).
- **Actief/inactief:** deactiveren i.p.v. verwijderen; bestaande metingen blijven.
- **Lege staat:** genummerde stappen (module → indicator → terugkerende melding → portaal).

#### 5b.1a Indicatortypes — ontwerp vs implementatie

**Oorspronkelijk productontwerp (5 universele types):**

| Type | Doel |
|------|------|
| Numeric | Meterstanden, tellingen |
| Boolean | Ja/nee-controles |
| Choice | Eén keuze uit vooraf gedefinieerde opties (bv. afvalcategorie) |
| MultiChoice | Meerdere keuzes uit dezelfde optielijst |
| Text | Vrije korte tekst |

**Sprint 1 datalaag (gebouwd):** `numeric`, `boolean`, `string`, `json` — geen `choice` /
`multi_choice`, geen `options`-kolom op indicatoren. `string` ≈ Text; `json` = technisch type
voor API-koppelingen (geen eindgebruiker-keuzelijst).

**Beslissing (juli 2026):**

- **`choice` wordt toegevoegd** als eerste ontbrekende eindgebruikerstype: `options` JSON op
  `esg_indicators`, meting in `value_string`, dropdown op unit-QR-portaal.
- **`multi_choice` is gebouwd** — zelfde `options` als Choice; meting in `value_json` als `string[]`;
  checkbox-UI op unit-QR-portaal; validatie en rapportage.
- **`json` blijft bestaan** naast Choice — niet deprecaten. Bestaande `json`-indicatoren en
  -metingen worden **niet** automatisch geconverteerd; wie een keuzelijst nodig heeft, maakt een
  nieuwe Choice-indicator aan.
- **Geen datamigratie** voor bestaande `json`-rijen: kolom `options` is nullable; `json`-type
  blijft ongewijzigd werken.

**Geïmplementeerde types (na Choice-sprint):** getal · ja/nee · keuzelijst · **meervoudige keuze** · tekst · gekoppeld
systeem (json).

**Choice-opties bewerken (§5b.6 #1 — afgerond):** optie met bestaande metingen is **niet
verwijderbaar** (readonly + servervalidatie). Waarden die niet meer in de huidige optielijst staan
worden in rapportage getoond als `:waarde (niet meer in lijst)`.

### 5b.2 Terugkerende melding + indicator
- Bij **nieuwe terugkerende melding** (stap 1): unit verplicht + keuze **ESG-indicator** (alleen actieve).
- Elke recurring-cyclus: taak op unit-QR-portaal; bij **afronden** verplichte meetwaarde + tijdstip
  (`recorded_at` = client, `created_at` = server).

### 5b.3 Metingen (`/esg/measurements`)
- **Append-only** overzicht: indicator, waarde, locatie/unit, uitvoerder, tijdstip; link naar taak.
- **Filters:** indicator, locatie, unit, datum van meting; drempelwaarschuwing buiten min/max.
- **Lege staat:** workflow naar eerste meting (indicator → melding → portaal of API).

### 5b.4 API & webhooks (Business+)
- `POST /api/v1/esg/measurements` — ability `esg:create`; zie `docs/api/esg.md`.
- Webhook `esg.measurement.recorded` bij elke nieuwe rij.

### 5b.5 Nog niet in scope (fase 2+)
`GET` metingen (API), dashboards/KPI's. **CSV + print** van de gefilterde metingenlijst:
zie §Rapporten (fase 1 list-export; API-GET blijft later).

### 5b.6 Openstaande ESG-werkzaamheden (geprioriteerd)

**Status:** nog geen operationele ESG-metingen in productie — onderstaande punten zijn bewust
uitgesteld, maar moeten vóór of zodra er echte historiek is opgepakt. Volgorde is aanbevolen
prioriteit.

| # | Onderwerp | Status |
|---|-----------|--------|
| ~~**1**~~ | ~~**Choice-opties bewerken**~~ | **Afgerond** — blokkeren bij metingen in gebruik; legacy-label in rapportage. |
| ~~**2**~~ | ~~**Correctie-UI**~~ | **Afgerond** — backoffice `/esg/measurements`: Corrigeren-modal, append-only nieuwe rij, keten oorspronkelijk → correctie zichtbaar. |
| ~~**3**~~ | ~~**`multi_choice`-indicatortype**~~ | **Afgerond** — enum + `options`, checkbox-portaal, `value_json` als `string[]`, validatie, rapportage, optie-bescherming. |

**Correcties:** append-only — een correctie is een **nieuwe** rij met
`corrects_measurement_id`; de oorspronkelijke meting blijft ongewijzigd. Backoffice: knop
**Corrigeren** op oorspronkelijke rijen; correctierij toont pill + “Vervangt [waarde]”.

**Niet in deze lijst (breedere fase 2):** `GET /api/v1/esg/measurements`, dashboards/KPI's —
zie §5b.5. List-export CSV/print: §Rapporten.

---

## 5c. IoT Connect

**Doel:** hardware-onafhankelijke sensor-ingest. WinProx is geen IoT-platform: de gateway
stuurt events; WinProx zet die om in workflow.

### Plannen
- **Facility:** IoT Connect aan (`has_iot_module`) — alleen **alarm → Issue → Task**.
- **Corporate:** idem + **measurement → ESG-meting** (vereist ook `has_esg_module`).
- Time/trial: IoT uit (tenzij platform-toggle).

### Beheer (`/iot`)
- Gateways (token éénmalig tonen), sensoren (external_id → location/unit, optioneel ESG-indicator),
  alarmregels (operator/threshold/team/prio/tekst), recente events.
- Alleen **admin**; module via plan-entitlements of Platform → Tenants toggle.

### Ingest
- `POST /api/v1/iot/events` — gateway-token (`X-WinProx-Iot-Key` / Bearer), **buiten** full
  Sanctum `api.access` (Facility kan dus wel ingesten). Zie `docs/api/iot.md`.
- Events in `iot_events` (geen time-series dump): status processed/ignored/deduped/failed.
- Alarms: `IssueSource::Iot`, direct goedgekeurd; dedup zolang open taak bestaat voor dezelfde regel.
- Measurements: `esg_measurements.task_id` mag `null` (sensorpad); threshold follow-up blijft werken.

### Help / FAQ / marketing
- FAQ-item `iot` + help-chat patronen; page-help `iot.index`; handleiding-hoofdstuk.
- Marketing: `/features/iot`, about-link, sitemap/`llms.txt`/`llms-full.txt`, abonnementstatusregel.

---

## 5d. Sense

**Doel:** per lokaal temperatuur, luchtvochtigheid, CO₂ en VOC-index tonen (D1S). Geen melding, geen taak. Aandacht op het beginscherm als een waarde onder of boven de band zit, zolang die meting jonger is dan 12 uur (`sense.attention_max_hours`). Daarna, en als de laatste meting binnen de band zit en het scherm 15 minuten niets stuurt, staat er dat er geen meting is.

- Geen apart menu. Op **Scherminstellingen** zet de beheerder Sense aan voor een D1S, op een lokaal of op een Clock Point. Een D1 blijft uit. Checkmate ziet de pagina niet. De koppelcode van een lokaal wordt aanvaard door het D1S, dat die code naar de prikklok-koppeling stuurt.

- **Zonder gekoppeld scherm** toont Scherminstellingen (lokaal en Clock Point) alleen Koppelen met één uitlegzin; Sense, schermuren, geluid, screensaver en QR verschijnen pas na het koppelen. Een D1S koppelt, en daarna zet de beheerder Sense aan; het toestel post zijn metingen met de klok-sleutel. De instel-Actions, ook Sense aanzetten, weigeren met `display_not_linked` (ook via een oude open pagina). Bewaarde waarden en foto's blijven staan. De knop in de lijst heet dan **Scherm koppelen**. Een unit verwijderen wist ook de screensaverfoto's van haar scherm; `php artisan winprox:prune-screen-images` toont weesbestanden en wist ze met `--force`.
- **Medewerkers (Instellingen → Je organisatie, standaard aan):** *Medewerkers zien sensormetingen* geeft het Sense-kader op het beginscherm en de meetlijst (export, afdrukken), alleen voor hun locaties. *Medewerkers beheren schermen* geeft koppelen (Toestel toevoegen) en Scherminstellingen van lokaal en Clock Point, ook Sense en grenzen; zet ook de metingen aan. Metingen uit zet beheren mee uit. Camerafoto's opvragen blijft beheerder; het blok is voor medewerkers verborgen.
- **Metingen** op die kaart opent de opgeslagen waarden. De filters (locatie, scherm, periode, **Alarmen**) staan op één lijn. Een cijfer buiten de grenzen van dat scherm staat vet en rood. **Alarmen** toont alleen die rijen. Periode hoogstens 31 dagen. **Download rapport**: Excel en afdrukken, maximaal 5.000 rijen, de nieuwste eerst.
- Eén punt per scherm dat Sense aan heeft, op een lokaal of op een Clock Point. De kaart toont de unitnaam, of de locatienaam bij een site-unit, of de naam van het Clock Point. Zwarte kaart, dezelfde verzadigde kleuren als het lcd. Uit zetten bewaart de grenzen.
- Temperatuur en vocht volgen de jaarhelft (Europe/Brussels): zomer 1 mei–30 september (22 / 24 / 26 °C, vocht 30 / 50 / 70 %), winter 1 oktober–30 april (20 / 21 / 24 °C, vocht 40 / 50 / 60 %). `winprox:sense-sync-season` om 00:05, en opnieuw bij openen van Sense of het beginscherm. Een tik op Winter of Zomer blijft tot de volgende grens. Streef is geen alarm. CO₂-bovengrens start op 900 ppm.
- Correctie per Sense-scherm (onder Winter/Zomer): temperatuur -5 tot +5 °C (standaard -1,0) en vochtigheid -10 tot +10 % (standaard +4,0), nagemeten tegen drie sensoren op 8 december 2026. De D1S telt de temperatuurcorrectie op, rekent de relatieve vochtigheid om (zelfde waterdamp, Magnus) en telt daarna de vochtcorrectie erbij, vóór scherm, meting naar WinProx en alarmpiep. In de ping als `sense.temperature_offset` en `sense.humidity_offset`.
- VOC-index (SGP40, 1–500, geen µg/m³): groen tot 100, geel tot 150, oranje tot 250, daarna rood. 100 is het 24-uurgemiddelde van de sensor, geen gezondheidsgrens. Aandacht pas boven 150 én 30 minuten volgehouden.
- De kaart toont temperatuur van 12 tot 34 (daarbuiten `12-` / `34+`), vocht van 30 tot 80 % (`30%-` / `80%+`) en CO₂ van 400 tot 1.600 met 900 in het midden (`400-` / `1.600+`). De opgeslagen meting blijft de echte waarde. De streefwaarde staat op een tweede regel, zodat 20 en 21 niet op elkaar liggen.
- De grenzen staan op **Scherminstellingen** van het scherm dat Sense aan heeft. Een D1 (lokaal of Clock Point) heeft geen klimaat. Een D1S wel, op die pagina, als zwarte kaart. Het menu Plaatsen → Sense is weg. Een alarm op het beginscherm opent de metingen van dat scherm, met **Alarmen** aan. Zonder alarm opent één kaart dezelfde pagina, zonder dat filter.
- Onder die kaart kiest de beheerder de taal van de woorden op het scherm (Te koud, Optimaal, …): `nl`, `en`, `fr`, `de`, `es`, `it`. Standaard Nederlands. De titels in de kaders blijven het beeld.
- `POST /api/v1/sense/readings` met `X-WinProx-Sense-Key` (`wpsense_…`). Zie `docs/api/sense.md`.
- Opnames van een camera horen hier niet bij.

---

## 5e. Camera

Een camera hoort bij een **unit** of bij een **Clock Point**. De gewone vorm is de **camera in de doos** van een klokscherm (Trace): ze schrijft zich in via het scherm, op dezelfde plek als dat scherm (Clock Point of Unit). Een scherm of camera die bij een Clock Point hoort, staat niet nog eens bij het lokaal. Serienummer en MAC staan op scherm- en camerapagina's allebei, op dezelfde manier. De firmware van de XIAO hoort niet bij deze laag.

- Op de locatie, bij de unit: knop **Camera**, alleen voor een beheerder. Die pagina legt de camera in de doos uit en toont haar foto's. Een oude losse camera (koppelcode, doorsturen, kaart) krijgt daar alleen nog **Loskoppelen**. Checkmate ziet de pagina niet (`cameras.show` staat buiten de Checkmate-whitelist).
- **Plaatsen → Camera's** (`cameras.index`, zelfde lijst als Units, camera-icoon): alle camera's van de tenant, filter op locatie. Een beheerder opent bij een unit `cameras.show` en bij een Clock Point het scherm van die prikklok. Onder Instellingen, bij de organisatie, zet `camera_photos_staff_enabled` (standaard uit) aan dat een medewerker de lijst en de beelden ziet, alleen voor haar locaties. Zij opent `cameras.images`. Koppelen en wissen blijft voor de beheerder (`CameraPolicy::requestPhotos`). Op de scherminstellingen is het fotoblok voor medewerkers verborgen.
- **Inschrijven (doos):** in de doos zitten een klokscherm (D1 of D1S, dezelfde firmware) en een camera. Eerst verbindt het scherm rustig met wifi. Daarna vraagt het **Camera verbinden?** Alleen bij ja gaat Bluetooth aan en krijgt de camera het wifiwachtwoord. Beide onthouden het. Het wachtwoord gaat niet via WinProx en niet in het auditlog. Elke camera maakt zelf een P-256-sleutelpaar; het scherm haalt een eenmalig ticket (10 min) en de camera schrijft zich in met een handtekening (`EnrollBoxCameraAction`). De camera-ID (`ABCD-1234`) komt uit haar publieke sleutel. Online bevestigen koppelt het scherm en meteen ook de camera, aan dezelfde tenant en aan dat scherm. Een nieuwe camera in dezelfde doos vraagt opnieuw of ze mag verbinden en neemt dan de plaats van de vorige over. De oude koppeling op MAC-adres is weg.
- **Camera vervangen (Clock Point):** een nieuwe camera in de doos steken is technisch werk en gebeurt alleen door een technieker van WinProx. WinProx heeft geen aparte techniekerrol: de technieker is de superuser, in de supportweergave van de tenant (`ClockPointPolicy::manageDisplay` laat hem de scherminstellingen openen). Op de scherminstellingen van het Clock Point staat bij de gekoppelde camera de knop **Camera vervangen**, alleen voor wie `CameraPolicy::replace` heeft (superuser in de tenantcontext; niet Checkmate). Een tenantbeheerder ziet de knop niet en krijgt 403; hij ziet alleen de status (gekoppeld, laatst gezien, of **Wacht op een nieuwe camera**) en de zin dat een technieker van WinProx de camera vervangt. Het bevestigingsvenster richt zich tot de technieker: de huidige camera wordt losgekoppeld, zet daarna de nieuwe camera aan in de doos, het scherm geeft haar automatisch wifi en een ticket, volg de status bij de camera op deze pagina of in Platform → Toestellen. Bevestigen roept `UnlinkCameraAction` aan (audit `camera.unlinked`). Het scherm blijft gekoppeld; de ping geeft daarna `camera_share: true` (`BoxCameraShareAction`), zodat de nieuwe camera zich kan inschrijven. Tot dan toont de pagina bij de camera **Wacht op een nieuwe camera**; na de inschrijving staat ze er weer met **laatst gezien**. Ook **Loskoppelen** op `cameras.show` voor een box-camera (eigen sleutel) op een unit valt onder `CameraPolicy::unlink` = `replace`; een oude camera via koppelcode blijft loskoppelbaar door de beheerder (`update`).
- **Opnames:** de camera kijkt alleen binnen de schermuren van haar Clock Point of Unit (`on_from`/`on_until` in `GET /api/v1/cameras/status`; leeg = altijd). Ze fotografeert als er een mens in beeld komt (niet alleen bij een gezicht). Geen film, geen herkenning, geen livebeeld, geen naam.
- **Versleuteld:** elke foto gaat meteen versleuteld naar WinProx (`POST /api/v1/cameras/box-photos`, ECDH P-256 + AES-256-GCM voor de publieke sleutel van de server, `camera.photo_key_path`). Geen SD-kaart in deze flow. De server bewaart het versleutelde bestand en opent het alleen in het geheugen bij bekijken. Onversleuteld wordt geweigerd (`409 not_encrypted`).
- **Bekijken (`BoxPhotos`):** kies een dag en eventueel een uur; de lijsten tonen alleen dagen en uren met foto's. De foto's staan per dag in rijen kleine tegels (4:3, liggend), zoals het fotoalbum. Een klik opent de foto op ware grootte; bladeren met de pijltjes of de pijltoetsen. Elke zoekopdracht en elke bekeken foto staat in de audit (`camera.photos_searched`, `camera.photo_viewed`). **Verwijder foto's** wist de getoonde periode, alleen een beheerder, met audit (`camera.photos_deleted`).
- **Bewaring:** **7 dagen** (`camera.box_retention_days`) en per camera hooguit `camera.box_max_photos` (4.000; de oudste eerst weg), via `winprox:retention-prune`. Wissen van de unit of de tenant verwijdert de bestanden ook. Een oude losse camera met doorsturen houdt `camera.retention_days` (30 dagen).
- **Platform → Toestellen (superuser):** per camera een wifi-status die elke 5 s vanzelf ververst (eigen component `CameraWifiStatus`, logica in `ResolveCameraStatusesAction`): **Online, gekoppeld** (contact in de laatste 2 minuten, met camera-ID, Clock Point of unit en tenant), **Op wifi, wacht op koppeling** (de camera vraagt op haar MAC `GET /api/v1/cameras/card/{mac}` maar heeft nog geen `camera_key`), **Offline sinds …** of **Nog nooit gezien**. Telkens met het tijdstip van het laatste contact (het jongste van `cameras.last_seen_at` en `hardware_devices.last_seen_at`). **Bluetooth** (één minuut, handmatige test van de wifi-overdracht) en **Cameratest** via wifi: **Zet camera aan** (kijkt tot er iemand in beeld is, dan drie JPEG's) en **Bekijk het beeld** (één stil beeld). Bovenaan per organisatie hoeveel camerafoto's er op de server staan en hoeveel GB (`ListCameraPhotoUsageAction`, kolom `camera_photos.bytes`). Knop **CAM OV3660** flasht de camera via USB, met een teller tijdens het flashen. Wifi via USB, **Kaart** en **Testfoto** staan niet meer in Toestellen: de camera in de doos heeft geen kaart en krijgt wifi van het scherm. **Camera ontkoppelen** haalt haar van het scherm: de sleutel gaat weg, de foto's van die plek blijven, en dezelfde camera kan daarna aan een andere prikklok. **Aan scherm koppelen** maakt een camera die nog ergens hangt eerst daar los.
- **Updates op afstand (camera):** sinds 14 december 2026 krijgt ook de camera in de doos OTA, zoals de prikklok (WINPROX_RULES.md §17: alleen nog toestellen met OTA). Variant `camera` (`FirmwareVariant::Camera`, grootste beeld `ota.max_size_camera` = 0x300000). De statuscheck is haar ping: `RecordHardwareDevicePingAction` op het camera-toestel (MAC = `cameras.device_hint`) en `BuildOtaPingPayloadAction` zonder schermteksten. Download via `GET /api/v1/cameras/firmware/{release}/{device}` (ondertekend, camerasleutel, MAC). Uitrol, testtoestellen, noodrem en Nu bijwerken zijn dezelfde als bij de prikklok (`HardwareDevice::OTA_TYPES`). De eerste versie met OTA gaat via USB (flash.json met de modelpartities, `FlashLayout`).
- API: `POST /api/v1/time/clock-displays/camera-ticket`, `POST /api/v1/cameras/enroll`, `GET /api/v1/cameras/status`, `GET /api/v1/cameras/firmware/{release}/{device}`, `POST /api/v1/cameras/box-photos` met `X-WinProx-Camera-Key`; de oude losse camera nog `POST /api/v1/cameras/claim`, `GET /api/v1/cameras/claim-status/{token}` en `POST /api/v1/cameras/photos`. Zie `docs/api/camera.md`.
- Geen melding, geen taak, geen mail, niet op het QR-portaal.

---

## 5g. Time (prikklok) & RSZ-aanwezigheid (CIAO)

**Status specificatie:** vastgelegd in `WINPROX_RULES.md` §4.5. **Implementatie golf 1:**
datamodel + enqueue + RSZ-client + settings/worker/location-UI + Pest-tests.
**Golf 2:** scope `CiaoConstruction` + zelfde mapping/UI achter flag
`rsz.construction_scope_enabled` (default uit tot RSZ-bouwspecs live).

**Doel:** optionele compliance-laag op **Time**: realtime IN/OUT (+ pauzes) doorsturen naar
RSZ **Check In and Out at Work** (`presenceRegistration`), via dezelfde Clock Point-QR-flow.
Facility-kern (melding → taken) blijft; dit is **geen** aparte schoonmaak-/bouw-app en **geen**
productsector op `Tenant`.

### 5g.1 Bestaande Time-basis (behouden)
- Module `has_time_module`; Clock Point QR; `WorkShift` / `WorkBreak`; aanwezigheid, urenstaat,
  export; events `time.shift.started` / `time.shift.ended`. Een Clock Point hoort bij een
  locatie en optioneel bij een unit (het lokaal waar de klok hangt). Een prik bewaart
  `clock_in_clock_point_id` / `clock_out_clock_point_id`. Het lokaal later wijzigen
  herschrijft die prik niet.
- **Mijn overzicht** op het Clock Point-portaal (beslist 19 dec 2026; `ShowWorkerOverviewAction`): met
  uurrooster en niet op Checkmate heet de tegel zo en staan boven de geklokte uren kaders, alleen van de
  uitvoerder zelf en alleen lezen. **Mijn uren** = kolom Vandaag bij Overuren; **Mijn recup** = kolom
  Totaal (overuren en recup zijn één pot), met de nog te komen recup erbij; **Mijn verlof** = resterend
  dit jaar (tik opent Verlof / Afwezigheid, zonder recht "Nog niet ingesteld"); **Mijn ziekte** en een
  kader per ander afwezigheidstype (alleen als er dagen zijn) = gepubliceerde roosterdagen van dit
  kalenderjaar, hele dag 1, halve dag of blok met uren 0,5, hoogstens 1 per datum, ook weekenddagen.
  Een tik op Mijn uren of Mijn recup toont de opbouw (`WorkerRecupBalanceAction::untilToday`) als lijst.
- **Mijn uren** (tegel zonder uurrooster en op Checkmate; anders het onderste deel van Mijn overzicht). Toont **alleen de eigen**
  dagen van de gekozen maand (eerste inklok, laatste uitklok, pauze, gewerkte tijd;
  meerdere prikken per dag samengevoegd). Vorige/volgende maand; geen correctie,
  geen export, geen uren van collega's. Geen extra QR.
- **Minimumpauze per team** (`internal_teams.required_break_minutes`, leeg/0 = uit).
  Bij uitklokken, force-close en auto-close: `total_break_minutes = max(geklokte pauzes,
  teamminimum)` als de dienst **minstens 4 uur** duurt (bruto inklok→uitklok) én
  langer dan dat minimum. Diensten korter dan 4 uur krijgen geen automatische teampauze.
  Geen `WorkBreak`-rij en **geen** CIAO IN/OUT voor het toegepaste minimum (alleen
  urenstaat). Live pauze die al ≥ het minimum is blijft staan. Op Time → Uren:
  beheerder kan het minimum één klik toepassen (audit `work_shift.required_break_applied`)
  of pauzeminuten corrigeren. Een geklokte pauze staat op Uren zodra ze start,
  ook bij een nog open dienst (tijden en minuten). `total_break_minutes` wordt
  pas bij sluiten vastgezet. Per dienst één pauze: na start (ook als die al
  gestopt is, ook bij inklokken op verlof) verdwijnt op het portaal
  "Vergeet je pauze niet" en de knop voor een tweede pauze. API: `POST /api/v1/time/work-shifts/{id}/apply-required-break`;
  `GET /api/v1/teams` bevat `required_break_minutes`.
- **Shift-drempels per team** (alleen Facility Time, niet Checkmate): `long_shift_hours`
  (standaard 10, alarm Lange shift) en `stale_shift_hours` (standaard 16, max. 24,
  automatisch sluiten). Kalenderuren sinds inklok. De taak loopt elke vijf minuten.
  Een dienst die daarbij mislukt, houdt de andere niet tegen. Lange-shift-drempel
  moet lager zijn dan auto-close. Beheerder én medewerker mogen wijzigen. Checkmate
  blijft de globale `config/time.php`-waarden gebruiken.
- **Shift corrigeren** (Time → Uren, admin): inklok, uitklok en pauze met verplichte
  reden (`work_shift.corrected`). Medewerkers ook als de tenant
  `time_employee_shift_corrections` aanzet (Instellingen → Organisatie, standaard uit,
  niet op Checkmate), en dan alleen voor uitvoerders die ze zien (`WorkShiftPolicy::correct`). Uitklok **leeg** laten heropent de dienst (foutieve
  uitklok). Geweigerd als die uitvoerder al een andere open dienst heeft. Geen extra
  CIAO IN/OUT.
- **Weekweergave** (Time → Uren, knop **Lijst | Week**, `?view=week&week=YYYY-MM-DD`): alleen voor
  één gekozen uitvoerder (zonder uitvoerder: melding om er een te kiezen). Maandag–zondag × 00–23 uur;
  per dienst een blok van in- tot uitklok (open dienst tot nu, amber), pauzes gearceerd, geplande
  dienst als dikkere stippellijn met 60% witte vulling (als het uurrooster aan staat). De uurkolom is smal en gecentreerd. Nachtdienst wordt over twee dagen verdeeld;
  dagtotaal telt bij de dag van inklokken (zoals lijst en export). Een hele-dagcode (verlof) staat op dezelfde regel als het dagtotaal, zodat de dagkop even hoog blijft. Totaal per dag en week; scrollt naar
  het eerste uur. De filter van Lijst en Week staat op twee lijnen: boven de periode, de schakelaar Weekends (alleen in Week) en toepassen, onder team, uitvoerder en clock point.
  Weekendwerk is altijd zichtbaar: de lijst en het rapport (export/print) tonen elke dienst, ook op za/zo. De schakelaar Weekends staat alleen in Week en verbergt daar standaard een lege zaterdag en zondag; een weekenddag met een dienst blijft staan. Een nachtdienst die op vrijdag inklokt telt bij vrijdag.
  Manueel inklokken en het rapport staan in een blauw kader rechts van Minimum bezetting.
  Elk uur is 1,25 rem hoog, zodat een dag meer op het scherm past. Klik op een blok = Corrigeren (gesloten, Policy `correct`) of Shift sluiten (open).
  Bron: `BuildWorkShiftWeekGridAction::handle(int $tenantId, int $workerId, string $cursor, ?int $clockPointId, bool $includeWeekends = true)`.
  Export en Afdrukken blijven op de lijst.
- **Urenkaart:** Time → Uren opent op vandaag (van = tot). Bij alle uitvoerders opent een klik op de naam het weekoverzicht van die persoon, in de week van die dienst. Per dienst vijf kolommen (medewerker+team,
  gewerkt+pauze, datum+gepland, in/uit-registraties, status+Corrigeren).
  Verplaatsingen, werkbezoeken en taken staan onder die rij.
- **Aanwezigheid → Uren:** klik op een uitvoerder (board, teams, locaties, zoek,
  alarmen) opent Time → Uren gefilterd op die persoon, laatste drie weken.
- **Evacuatielijst** (optioneel, Instellingen → Prikklok-beveiliging, **standaard aan**)
  op het Clock Point-portaal (na aanmelden, tegel met brandicoon).
  Toont alle open shifts (uitvoerders én collega's/admin met prikklok-profiel), per
  locatie met de **nieuwste inklokking bovenaan**. Eerst
  aanvinken dat de raadpleging uitzonderlijk is en wordt gelogd (voornaam, naam,
  datum/uur → `time.roster.viewed`). Raadplegingen **vandaag** lichten **Aandacht**
  op (Time → Aanwezigheid én dashboard). Time → Alarmen toont de **volledige**
  raadpleeglijst (datum + uur, nieuwste bovenaan); die valt niet weg na een dag.
  Geen extra QR.
- **Ingeklokt tijdens afwezigheid:** een open shift waarvan de inklok (Europe/Brussels) op
  een volledige verlof-, recup- of ziektedag valt, of binnen een getimed blok van die soort
  (`[start, einde)`), of op een Belgische feestdag die voor de tenant geen gewone werkdag is
  (afgeleide standaard of opgeslagen afspraak; effect `none` telt niet, een vervangingsdag
  telt niet). Dat telt mee in de bestaande tegel **Time-aandacht** (geen tweede tegel) en
  in Time → Alarmen, filter Afwezigheid. Time → Aanwezigheid zet een uitroepteken en de
  melding (verlof, recup, ziekte of feestdag) bij die uitvoerder. Op het gsm-portaal
  kleurt het groene inklokblok rood, met die melding zichtbaar. Na uitklokken valt de
  melding weg.
- Worker zonder login (naam + icoon, of PIN als die in Instellingen aan staat).
  Staat PIN aan, dan vraagt een nieuwe gsm **geen icoon**: naam, daarna pincode
  (twee keer als die nog niet bestaat), ook als de uitvoerder nog geen icoon heeft.
  **Passkey/biometrie (optioneel; per tenant aan/uit via Instellingen →
  Prikklok-beveiliging, standaard aan):** na een geslaagde icoon/PIN-aanmelding
  biedt het portaal op die gsm een passkey aan (WebAuthn — vingerafdruk, gezicht
  of toestelcode; de gsm kiest). Daarna staat **Aanmelden met biometrie** bovenaan
  de verificatie; icoon/PIN blijft de fallback. De credential bewijst controle
  over de eigen gsm en vervangt de QR-scan niet als aanwezigheidsbewijs; enkel
  de publieke sleutel wordt bewaard, geen biometrische data. Beheer trekt alle
  passkeys van een uitvoerder in via Personen → Teams → Bewerken →
  **Passkey verwijderen**; daarna kan opnieuw worden ingeschreven na icoon/PIN.
  **één gsm per uitvoerder**
  (koppeling bij eerste geslaagde Clock Point-aanmelding; ander toestel weigeren + audit
  tot beheer/teamleader vrijgeeft). Na vrijgave claimt een nog open sessie die gsm
  niet opnieuw; de volgende aanmelding koppelt het toestel waarmee wordt aangemeld.
  één open shift;
  hops tussen Clock Points (alarm bij hop < 5 min). **Aanmelden klokt niet vanzelf in.**
  **In-/uitklokken en verplaatsen** op een vaste prikklok vereisen een **verse QR-scan**
  (volle page-load van de sticker of de wisselende klokscherm-QR, één prik, ~10 min).
  De in-portal scan-knop markeert haar navigatie (`?scan_punch=`); na een positieve
  scan voert het portaal die prik meteen uit — geen tweede tik op dezelfde knop.
  De aanmeldlink (`/cp/{token}`) en het startscherm-icoon openen hetzelfde portaal
  zonder die scan. Checkmate klokt in en uit vanuit dat icoon zonder scan; een scan
  blijft ook daar een prik. Een open tab of `wire:poll` volstaat niet. Een bladwijzer
  van de sticker-URL telt nog als scan. Pauzes en uren blijven na aanmelden mogelijk
  zonder nieuwe scan; de evacuatielijst ook, maar alleen als die in Instellingen aanstaat.
  **GPS vragen bij in- en uitklokken** (standaard uit): aan = portaal-inklok alleen
  met een GPS-positie (controle waar de uitvoerder was). Zonder signaal geen inklok.
  Uit = het portaal vraagt geen locatietoestemming bij openen of aanmelden.
  GPS-werkbezoeken vragen de positie wel, omdat Start werk die nodig heeft.
  Uitklokken blijft zonder die poort; coördinaten worden bewaard als ze er zijn.
  API `POST /time/clock-in` (bron API) koppelt **geen** gsm en eist deze positie niet.
  Beheerder en medewerker kunnen een uitvoerder **manueel inklokken** op een Clock Point
  (knop in de Time-balk naast Minimum bezetting, op Aanwezigheid en op Geklokte uren)
  (`ClockSource::Admin`, `POST /api/v1/time/manual-clock-in`): geen gsm-koppeling, verplichte
  reden in het auditlog (`work_shift.manual_clock_in`), pil **Manueel ingeklokt**. Uitklokken
  later via Clock Point-QR of Shift sluiten. Geen terugwerkende gesloten dienst in deze slice.
  **Inklokken vanuit beheer** (Instellingen → Prikklok-beveiliging, standaard uit): beheerder
  en medewerker met een prikklok-team klokken zichzelf in vanuit de zijbalk na e-mail en
  wachtwoord (`ClockSource::Backoffice`). Geen gsm-koppeling en geen GPS-poort. Naast
  Inklokken/Uitklokken staat Pauze nemen / Pauze eindigen. Na Inklokken of Uitklokken
  ververst de pagina, zodat het dashboard de aanwezigheid meteen juist toont. De
  sessieknop in de zijbalk heet Afmelden.
  **Externe uitvoerders toestaan** (Instellingen → Prikklok-beveiliging, standaard uit,
  `time_allow_external_workers`): uit = de uitvoerder-popup (Personen → Teams) verbergt het
  vakje Externe uitvoerder en de bedrijfsnaam. Bestaande externe uitvoerders blijven extern
  (Ext-badge blijft); opslaan wist die gegevens niet.

### 5g.6 GPS-werkbezoeken (veld, optioneel)

**Invariant (hard, niet heronderhandelen):** `WorkShift` = paid/workday time.
`WorkVisit` = verified work at a customer location, or at a unit with its own pin.

- Locatie = klant (contract). GPS-pin op de locatie (`locations.latitude` /
  `longitude`) = ter plaatse bij de klant. Unit met vaste pin (`units.latitude` /
  `longitude`) = fysiek gebouw/voertuig. Units zonder pin = meldingen/taken
  (geen eigen Start werk). `unit_gps_reports` mag de pin **nooit** muteren.
  Locatie-pin zetten: Locaties → bewerken (GPS-veld met Google Maps-icoon;
  plakken als `lat, lng`; zichtbaar bij Time + GPS-werkbezoeken of CIAO).
  Unit-pin: Locaties → unit bewerken → **Geavanceerde portaal-opties**
  (zelfde Maps-icoon en plakveld).
- Tenant-vlag `time_gps_visits` (alleen met Time). Straal default `config('time.gps_visit_radius_meters')` (50 m; min 10, max 2000).
- **Inklokken:** opent `WorkShift` via de Clock Point-QR (algemeen aanmeldpunt). Geen
  `unit_id`, geen `WorkVisit`, geen straalcontrole. Staat GPS-bij-inklokken aan, dan
  weigert de portaal-inklok zonder GPS-positie. Een dienst met nul bezoeken is geldig.
- **Werk starten:** GPS **verplicht**; controle in `StartWorkVisitAction` op het klikmoment
  (niet de eerder getoonde lijst). Doel is een locatie-pin of een unit-pin; uitvoerder
  `canClockAt` die klant-locatie, afstand ≤ straal. Bezoek op locatie-pin slaat
  `unit_id` null op. Geen open dienst → geen bezoek.
- **Werk stoppen / wissel A→B:** altijd OUT A daarna IN B (één transactie). CIAO volgt die events.
- **Uitklokken:** mag geografisch overal (zelfde Clock Point-portal). Open visit altijd eerst
  netjes sluiten (CIAO OUT). Zelfde pad bij force-close en auto-close.
- CIAO met vlag aan: clock in/out enqueue **niet**; visit start/end wel. Pauzes tijdens een
  bezoek blijven het bestaande OUT/IN. placeOfWork = gsm-coords, unit-pin of locatie-pin;
  DDT blijft op de locatie (klant).
- Publieke winprox.app-homepage doet **geen** GPS-voorstel van bedrijven.
- **Clock Point na inklokken (Time + GPS-werkbezoeken):** donkere **Nu**-kaart
  (wie, status, één primaire actie; uitklokken/afmelden onder Meer). Daarna
  kaart **Waar moet ik vandaag naartoe** = waar de uitvoerder *vandaag* naartoe
  moet, **alleen locaties**, als tijdlijn (hier / volgende / geweest / later).
  Volgende stop toont adres + Navigeer.
  Waarschuwing als GPS uitstaat op de gsm, **alleen** als er bestemmingen zijn.
  Bron: open teamtaken met `scheduled_for`
  of `due_at` vandaag (inspectiestops tellen mee voor de locatie, niet als
  unit-rijen) + optioneel de gepubliceerde roostercel van vandaag met `unit_id`.
  Locaties staan in **inspectieronde-stopvolgorde** (eerste keer dat de locatie
  in de ronde voorkomt), niet alfabetisch. Overige dated teamtaken en rooster
  komen daarna. Eerste inspectieronde-cyclus krijgt die datums uit `recurrence_next_due_at`; een
  bestaande undated ronde-taak telt mee als `recurrence_next_due_at` vandaag is.
  **Geen** overige undated open taken (die blijven onder Open taken).
  Inspectierondes staan onder **Open taken**: omschrijving, prio/status, volgende
  stop; knop **Unit check** alleen met open `WorkVisit` op die locatie (zelfde
  regel als teamtaken). De volledige unit check (OK / Niet OK / overslaan +
  optionele opmerking/foto’s + rondevoortgang) opent na die knop. **Start werk**
  één keer per locatie (locatie-pin), alleen binnen de
  bestaande GPS-straal via `StartWorkVisitAction`. **Teamtaken** starten en
  afronden op Clock Point met optionele notitie
  en foto’s, zolang er een open `WorkVisit` is op de klantlocatie van de
  taak — het bezoek vervangt de unit-sticker. **Inspectiestops** (unit check
  OK / Niet OK / overslaan) idem ter plaatse, in stopvolgorde; unit-QR blijft
  het pad zonder GPS-bezoek. Navigeren maakt geen `WorkVisit` en geen CIAO.
  **Zoek werkplek in de buurt** stelt gepinde units voor, en locaties met pin als
  daar geen nabije unit was. De knop verdwijnt zodra **Start werk** zichtbaar is
  (ter plaatse, of na een zoekresultaat). Een dienst met nul bezoeken blijft geldig.
  Tijdens een open werkbezoek toont de **Nu**-kaart (geen groene flash
  “Werkbezoek gestart”) waar je ter plaatse bent en de **volgende locatie**.
  Nog open werk hier: handel hier af. Klaar hier: “Werk hier is klaar” +
  volgende stop. Geen volgende locatie: geen extra stopregel. Die status
  staat op de Nu-kaart, niet alleen bij Open taken.
- **Beheer:** Werk → **Werkbezoeken** (alleen in het menu als er minstens één bezoek is) toont de historiek (periode, uitvoerder, locatie,
  open/afgesloten), één kader per uitvoerder per dag met duur per locatie. Time → **Aanwezigheid** toont het
  open werkbezoek (locatie · unit).
  Time → **Uren** toont de historiek per dienst (start–einde per unit). CIAO-scherm
  is geen werkbezoek-historiek (alleen RSZ-inzendingen).

### 5g.2 Golf 1 — CIAO schoonmaak (`CiaoCleaning`)
- Voor organisaties die schoonmaak/onderhoud **onroerend voor derden** doen onder Aangifte van
  werken / 30bis-drempels (wettelijke scope; copy in product_docs, niet als `tenant.sector`).
- Vereiste data: tenant **KBO-nummer** (FR: BCE, EN: CBE; of foreign VAT); worker
  **NISS/SSIN**; per werkplaats **DDT-ref** (`contractual_relationship_reference`) +
  placeOfWork (adres of coords) op Location en/of Clock Point.
- Events: zonder GPS-bezoeken: clock in → IN; break start → OUT; break end → IN; clock out →
  OUT. Met GPS-bezoeken: visit start → IN; visit end → OUT (clock in/out geen CIAO). Realtime
  queue; submission-log + validity/remarks raadplegen.
- UI: Instellingen (CIAO-kader onderaan, grijs tot aanvraag via info@winprox.app;
  superuser zet aan op Platform → Tenants — Time gaat mee aan, **geen** Corporate-eis;
  daarna enkel **KBO-nummer** — technische RSZ-credentials op het WinProx-platform), Time → **CIAO**
  (status/fouten + opnieuw), Personen/Locaties (NISS, DDT). **Download rapport** (CSV/print)
  op Time → CIAO. Geslaagde inzendingen ouder dan **12 maanden** (config
  `RETENTION_PRESENCE_SUBMISSIONS_MONTHS`) worden dagelijks mee opgeruimd via
  `winprox:retention-prune`; mislukt/wachtrij/overgeslagen blijven. Officiële
  registratie = RSZ.
- **Niet in golf 1:** Checkinatwork (CAW)-API, Construbadge-hardware, Dimona/payroll, vlees-CAW.
- **Sociaal secretariaat:** de uren van de dienst geeft de klant door aan het secretariaat. Geen Dimona, geen loonberekening. Het klantbezoek blijft de CIAO-aanwezigheid.

### 5g.3 Golf 2 — CIAO bouw (`CiaoConstruction`)
- Zelfde pijplijn/client; scope + UI-optie achter `RSZ_CONSTRUCTION_SCOPE_ENABLED`
  (default uit). Mapping = schoonmaak (IN/OUT + pauzes) tot RSZ bouw/beton-specs anders eisen
  (streefdatum 1 apr 2027, drempel o.a. ≥ €500k excl. btw).
- Geen CAW-webservice; geen belofte “automatic update zonder release”.

### 5g.4 Architectuur / billing
- Actions + jobs alleen; zie §4.5 regels. Webhooks:
  `time.presence.submitted` / `time.presence.failed` / `time.presence.skipped` (geen NISS in payload);
  `time.visit.started` / `time.visit.ended`;
  `time.schedule.saved` / `time.schedule.copied` / `time.schedule.published` / `time.shift_type.saved` / `time.shift_type.hours_applied`;
  `time.balance_checkpoint.saved` / `time.balance_checkpoint.deleted`;
  `time.payroll_code.saved` / `time.schedule.payroll_codes_set` (looncodes).
- Billing: CIAO zit in de jaarprijs (op aanvraag); geen los CIAO-only-plan zonder Time.
  Product_docs + FAQ bij implementatie (alle locales).

### 5g.5 Uurrooster (golf 1 + golf 2)

**Doel:** geplande diensten per uitvoerder, los van geklokte `WorkShift`. Excel-achtige grid
(Jspreadsheet CE): codes (shifttypes) of vrije tijd `07:00-15:00`. Eén cel per uitvoerder per dag
blijft direct typen; **meerdere blokken per dag** (bijv. `07:00-10:00` én `18:00-20:00`) bewerk je
via de **Dag bewerken**-knop → `SavePlannedDayAction` (id-aware sync: bestaande blokken updaten op
id, nieuwe aanmaken, weggelaten verwijderen — nooit de hele dag opnieuw). Een multi-blok-cel toont
een samenvatting (`0700-1000 · 1800-2000`, bij gedeeltelijke afwezigheid bv.
`0700-1000 · ZIEK`) — scheiding met ` · ` zodat kopiëren/plakken één cel blijft en de
grid-save de blokken opnieuw aanmaakt; er overheen typen (één blok) vervangt de hele dag
(met bevestiging); onaangeroerde multi-cellen gaan met `keep: true` mee zodat blok-ids
behouden blijven. Het uurrooster en zijn afdruk tonen het roostericoon bij de titel. Toevoegen of bewerken van een shifttype vraagt eerst een bevestiging: voor alle locaties geldt het voor de hele organisatie, anders toont de bevestiging de gekozen locaties.
**Blokbehoud bij grid- en API-save** (`SavePlannedShiftsAction`): de server zet eerst elk token
vast dat precies één rij raakt en waarvan die rij alleen dat token raakt, ook als de tekstvolgorde
kruist. Rijen staan in rooster-volgorde (starttijd, daarna id). Wat overblijft volgt de grootste
koppeling die niet kruist, zodat invoegen of verwijderen de overige rijen niet vervangt. Een
gekoppelde rij wordt niet herschreven en houdt id, notitie, pauze, status en — bij dezelfde code —
de aangepaste tijden. Alleen niet-gekoppelde blokken worden vervangen (draft), dus een dag kan
gepubliceerde en concept-blokken naast elkaar hebben.
Komen twee van die koppelingen even ver, dan blijft de vroegste rij behouden. Twee identieke
codes zijn niet uniek en vallen daarop terug: de tekst onderscheidt hun volgorde niet en de
server wisselt ze niet om. Staan er in een cel minder blokken met dezelfde tekst dan er
passende rijen zijn, en verschillen die rijen (tijden, notitie, pauze of status), dan weigert
de save die cel (`ambiguous_blocks`): welk blok weg moet, kies je in Dag bewerken. Een vrije tijd koppelt alleen bij hetzelfde begin- en einduur, dus
`13:00-15:00` vervangt `12:00-14:00` door een nieuw concept. Snapshotprincipe: dezelfde code
opnieuw typen behoudt de aangepaste tijden van de gekoppelde rij; terugzetten naar de
typetijden gaat via wissen en opnieuw invoeren.
**Herstelpunt** (`RecordRosterRestorePointAction`, tabel `roster_restore_points`): een grid-save, dag-save of weekkopie die rijen aanmaakt, wijzigt of verwijdert, schrijft in dezelfde transactie de uitvoerders en datums die de bewerking raakt, plus die rijen zoals ze daarvóór stonden (id, shifttype, groep, tijden, notitie, pauze, status). Een ongewijzigde cel, een overgeslagen doelweek en een fout die de transactie terugdraait laten geen punt achter.
**Terugzetten** (`RestoreRosterPointAction`): alleen de uitvoerders en datums uit het punt. Huidige diensten in dat bereik verdwijnen, de bewaarde rijen komen terug, een lege lijst laat de dag leeg. Een id dat nog op dezelfde dag staat wordt bijgewerkt; een vrij id wordt opnieuw ingevoegd. Vlak vóór een geslaagd herstel bewaart dezelfde transactie de dan geldende stand, zodat dat herstel zelf opnieuw kan worden teruggedraaid.
**Conflicten** (`AssessRosterRestorePointAction`): een vergrendelde dag, een id op een andere dag en goedgekeurd verlof op een dag die afwijkt blokkeren het herstel, ook na bevestiging. Wijkt het rooster af (gewijzigde, nieuwe of verdwenen diensten) of ligt er een open verlofaanvraag op zo'n dag, dan is een expliciete bevestiging verplicht. Die bevestiging geldt alleen voor de getoonde stand: wijkt het rooster onder de rijvergrendeling af, dan wordt niets geschreven en ziet de beheerder het nieuwe verschil. Zonder die bevestiging blijft het rooster staan. Een gelijke stand schrijft niets.
**Herstellen in het uurrooster** (`ListRosterRestorePointsAction`, knop in Time → Uurrooster): de modal toont de laatste 40 punten met datum, tijdstip, bron en de uitvoerders en dagen uit het bereik. Een gekozen punt toont de beoordeling van `preview()` — dezelfde `AssessRosterRestorePointAction` als bij het schrijven — gegroepeerd per gevolg en per dag: wat verdwijnt, wat terugkomt en wat wijzigt, elk met één zin. Blokkades hebben geen bevestigingsknop. Afwijkingen en een open aanvraag vragen **Bevestig en herstel**; `RestoreRosterPointAction` beoordeelt dan opnieuw onder de rijvergrendeling. Na een geslaagd herstel blijft de modal open met de melding en **Dit herstel ongedaan maken**, dat het punt van vlak ervoor toont en opnieuw een bevestiging vraagt. De zichtbare week of maand springt naar de periode van dat punt, en het rooster haalt die stand opnieuw op. Herstelpunten ouder dan 30 dagen (`RETENTION_ROSTER_RESTORE_POINTS_DAYS`) verdwijnen via de dagelijkse `winprox:retention-prune`. De lijst toont hoogstens de laatste 40 punten binnen die termijn.
**Notitie per blok** (`planned_shifts.description`, max 500): alleen via de dag-editor;
een grid-cel kan geen notitie dragen. Een grid-save die een enkelvoudige cel ongewijzigd
laat, behoudt de bestaande rij — en dus de notitie. Zichtbaar als ✎-markering in de cel
(tooltip toont de tekst) en onder de dienst in **Mijn rooster**. Week herhalen kopieert
notities niet mee.
**Vervanger zoeken** (`SuggestReplacementAction` + `ReplacePlannedShiftAction`, vanuit de
dag-editor per blok of voor de hele dag): een kandidaat heeft die dag minstens één blok
waarvan het shifttype `is_replacement_pool` aanstaat, of — alleen als de tenant
`time_replacement_include_unplanned` aanzet — geen enkel blok en geen open of goedgekeurde
afwezigheidsaanvraag. Verder: actief, `canClockAt` op de blok-locatie, geen gewoon werkblok
dat de gevraagde uren overlapt, geen afwezigheid buiten de pool, geen ziekteblok, en geen
expliciete werkregelingsrij met 0 minuten op die weekdag. Een poolblok is beschikbaarheid
en telt niet als overlap. Ziekte kan nooit in de pool. Rang: zelfde unit → toegewezen op de
locatie → rest. Bij vervanging wordt het originele blok op dezelfde rij omgezet naar het
gekozen afwezigheidstype (unit-snapshot leeg, identiteit blijft → geen `missing`) en krijgt
de vervanger een spiegelblok met hetzelfde slot, locatie en unit. Een overlappend
pool-werkblok of een pool-afwezigheid op die dag verdwijnt, zodat de uren niet dubbel tellen;
een pool-werkblok dat de nieuwe dienst niet raakt blijft staan. Published dagen geven
`RosterChanged` aan beide workers.
Geen link-kolom en geen impliciete `AbsenceRequest` in v1.
Week- of **maandweergave**; maandkolommen zijn smaller (dagnummer + weekdag onder de maandnaam).
In **week- en maandweergave** toont het vinkje **Weekends** zaterdag en zondag;
uit = alleen maandag–vrijdag. Bij uitgeschakelde weekends staat tussen vrijdag en de
volgende maandag een **zware verticale streep** (zichtbaar in de maandgrid). Standaard
staat weekends **uit**. Opslaan zonder weekends raakt za/zo niet. De knoppen **Week** en
**Maand** springen altijd naar de huidige periode (`RosterIndex::setView`, naast ‹ › en
het weeklabel). Selectie is beperkt tot de datumkolommen: `onbeforeselection` annuleert
of knipt elke selectie die de naam- of cijferkolommen raakt.

**Dag- en celmarkering** (`day_flags` + `off_weekdays` in de snapshot, week én maand):
een feestdag tint de hele datumkolom **blauw** (`--wp-info`), een vervangingsdag **groen**
(`--wp-accent`); de tooltip op de kolomkop verklaart het — "Feestdag: naam · effect" of
"Vervangingsdag voor naam (dd/mm/jjjj)" — via dezelfde effectieve regeling als de
maandnorm (`BelgianHolidayStandardScheme::effectiveFor`, overrides + afgeleide standaard).
Een **grijze cel** is een vaste vrije dag van die uitvoerder: een expliciete
`worker_weekday_minutes`-rij met 0 minuten op die weekdag (ontbrekend of onvolledig
patroon markeert nooit). De cel blijft bewerkbaar; ingevulde uren tellen gewoon mee.
Volgorde: feestdag/vervangingsdag/vandaag/vergrendeld winnen van off-day — za/zo met een
0-patroon houden de neutrale weekendtint.

**Weekoverzicht** (`SummarizeWorkerWeekHoursAction`, alleen weekweergave, rechts naast de dagen):
contractuele weeknorm (`workers.weekly_contract_minutes`, nullable, max 10080; standaard 38 uur /
2280 minuten voor bestaande lege waarden en voor nieuwe uitvoerders, per persoon aanpasbaar,
leeg = geen norm), geplande
werkuren (concept én gepubliceerd, maandag–zondag ook als za/zo verborgen zijn), verschil
tegenover de norm, gesloten geklokte uren (`WorkShift::netWorkMinutes()`, inklok in
`[maandag 00:00, volgende maandag 00:00)` lokale tijd) en afwezigheid uit `PlannedShift`
(`leave` / `recup` / `sick`). Hele dag = beide tijden leeg (1 dag per datum en type).
Beide tijden gezet = opgeslagen duur, niet bij gepland. Precies één tijd, of een ongeldige
duur, telt in `incomplete_blocks` en levert geen minuten. Een hele dag naast een getimede
of halfgevulde rij van hetzelfde type op dezelfde datum blijft 1 dag. Een open dienst
(ook met inklok vóór deze week) zet “registratie onvolledig” zonder minuten te verzinnen.
De norm is de actuele kolom, ook voor oudere weken. Admin en medewerker zien norm en
verschil; een superuser niet. Een afwijking blokkeert opslaan of publiceren niet.

**Maandnorm** (`ResolveWorkerMonthNormAction`, rechts in de maandweergave): telt eerst de
normale minuten van `worker_weekday_minutes` op elke kalenderdatum. Daarna overschrijven de
effectieve feestdagafspraken (`none` / `dropped` / `replaced`) die waarden; een vervangingsdatum
vervangt de minuten, ze worden er niet bij opgeteld. Effectief = opgeslagen tenant-afspraak,
of anders de afgeleide Belgische standaard (`BelgianHolidayStandardScheme`): een feestdag op
ma–vr vervalt, een feestdag op za/zo krijgt een voorgestelde vervangingsdag (eerstvolgende
vrije werkdag — voorstel voor de berekening, geen vastgelegde bedrijfsafspraak). De afspraken
van de maand worden als één geheel gecontroleerd. Status `available`, `incomplete` of
`conflict`. Zonder werkregeling geldt de impliciete ma–vr-aanname: de berekende minuten
worden getoond met status
`incomplete` — een aannemelijke verdeling, geen bevestigde regeling. Een stale patroon
(som ≠ weeknorm) of conflict levert geen minuten. `SummarizeWorkerMonthFactsAction`
blijft daar los van en levert altijd gepland, gewerkt,
afwezigheid en onvolledige registratie. De nationale kalender `belgian_public_holidays` heeft geen
tenant en dekt 2020–2040; een datum daarbuiten maakt de afspraak ongeldig. De weektelling blijft dezelfde.
Week en maand tonen die cijfers in vaste kolommen met een verticale titel; in de rij staat alleen het cijfer. Norm, verschil en status zitten alleen in de snapshot voor een
admin of medewerker van dezelfde tenant. Norm en
verschil blijven leeg zodra er geen normgetal is (stale patroon of conflict). De werkregeling
(normale minuten per weekdag) is de enige bron voor de contractuele verdeling; een dag op
0 minuten is geen normale werkdag maar blokkeert plannen niet. De werkregeling staat in de
uitvoerdersmodal; de feestdagafspraken staan centraal op **Time → Feestdagen**.

- **Standaardwerkregeling:** een nieuwe uitvoerder (modal, CSV-import, gekoppelde
  gebruiker, portaalregistratie, starterpack) krijgt — als de tenant de Time-module
  heeft — meteen de zeven standaarddagen: de contractnorm verdeeld over ma–vr
  (`Worker::defaultWeekPattern()`, 2280 → 5 × 456 minuten). Die rijen zijn een
  échte werkregeling: de maandnorm toont ze als `available`, niet als impliciete
  aanname. Expliciet leeg contract blijft patroonloos ("geen norm"). De
  create-modal vult de weekdagvelden voor; onaangeraakt laten staan volgt de
  gekozen contractnorm, aanpassen blijft mogelijk (som = weeknorm blijft gelden).
- **Bestaande uitvoerders:** `php artisan workers:seed-week-pattern`
  (`--tenant=<id>`, `--dry-run`) vult alleen uitvoerders zonder enig patroon aan;
  bestaande of onvolledige patronen blijven ongemoeid. Afwijkende contractnormen
  worden volgens dezelfde ma–vr-regel verdeeld en in de uitvoer opgesomd.

- **Feestdagen** (`/time/holidays`): één bedrijfsbrede regeling per tenant
  (`tenant_holiday_agreements`, uniek op `tenant_id` + `holiday_date`) die **alleen
  afwijkingen** bewaart. Zonder afspraak geldt de afgeleide Belgische standaard: feestdag
  op ma–vr → werkdag vervalt; feestdag op za/zo → vervangingsdag met voorgestelde datum
  (zichtbaar gemarkeerd als "nog te bevestigen", niet als vastgelegd akkoord). Elke rij
  toont badge **Standaard** of **Vastgelegd**. Expliciete keuzes zijn `none` (normale
  minuten blijven), `dropped` (werkdag vervalt) of `replaced` (minuten schuiven naar een
  vervangingsdatum); "Standaard" kiezen verwijdert de afwijking weer. De ene set geldt
  voor álle uitvoerders; validatie van vervangingsdagen kijkt naar alle afspraken van de
  tenant. Jaarkiezer bladert 2020–2040, met hetzelfde conditionele datumveld als voorheen.
  Verborgen in Checkmate-modus.

- **Overlap:** halfopen interval `[start, eind)` — `07:00–11:00` en `11:00–15:00` is geldig.
  Zelfde worker, echte overlap → harde fout. Nachtshift (`eind <= start`) verboden in golf 1.
  **Afwezigheidsblokken doen niet mee** aan overlap — een omgezet ziek-blok mag naast de resterende
  werkblokken van die dag staan (gedeeltelijke afwezigheid).
- **Snapshot:** code vult start/eind/pauze/`kind` uit het type op dat moment; latere type-wijziging
  raakt bestaande cellen niet. Vrije tijd: `pauze = 0`, `kind = work`.
- **Scope:** opslaan / publiceren = zichtbare periode (week of maand) × zichtbare workers (teamfilter).
  Niet-opgeslagen celwijzigingen: popup bij verlaten van de pagina of wisselen van
  week/maand (eerst opslaan).
- **Filter eerst vereist:** zonder team- of locatiekeuze toont het scherm een hint en
  doet `ListRosterWeekAction` geen worker-/cel-werk (`requireScope`; honderden workers
  tegelijk is traag én onbruikbaar). API (`TimeScheduleController`) en printpagina
  zijn niet gated.
- **Publiceren:** periode-scoped; bewerken daarna blijft `published`. Geen RSZ/CIAO.
  Na publiceren: `PublishWeekAction` → `NotifyWorkersRosterPublishedAction` →
  `CreateNotificationAction` (`roster_published`, `reference_id` = periode-start `Y-m-d`).
- **Shifttypes per locatie:** met meer dan één locatie (niet bij Checkmate) kiest een werktype
  **Alle locaties** of een of meer locaties (`all_locations`, koppeltabel `location_shift_type`).
  Afwezigheid geldt altijd overal. Nieuw type: standaard de locaties van een beperkte
  medewerker; wie alle locaties ziet, kiest zelf. Dezelfde code mag per locatie andere uren
  hebben, nooit twee keer op één locatie of naast een algemeen type (`code_taken`,
  `code_taken_location`). Een nieuw type met dezelfde code en uren als een bestaand type van een
  andere locatie voegt de locatie toe aan dat type (gedeeld, geen kopie). Rooster
  (`ParseRosterCellAction` + `wp-roster-sheet.js`): de code wordt gekozen via de groep in de
  cel, dan het locatiefilter, dan de standaardgroep en de andere locaties van de uitvoerder;
  wie overal inklokt, valt daarna terug op elke locatie zolang de code niet dubbelzinnig is
  (`ShiftTypeLocations`, fouten `ambiguous_code`, `code_not_at_location`). Dag bewerken, de
  legende en de minimumbezetting tonen alleen de types van de betrokken locatie(s); bezetting
  kopiëren laat types van een andere locatie weg. Policy: een type van gekozen locaties wijzigt
  alleen wie al die locaties ziet. API: `all_locations` en `location_ids` bij lezen en
  bewaren, filter `?location_id=`; webhook `time.shift_type.saved` stuurt ze mee.
- **Shifttypes:** eigen scherm onder Time (eenmalig instellen). `kind`: work / leave / recup /
  sick / **other**. `other` = tenantlabels (bv. KV, OV): tellen **niet** mee voor het
  verlofsaldo; ziekte en other zitten niet in de vervangingspool.
  Afwezigheid: geen uren; via cel-tekst nog hele dag, via de dag-editor ook als **deelblok naast
  werkblokken** (bv. vervanging: het blok van de zieke worker wordt op dezelfde rij omgezet naar
  een absence-kind, unit-snapshot leeggemaakt — `absence_has_unit` verbiedt absence + groep).
  Codelegende (werk / afwezigheid / groepen) via knop **Legende** (modal naast Publiceren).
  Ongeldige cellen: rode rand.
  Een werktype kan drie glijvensters hebben (inklokken, pauze, uitklokken), alle zes tijden of geen.
  Op het formulier zet u Glijdende uren aan; de zes tijden staan dan op 07:30–09:00, 11:30–14:00 en 16:00–18:00.
  Start en einde worden dan het begin van inklokken en het einde van uitklokken, en lopen mee als u die twee wijzigt.
  Leeg = vaste uren, met de marge van 15 minuten. Gevuld: een prik is in orde op elke minuut
  binnen het venster, erbuiten een afwijking, zonder die marge erbovenop. Begin en einde zijn
  dan het venster, geen duur: een glijtype heeft verplicht **Te presteren uren** (`planned_minutes`,
  netto, groter dan 0 en niet langer dan venster min pauze), mee gekopieerd op de geplande dienst.
  Eén regel (`ResolvePlannedShiftMinutesAction`) voor overurensaldo, week- en maanduren, het
  roostervoorstel en het jaararchief: vaste dienst = einde − start − pauze; glijdienst =
  `planned_minutes`, zonder waarde de dagnorm (weekpatroon, anders contract, anders onbekend),
  min een getimede afwezigheid op dezelfde dag (minimum 0); nooit het venster. De geklokte minuten en het overurensaldo blijven de
  echte prikken; een afwijking wordt niet naar het venster of het ingegeven uur geschoven.
  CIAO krijgt die prikken ongewijzigd. De vensters worden op de geplande dienst gekopieerd
  op het moment dat de code in het raster komt. Het type later wijzigen laat bestaande
  dagen staan; de cel leegmaken en de code opnieuw zetten neemt de nieuwe vensters mee.
  Dag bewerken leest het type opnieuw, net als begin en einde. Op een glijdag staat één
  werkblok. De overlap met een geklokte dienst gebruikt de hele span van het vroegste
  inklokvenster tot het laatste uitklokvenster. Een open dienst of een vergeten uitklok
  telt pas na het einde van het uitklokvenster. De legende, de afdruk en Mijn rooster
  tonen de vensters naast de ingegeven uren. Het raster toont de code.
- **Plek (groep/unit):** optioneel in dezelfde cel: `D1/G1` of `07:00-12:00/G1` (spatie mag;
  canonical `/`). In de grid: **groep op de regel onder de dienstcode**, kleiner lettertype.
  Opslaan blijft `D1/G1`. `units.roster_code` uniek per locatie (zetten: Locaties → unit
  bewerken → **Geavanceerde portaal-opties**). Snapshot op `planned_shifts`
  (`unit_id`, `unit_code`, `unit_name`, `location_id`). Parser lost codes op; save eist
  `Worker::canClockAt`. Zelfde code op twee locaties → `ambiguous_unit` tot locatiefilter.
  Afwezigheid + groep ongeldig. Locatiefilter op het rooster: alleen workers **toegewezen**
  aan die locatie. Vlinders/invallers (`clocks_all_locations` op uitvoerder of team) blijven
  overal inklokken, maar verschijnen niet op het locatie-uurrooster (wél in de platte lijst
  zonder locatiefilter). Mijn rooster toont snapshot-`unit_name`.
- **Thuisgroep (weergave):** optioneel `workers.default_unit_id` → unit met `roster_code` op een
  locatie waar de worker mag klokken (of floater-team). Bij **locatiefilter**: vinkjes per groep
  + “Zonder groep”; grid toont **sectiekoppen** (`rows`: `section` \| `worker`). Sortering:
  roostercode → voornaam → achternaam (alfabetisch binnen elke groep). Cel-plek `D1/G1`
  blijft onafhankelijk (geen auto-invullen van thuisgroep).
  Locatie leegmaken → platte workerlijst, groepfilters reset.
- **Werkcyclus herhalen** (vroeger *Week herhalen*; week- én maandweergave): modal kopieert een
  bron naar **1–26 opeenvolgende weken**
  (`CopyRosterWeeksAction`). Alleen **werkshifts** — verlof, ziekte en recup worden niet
  gekopieerd. Per doelweek een eigen transactie (alles-of-niets binnen een week): een
  niet-lege doelweek wordt overgeslagen én gerapporteerd zonder andere weken te blokkeren;
  de bronweek zelf wordt eveneens overgeslagen. Een shift die op een dag met
  **goedgekeurde afwezigheid** (`AbsenceRequest`, reden `absence`) valt, wordt
  overgeslagen en in het resultaat per week getoond (`worker · datum · label · reden`).
  Enkelvoudige `CopyWeekAction`
  (API `POST /time/schedule/copy`) delegeert en behoudt zijn weiger-exceptions; optionele
  `weeks`-parameter geeft hetzelfde range-rapport terug.
  **Cyclus (rotatie):** veld *Cyclus (weken)*, 1–12 (`cycle_weeks`, API idem). De bron is het
  blok van N weken vanaf het veld *Eerste week van de cyclus* (standaard de zichtbare week; in de
  maandweergave de eerste volledige week van de maand); doelweek *i* neemt bronweek
  `(weken sinds de eerste bronweek) mod N`, zodat de rotatie ook doorloopt als de doelweek
  later begint. Een doelweek binnen de bronweken = `same_week`. Iedereen kopieert zijn eigen
  rij (groep, locatie, vaste vrije dagen blijven). Het venster toont vooraf de afwezigheid in
  de bronweken (`ListRosterCopySourceAbsencesAction`, max. 5 + rest): die dagen blijven leeg in
  elke herhaling. Standaard doelweek = de week na de cyclus. Beslist 10 dec 2026: eerst deze
  cyclus; een apart basisrooster pas als verlof in de bronweken echt hindert.
- **Minimum bezetting (indicatie):** per locatie instelbaar via de Time-pagina
  **Minimum bezetting** (`/time/staffing`, Time-balk naast Feestdagen): aantallen
  per diensttype uit de legende, gelijk voor elke dag (`locations.min_staffing` JSON
  `{shift_type_id: min}`). In het uurrooster kleurt elke dag met een tekort
  **rood in de dagheader**, behalve een feestdag (de kalenderdatum zelf; een
  vervangingsdag telt wel); een hover-ballon op die cel toont per locatie
  `Locatie: V2 ontbreekt (0/1)`. Puur informatief: opslaan en publiceren
  worden nooit geblokkeerd. **Kopiëren naar…** kopieert de huidige invoer (ook
  onopgeslagen wijzigingen) naar een andere locatie met update-rechten en vervangt
  daar de volledige minimumbezetting; de bron blijft ongewijzigd. De knop verschijnt
  alleen met minstens één gekozen diensttype en een positief minimumaantal; lege
  invoerrijen tellen niet mee. Een lege bron kan ook server-side niet worden gekopieerd.
  De paginahulp beschrijft deze werkwijze.
  **Aanvullen per rode dag:** wie het rooster mag bijwerken, klikt op een rode
  dagheader (week en maand) en krijgt een popup met per locatie × diensttype het
  tekort (`V2: 1 van 2`) en een knop **Aanvullen**. `SuggestStaffingFillAction` geeft
  kandidaten uit de geladen teamscope: actief, `canClockAt(locatie)`, die dag nog
  helemaal leeg, geen goedgekeurde of lopende afwezigheidsaanvraag en geen weekdag
  met 0 minuten. Volgorde: vaste groep op de locatie, dan gekoppeld aan de locatie,
  dan de rest; daarbinnen meeste resterende weekminuten (weekpatroon of contract min
  geplande werkminuten, verlofdagen tellen niet als ruimte), dan naam. Geen kandidaat
  → een reden (vergrendeld, niet beschikbaar, niemand mag hier, niemand vrij, geen
  groep). **Inplannen** (`FillStaffingGapAction`) controleert opnieuw en maakt via
  `SavePlannedDayAction` een concept-dienst. Een groep wordt alleen bijgezet als
  de dienst anders niet op die locatie telt (geen vaste groep daar en niet enkel
  aan die locatie gekoppeld); dan de eerste roostergroep van de locatie. Wie in
  de eigen groep werkt, krijgt dus gewoon de code, zoals bij zelf typen.
  Nooit automatisch, nooit blokkerend.
  API: `GET /api/v1/time/schedule/fill-candidates` (`time:read`) en
  `POST /api/v1/time/schedule/fill` (`time:write`).
  `ListLocationStaffingShortfallsAction` telt **tenant-breed** unieke
  uitvoerders (split-shifts = 1) per datum × locatie × actief werk-type
  (draft + published; afwezigheid nooit), enkel voor **zichtbare dagen ≥
  vandaag** die geen feestdag zijn. Effectieve locatie = `planned_shifts.location_id` → locatie van
  de geplande eenheid (`unit_id`) → vaste groep van de uitvoerder
  (`default_unit`) → exact één toegewezen locatie; zonder enige
  locatie-aanknoping telt de dienst **nergens** mee (bekende v1-beperking).
  Weergegeven locaties: actor-locaties ∩ actief locatiefilter. Op het beginscherm telt het bezettingstekort voor een medewerker alleen haar locaties die een actief Clock Point hebben.
  Inactieve/verwijderde types worden overgeslagen én blijven als vergrijsde
  rij in de config staan tot de beheerder ze verwijdert — opslaan wist ze
  nooit ongemerkt. Max. 5 tekorten globaal (sorteer: datum → locatie → code),
  daarna `+N meer`.
- **Golf 2 — Mijn rooster:** Clock Point-tegel, alleen eigen `published` diensten van de
  **maand**. Beknopte lijst in één kader (`ma 14/09 : Dagdienst - 08:00-17:00`); lege dagen
  worden overgeslagen; meerdere blokken op één dag staan als eigen regels onder elkaar.
  Badge = ongelezen `roster_published` **of `roster_changed`** (`wp-pill--new`). Klik opent de
  maand van de nieuwste ongelezen melding, toont een info-balk ("nieuw rooster vanaf …" en/of
  "aangepast op <dagen>") en markeert gewijzigde dagen met een `wp-pill--new` op de rij; daarna
  wordt `read_at` gezet voor beide types. Geen inbox, geen
  mail, geen Laravel notifications. **`roster_changed`** (`reference_id` = gewijzigde `work_date`):
  één per worker×dag (dedup via `updateOrCreate`, `read_at` reset), uitsluitend bij de
  **vervangingsflow** (`ReplacePlannedShiftAction`), alleen voor dagen **≥ vandaag**. Gewone
  saves (grid én dag-editor) zetten gewijzigde blokken **altijd op draft** — ook in een al
  gepubliceerde periode — en melden niets; de toolbar toont "Niet gepubliceerd" tot de
  beheerder opnieuw publiceert (`roster_published`). Dagen vóór vandaag blijven
  vergrendeld en houden die pil niet vast. Correcties in het verleden lopen via
  `RosterCorrected` (`CorrectPlannedShiftAction`, met reden): standaard alleen de
  beheerder; medewerkers ook als de tenant `time_employee_roster_corrections` aanzet
  (Instellingen → Organisatie, standaard uit). Gewone saves blijven voor iedereen dicht. Rode driehoek (`alert-triangle`) naast inklok of
  geplande uren als een **gepubliceerde werkdienst** ontbreekt (niet ingeklokt vanaf de
  geplande start), de inklok **meer dan 15 min te vroeg** is, of de inklok **≥ 15 min te laat** is, of de uitklok **≥ 15 min te laat** is (zelfde marge als beheer). Op **Mijn uren** staat elke reden in tekst naast een driehoek.
- **Golf 2 — Teamrooster:** Clock Point-tegel naast "Mijn rooster" (alleen Facility,
  nooit Checkmate; tenant-toggle `time_team_roster`, standaard aan, Instellingen →
  Prikklok). Toont per **week** de gepubliceerde diensten van collega's **op de
  locatie(s) van de kijker**: toegewezen collega's (hele week, zoals het
  locatie-uurrooster in beheer) **plus** iedereen met een published dienst op een
  locatie-snapshot (`planned_shifts.location_id`) van die locatie — invallers tellen
  dus mee. Kijker zonder toegewezen locatie valt terug op de Clock Point-locatie.
  Per dagkaart oplijsting **per vaste groep van de uitvoerder** (`default_unit_id`)
  zoals het uurrooster (sectielabel `roster_code · naam`, alfabetisch; dan
  "Zonder groep", dan "Afwezig"); binnen
  een unit geclusterd per uitvoerder (één rij, diensten/uren gestapeld op
  startuur). Eigen rij gemarkeerd met "Jij"-pill. Afwezigheden van collega's
  tonen neutraal als **"Afwezig"** (geen soort of reden). Alleen vandaag en
  toekomst: dagen vóór vandaag verdwijnen; vorige weken zijn niet bereikbaar
  (‹ disabled op de lopende week). Weeknavigatie ‹ › + deze week; label
  "Week <iso> · <d/m>–<d/m>". Drafts nooit zichtbaar.
  `ListPublishedLocationRosterAction` — één worker-scope-query + één
  shift-query, geen N+1.
- **Uurrooster uit:** `time_roster_enabled` (standaard aan, Instellingen, onder Prikklok-beveiliging) verbergt
  de planning (uurrooster, shifttypes, feestdagen, minimumbezetting, verlof/recup) en
  blokkeert die routes. Het veld Roostercode in Geavanceerde portaal-opties verdwijnt;
  een bestaande code blijft staan. Geplande diensten blijven bewaard. Time, QR-aanmelding, taken
  en de prikklok blijven aan.
- **Golf 2 — Verlof / Recup / Ziek / Andere:** Clock Point-tegel. De uitvoerder kiest een **actief
  afwezigheids-shifttype** van de tenant **op naam** (label) — geen keuzelijst op soort of code.
  Volgorde in de lijst: Verlof → Recup → Ziek → Andere (op label, bv. Baaldag vóór Klein verlet).
  Soort (`leave` / `recup` / `sick` / `other`) volgt uit dat type. Van–tot, max. 31 dagen, niet in
  het verleden; **other** (Andere) is **één dag**. Optionele toelichting ≤ 500. Overlappende open
  aanvragen worden geweigerd. Alles via goedkeuring onder Time → Aanvragen; geen e-mail. Halve dag
  alleen bij leave op één datum. **Halve dag verlof** (beslist 18 dec 2026, simpel voor de backoffice):
  bij goedkeuren blijft de werkdienst staan; alleen andere afwezigheden van die dag maken plaats voor
  één verlofblok met `day_portion` 0,5 (geen keuze voor- of namiddag, geen uren). Intrekken haalt
  alleen de afwezigheid weg. In de dageditor van het uurrooster heeft een verlofblok het vinkje
  **Halve dag** (zelfde gedrag). Op een dag met zo'n blok telt elk werkblok voor de helft
  (`ResolvePlannedShiftMinutesAction`, ook een glijdienst): overuren, week- en maanduren. Voormiddag
  8u-dienst geklokt 08–12 + halve dag verlof = dagsaldo 0. Geen "ingeklokt tijdens verlof", geen te
  vroeg/te laat in het uurrooster of op het portaal; een vergeten uitklok blijft een afwijking. Sick en other tellen **niet** voor verlofsaldo noch voor
  recup/overuren. De berekening daarvan blijft bij het sociaal secretariaat; WinProx bewaart
  alleen per dag de looncode van de klant (zie **Looncodes**). (API/tests zonder type-id: leave/recup/sick
  vallen terug op het eerste actieve type van dat kind.) Het verlofsaldo is een teller, geen vakantierechtenberekening: de werkgever vult het jaarlijks recht per uitvoerder in (dit kalenderjaar en het volgende, stappen van een halve dag). Goedgekeurd = verlofdagen op het rooster in dat jaar (hele dag 1, blok met uren of halve aanvraag 0,5, hoogstens 1 per datum), ook als de beheerder ze zelf zet. Gepland = open verlofaanvragen waarvan de dag nog niet als verlof op het rooster staat. Resterend = recht min die twee. Zonder recht geen getal. Recup telt niet mee. Op Clock Point staat het resterende verlof van dit jaar als resterend van het recht (volgend jaar alleen als er een recht is) en de overuren van dit jaar tot vandaag. De uitleg van die overuren staat in de hulp, niet op het portaal. In het beheer staat op de aanwezigheidsbalk Overuren: hetzelfde saldo, totaal naast de naam, dan **Begin** (saldo bij de start van het jaar, of het ijkpunt van dit jaar; daaronder klein "vanaf dd-mm" = datum van het actieve ijkpunt) en per maand. Klik op het getal in Begin (alleen met ijkpunt, `manageBalance`) = saldo van dat ijkpunt aanpassen; zelfde dag en reden via `SaveWorkerBalanceCheckpointAction` (bijwerken, audit). Klik op een maand met gegevens (uren, gepland of recup; anders niet klikbaar) = overzicht per dag (`WorkerRecupBalanceAction::days`, popup op Overuren, API `GET /time/workers/{id}/overtime-days?month=`): saldo bij de start van de maand of het ijkpunt, per dag gewerkt, gepland, recup, verschil en lopend saldo; toekomstige recup staat er al in ("nog te komen"). **Ijkpunten** (`worker_balance_checkpoints`, teller `overtime`; later extra tellers voor verlofstelsels met een code voor het sociaal secretariaat): reden `start` (start uurregistratie + beginsaldo van papier, max. één, altijd het eerste ijkpunt), `payout` (uitbetaling, meestal 0) of `correction`. Het saldo geldt bij het begin van die dag en WinProx telt vanaf die dag verder; wat ervoor ligt telt niet. Actief = laatste ijkpunt tot vandaag, anders het eerste (start in de toekomst: saldo = beginsaldo). Zonder ijkpunt telt alles. Geen nulzetting op 1 januari: het saldo loopt door (beslist 10 dec 2026). Een uitbetaling of correctie onthoudt het berekende saldo van vlak ervoor (`calculated_minutes`). Beheerder en medewerker zetten ijkpunten (`WorkerPolicy::manageBalance`, alleen uitvoerders die ze zien); uitvoerders niet. In het scherm gebeurt dat alleen via Overurencorrectie (geen kolom per uitvoerder meer); één ijkpunt wissen kan via de API. De start beperkt ook de maandnorm en de weeknorm in het uurrooster tot de dagen vanaf de start (gedeeltelijke eerste maand of week). Het verlofrecht per jaar blijft het beginsaldo voor verlof. **Overurencorrectie** (knop in een eigen azuurblauw kader in de Time-balk, rechts van Minimum bezetting, alleen bij Overuren; `OvertimeBatch`; ook als startpagina-tegel `overtime_correction` → `time.overtime.index?correction=1`, die de popup meteen opent): locatie of **Overal** (wie overal inklokt, eigen vlag of team; die staan niet bij een locatie), reden, dag en toelichting gelden voor de hele reeks; per uitvoerder het saldo vóór die dag en een eigen nieuw saldo. Snelknoppen: alles aanvinken, aangevinkten op 0, begrenzen op X uur (wie erboven zit gaat naar X, wie eronder zit wordt uitgevinkt). Wie op die dag al een ijkpunt heeft, wordt niet overschreven (overgeslagen). Eén fout = niets bewaard. Alle ijkpunten van een reeks delen `batch_id`; onder Recente reeksen draait u een reeks in één keer terug (alleen als u al die uitvoerders ziet). API: `GET/POST /time/workers/{id}/balance-checkpoints`, `DELETE /time/balance-checkpoints/{id}`, `POST /time/balance-checkpoints/batch`, `DELETE /time/balance-checkpoints/batch/{batch_id}`. Export naar het sociaal secretariaat volgt later. De filter (team, clock point en Toepassen) staat op één lijn. Team en clock point beperken wie in de lijst staat; het saldo blijft het volledige saldo. Berekening: gesloten gewerkte minuten min gepubliceerde werkminuten tot vandaag, min gepubliceerde recup (hele dag = minuten van het weekpatroon, of de standaardverdeling van het contract als er geen patroon is; blok met uren = die minuten) en min open recupaanvragen op dagen die nog niet als recup gepland zijn. Zonder patroon én zonder contract telt een hele recupdag 0 minuten. Conceptrooster telt niet. Geen loon. Op het uurrooster staat het saldo in de ballon bij de naam, niet onder de naam. De beslismodal toont het viertal en waarschuwt onder nul, zonder de goedkeuring te blokkeren. Een halve dag kan alleen als de aanvraag één dag is. Beheer: Time → **Aanvragen** (badge = open);
  dashboardtegel alleen als er open aanvragen zijn; toont het aantal per soort
  (bijv. 1 Verlof, 1 Recup, 1 Ziek, 1 Andere).
  Weigeren eist een reden (min. 3); goedkeuren niet. Aanvragen toont wie heeft goedgekeurd
  of geweigerd. Filterbalk zoals Geklokte uren: team, medewerker, Clock Point, van–tot en Toepassen.
  De periode houdt een aanvraag als ze die dagen raakt. Een Clock Point toont aanvragen van uitvoerders die daar mogen inklokken. De knop Met foto beperkt de lijst tot aanvragen met een foto.   **Open** aanvragen: overlay in het beheer-uurrooster (week/maand + print)
  op elke geraakte cel (gestippelde rand + tooltip Verlof/Recup/Ziek/Andere aangevraagd);
  markering linksonder (of Ctrl/Meta zonder uren-link) opent Time → Aanvragen
  met `?status=pending&decide={id}` (beslismodal). Geen `PlannedShift` tot
  goedkeuring; onderliggende dienst blijft zichtbaar en bewerkbaar.
  Niet op gsm-portaal/teamrooster. Bij goedkeuren: bestaande roostercellen
  in die periode tonen, snapshot op de aanvraag, daarna vervangen door gepubliceerde
  afwezigheid (niet stil). Op het beheer-uurrooster toont de hover-ballon op zo’n
  afwezigheidscel de **oorspronkelijke diensten** uit die snapshot op één regel
  (`Was gepland : V2`, meerdere blokken met ·). Alleen bij goedgekeurde aanvragen met snapshot;
  handmatig gezette afwezigheid of vervanger-zoeken zonder aanvraag: geen ballon.
  Intrekken op Clock Point: open aanvragen altijd; goedgekeurd
  verlof/recup zolang `date_from` nog niet voorbij is — snapshot zet het rooster terug.
  Geweigerd of al begonnen: niet intrekken.
  Events `time.absence.requested|cancelled|approved|rejected`. Geen REST-schrijf-API.
  Optioneel tot 4 foto's (zelfde kiezer als een melding, privé-disk). Ze blijven 6 maanden
  bij de aanvraag in Time → Aanvragen. Daarna zet `winprox:retention-prune` ze in een zip
  van die maand, één maand te downloaden onderaan Abonnement, en wist het origineel.
  Vanaf 5 maanden waarschuwt het beginscherm. Het jaarbestand van rooster, uren en
  aanvragen bevat die fotobestanden niet.
- **Golf 2 — gepland vs geklokt:** alleen beheer, **published**. Matching is **per blok**: alle
  klok-sessies die een blok raken (overlap > 0) tellen mee — eerste in bepaalt de start, laatste uit
  het einde; gaten binnen het blok zijn geen afwijking. Per blok ok / deviation / missing;
  een sessie zonder blok is **unplanned**; geklokte tijd buiten alle blokken van een sessie die wél
  blokken raakt is **gap** (dag-status, "extra tijd tussen blokken", loon/CIAO-relevant) zodra die
  meer is dan de marge. Een sessie die twee blokken overbrugt laat beide ok; het gat telt als gap.
  Prikken blijven altijd geregistreerd. **Deviation** alleen buiten
  de marge (`config('time.roster_attendance_tolerance_minutes')`, default **15**):
  tot 15 min te vroeg in of uit telt als ok; **15 min of meer te laat**, of meer dan
  15 min te vroeg, of nog open vanaf einde + 15 min. Meteen, ook **vandaag**.
  **Missing** pas na het geplande einde (of op vorige dagen); omgezette afwezigheidsblokken
  tellen nooit als missing. Toekomstige dagen: geen markering.
  Markering rechtsboven in de cel opent **Time → Uren** (worker + die dag;
  bij **missing** de hele maand, want die dag heeft geen prik). Een correcte inklok
  (status ok) toont daar een groen vinkje; afwijking, ontbrekend, ongepland en gap
  blijven een bolletje. Geen extra query: de vergelijking zat al in de roosterdata.
  Geen locatievergelijking.
  **Concept:** een draft-blok van vandaag of later wordt niet vergeleken (status `draft`): ring
  rond de cel + pil **Niet gepubliceerd** (pulse), legende "publiceer om te vergelijken".
  Voorbije dagen worden altijd vergeleken, ook als de planning toen nog concept was.
  **Schakelaar Foutmeldingen** naast Afdrukken (`RosterWeekSnapshot`): teller = foutieve
  inprikmomenten in de zichtbare periode; uit verbergt bolletjes én vinkjes, de concept-ring
  blijft. Keuze per gebruiker onthouden.
- **Print:** knop naast de titel opent een **nieuw venster** (zoals briefing); A4 **liggend**,
  zichtbare periode/filters. Achternaam langer dan **15 tekens** wordt afgekort met een punt,
  zodat de naam op één regel blijft.

#### Looncodes (beslist 11 dec 2026)

Eén generiek mechanisme voor alle klanten; geen sociaal secretariaat in code, data of tekst.
WinProx bewaart per afwezigheidsdag de code die de klant zelf opgeeft. Geen loonberekening,
geen export (volgt later), geen personeelsnummer.

- **Beheer:** Time → Shifttypes, tabblad **Looncodes** (`?tab=codes`, `PayrollCodesPanel`).
  Elke organisatie maakt eigen codes: code (max. 16 tekens, letters/cijfers/`. _ / -`, uniek per
  organisatie), label (max. 80), soort (`ShiftTypeKind`: verlof, recup, ziek, andere; `work`
  bestaat in het datamodel maar heeft nog geen scherm) en optionele toelichting. Geen standaardlijst.
  Deactiveren kan altijd; wissen niet zodra een code gebruikt is (FK restrict). Code en soort
  liggen vast zodra de code gebruikt is; de soort ook zolang ze standaardcode van een type is.
  Tabel `payroll_codes`. Rechten: `PayrollCodePolicy` (beheerder, medewerker, superuser; rooster aan).
- **Standaardcode** op het shifttype (`shift_types.default_payroll_code_id`, zelfde soort, actief).
  Grid, dag-editor bij een ander type, vervanging en correctie nemen die code over.
- **Plicht:** `tenants.payroll_codes_required_from` (datum op het tabblad Looncodes). Leeg = uit.
  Vanaf die dag moet elke afwezigheidsdag een code hebben.
- **Per dag:** `planned_shifts.payroll_code_id` en `absence_requests.payroll_code_id`. De keuzelijst
  toont enkel actieve codes van de soort van het type (een al gekozen inactieve code blijft staan).
  Beslismodal in Time → Aanvragen: keuzelijst **Looncode**, voorgevuld met de standaardcode;
  verplicht om goed te keuren als de aanvraag op of na de startdatum eindigt. Zonder codes van die
  soort: uitleg plus link naar het tabblad. Goedkeuren zet de code op elke dag; `AbsenceApproved`
  draagt `payroll_code_id` en `payroll_code`. Dag-editor en correctievenster: keuzelijst naast het
  afwezigheidstype. Alleen de code wijzigen zet een gepubliceerde dag niet terug in concept.
  Herstelpunten en het terugzetten van een afwezigheid bewaren de code.
- **Controle bij bewaren** (dag-editor, grid, correctie; ook in het verleden): één venster met enkel
  de in die bewaring gewijzigde afwezigheidsdagen zonder code. Code per dag of één code voor
  allemaal (als alle dagen dezelfde soort hebben); knoppen **Bewaren** en **Later invullen**.
  Publiceren opent geen venster en blokkeert nooit; naast Publiceren staat een teller.
- **Opvolging:** Alarmen-filter **Code ontbreekt** (concept en gepubliceerd, vanaf de startdatum,
  per locatie van de kijker; een rij opent het rooster op `?day=&worker=` met de dag-editor open),
  amber cel met tooltip "Code ontbreekt" in het rooster, dashboardtegel `missing_payroll_codes`
  (alleen > 0, niet voor Checkmate). Uitvoerders en het Clock Point-portaal zien geen codes.
- **API:** `GET/POST /time/payroll-codes`, `PATCH /time/payroll-codes/{id}`,
  `POST /time/payroll-codes/{id}/active`, `PUT /time/payroll-codes/required-from`,
  `POST /time/schedule/payroll-codes` (code op roosterdagen zetten, ook achteraf). `GET /time/schedule`
  geeft per blok `payroll_code_id` en `missing_code`. Webhooks `time.payroll_code.saved` en
  `time.schedule.payroll_codes_set`.

### 5g.7 Klokschermen (TFT met roterende QR)

Fysiek scherm (ESP32-4848S040, 4" 480×480) aan een Clock Point dat zelf om de 10 minuten een
**nieuwe QR** toont (`time.display_window_seconds`, env `TIME_DISPLAY_WINDOW_SECONDS`, standaard
600; sinds 18 dec 2026, voordien 30 s). Het scherm krijgt het venster bij elke ping
(`rotation_seconds`, elke minuut) — geen firmware-update nodig. De werknemer scant het scherm en
landt op hetzelfde `/time/{token}`-portaal als de sticker; daarna vervangt het portaal het adres
door de vaste `/cp/{qr_token}`-link, zodat herladen geen verlopen QR opent. Een foto van het
scherm werkt hoogstens het venster plus 1 minuut speling.

- **Token:** `{display_id:24}{dyn:16}` = 40 tekens (legacy firmware: `{dyn:40}` = 64).
  `display_id` is de stabiele publieke sleutel; `dyn` = eerste 16 hex van
  `HMAC-SHA256(display_secret, "wpx:<unix-venster>")`. Resolver accepteert
  elk venster dat nu loopt of minder dan de speling
  (`TIME_DISPLAY_WINDOW_GRACE_SECONDS`, standaard 60 s) geleden/later valt, ook in het oude
  30-secondenritme (een net herstart scherm tot zijn eerste ping), en beide dyn-lengtes; falende dyn → `blocked` + audit
  `clock_point.qr_blocked` (zelfde log als verlopen sticker-tokens). Geen DB-rij per rotatie.
  Clock Points toont daarvan alleen een vorige sticker-QR waarvan de grace voorbij is:
  één zin met clock point, aantal en laatste moment (7 dagen). Verlopen schermcodes
  blijven in het auditlog.
- **Scherminstellingen** (lokaal en Clock Point): bovenaan « ‹ › » naar het eerste, vorige, volgende en laatste scherm. Clock Points in de volgorde van de lijst, lokalen op naam, alleen de locaties van de kijker.
- **Koppelen** (beheer, Clock Point → **Scherm**, of **Toestel toevoegen** op het beginscherm; route `time.clock-displays.pair` —
  buiten de Checkmate-whitelist): eenmalige code `XXXX-XXXX`
  (Crockford base32, 10 min geldig, max 1 actieve code/punt). Via Toestel toevoegen mag een medewerker dat ook, alleen voor haar locatie. De beheerder genereert de code → device tikt die in →
  `POST /api/v1/time/clock-displays/claim` maakt een **pending** claim → admin
  **bevestigt/weigert** expliciet → device pollt `claim-status` en krijgt
  `wpclk_`-token + `display_secret` + servertijd + offline-drempels.
  Het scherm stuurt bij claim zijn **MAC** (`device_hint`, zonder `:`) mee.
  Die verschijnt bij de koppelcode (huidig + pending) en in de
  **koppelgeschiedenis**. Staat het toestel in **WinProx OPS** (platform-
  inventaris), dan tonen we het **sticker-serienummer** (S/N) en de MAC apart.
- **WinProx OPS** (superuser): Platform → **Toestellen** + gsm-portaal `/ops/home`
  (korte alias `/ops`; `/ops/{token}` blijft werken) + QR op desktop. Aparte
  **PWA** “WinProx OPS” op het startscherm (scope alleen `/ops/`, zodat de
  gewone WinProx-PWA ernaast geïnstalleerd kan blijven).
  Bij registreren is het type **klokscherm**, **camera** of **sensor** (desktop en gsm).
  Gsm-portaal (na login): menu met **toestel registreren** (foto S/N),
  **toestel zoeken** (S/N/MAC), **gebruiker / nieuw wachtwoord**, en
  **help-vragen** (doorgestuurde assistent-vragen beantwoorden of verwijderen).
  Desktop: knoppen **Flash D1** en **Flash D1S** zoeken het klokscherm aan de USB van déze computer (CH340), ook als Toestellen op winprox.app openstaat. De knop kiest het programma: D1 is de klok van 24 november 2026 (`flash/d1/firmware.bin`), D1S is de huidige indicator-build met Sense en camera. Zelfde bootloader en partities. Type en MAC, flashen pas na Ja. Nee stopt. Het resultaat zegt of het gelukt is. Daarna MAC plakken bij het S/N (S/N↔MAC vast voor hergebruik). Een derde knop **CAM OV3660** flasht op dezelfde manier de camera (XIAO ESP32-S3) aan de USB; de knoppen staan boven de filters en tonen een teller tijdens het flashen. Bovenaan Toestellen staat per organisatie hoeveel camerafoto's er op de server staan en hoeveel GB (zie §5e).
  Tenant koppelt het scherm zelf via Klokscherm. Toewijzing + event-log;
  bevestigde claim matcht inventaris op MAC (`in_use` + clock point).
  Hangt die MAC aan een klokpunt of scherm, dan toont de rij het bedrijf
  (naam en adres), de locatie, de unit en het clock point, ook bij toestel
  zoeken op de gsm. Een clock point zonder unit toont bedrijf, locatie en
  clock point; de MAC mag met of zonder dubbele punten staan. Een MAC die
  alleen op voorraad staat, blijft zonder die regel. Op de gsm staat
  “op voorraad” alleen in het label.
- **Claims:** max 1 pending per punt (DB-unique via `pending_slot` generated column);
  zelfde device_hint retryt idempotent, ander device → `claim_pending`. Nieuwe code
  doodt open claims (`denied/code_reissued`); admin deny → `denied/admin`; verlopen
  claims → `expired` via `winprox:time-expire-clock-display-claims` (hourly) +
  `isPending()`-predicate dekt de scheduler-kloof. Cooldown: `throttle:10,1` op claim
  + max 5 claims/punt/uur.
- **Re-pair:** waarschuwing in UI; `ConfirmClaim` auditeert `display_unlinked`
  (`replaced_by_claim`) + `display_claim_confirmed`. `display_id` blijft; secret en
  device-token roteren → het oude toestel sterft en keert naar pairing-modus.
- **Ontkoppelen/roteren:** `Unlink` wist secret/token (display_id blijft voor het
  audit-spoor); `RotateSecret` roteert beide (scherm moet her-pairen). Ping met oude
  token → 401 → scherm wist credentials → pairing-modus.
- **Sense op de prikklok:** het D1S-scherm toont de vier kaders en post
  `POST /api/v1/time/clock-displays/sense` met dezelfde kloksleutel, alleen
  als Sense op dat Clock Point aan staat. Ping geeft `sense.enabled`, de
  grenzen, `sense.locale` en `sense.words` (de negen statuswoorden) mee.
  De Sense-sleutel zelf blijft weg.
- **Heartbeat:** `GET /api/v1/time/clock-displays/ping` (`X-WinProx-Clock-Key`)
  → `server_time`, `state`, naam/locatie, rotatie- en offline-drempels
  (`time.display_*` in `config/time.php`). Firmware: sync bij confirm én elke ping;
  amber banner na 24u offline, geen QR meer na 7 dagen. Dreigingsmodel "gestolen
  scherm" = revocatie; worker-gsm-binding (één gsm per uitvoerder) blijft de
  tweede fraude-laag.
- **PIN-login (no-phone fallback):** tik op het QR-scherm → lettertrie op
  voornaam → bij open dienst eerst **Pauze** of **Uitklokken** (of alleen
  uitklokken als de pauze al genomen is; bij lopende pauze: **Pauze stoppen**)
  → 4-cijferige PIN. `GET .../workers` levert actieve workers binnen de
  locatiescope (`canClockAt`) plus `presence` (`out`/`in`/`break`),
  `can_break` en `photo_rev` (8 hex, wijzigt met de foto; `null` zonder).
  De foto zelf komt via `GET .../workers/{id}/photo` met dezelfde
  kloksleutel (`ResolveClockDisplayWorkerPhotoAction`, zelfde scope als de
  lijst; JPEG, `private, no-store`, anders 404). `photo_url` (publiek pad)
  is verouderd en blijft enkel voor oudere firmware. `POST .../pin-clock` verifieert de PIN
  (`ConfirmWorkerClockPinAction`) en voert optioneel `action`
  `in`|`out`|`break_start`|`break_end` uit (zonder action: oude toggle
  in/uit). Pauze via `StartWorkBreakAction` / `EndWorkBreakAction` (één
  pauze per dienst, zelfde regels als het portaal). Bron
  `ClockSource::ClockDisplayPin`. Lockout per **worker** na
  `time.display_pin_max_attempts` (2) fouten voor
  `time.display_pin_lockout_seconds` (60s). `POST .../pin-setup` zet een
  ontbrekende PIN (2×) en prikt meteen. Pin-clock en pin-setup geven bij
  succes ook `worker_id` terug. `POST .../pin-change` vervangt een
  bestaande code na de huidige code, zonder te prikken. Audit:
  `worker.clock_display_pin_failed`, `worker.clock_display_pin_blocked_attempt`,
  `worker.clock_display_pin_set`, `worker.clock_display_punched`
  (direction `in`/`out`/`break_start`/`break_end`).
- **Rust-scherm / foto-album (slideshow):** per Clock Point max. 2 vensters
  (`album1/2_from|until`, zelfde conventie als aan-uren) plus één modus
  (`album_mode`: `none` | `photos` | `clock` | `flipclock` | `sense` | `black`; nieuw
  clock point = `none`, in de keuzelijst **QR-code** en bovenaan). Tijdens een
  venster toont het scherm foto's (10 s per beeld), een donkere wijzerklok
  (lv_meter, rode secondewijzer), een digitale flipklok (twee flap-tegels,
  knipperende dubbele punt), het Sense-scherm (temperatuur, vocht, CO₂, VOC),
  een zwart scherm (backlight uit; wifi en ping blijven lopen) of gewoon de QR;
  eerste tik → QR, tweede tik → PIN-login. Veeg op de QR naar links toont
  Sense vijf seconden, daarna de QR. Firmware die `black` of `sense` niet
  kent, valt terug op de foto's (zonder foto's: de QR).
  Upload op de Scherm-pagina met client-side vrije rechthoek
  (`wpCropImageFile`, `free: true`, langste zijde 480 px) + compressie — geen
  server-resize. `clock_display_images.clock_point_id NULL` = "toon op alle
  klokschermen" van de tenant: één gedeelde set. Het vinkje geldt bij het
  toevoegen; foto's die er al stonden blijven van die klok. Het scherm krijgt
  eerst de eigen beelden, daarna de globale (`queryForPoint`, expliciet op de
  tenant van het punt — de global scope is inactief zonder sessie, bv.
  device-API). Samen hooguit 12; eigen foto's vullen die plekken eerst. Sync:
  ping levert een
  `album`-blok (`version`, `mode`, `windows`, `images[{id,url}]`); de versie
  wijzigt bij elke upload/delete/venster-wijziging → firmware downloadt
  ontbrekende beelden via HTTPS (public-disk URL's zoals issue-foto's), wist
  weggevallen en draait offline verder uit flash. Max 12 foto's per scope.
  De klokken zijn puur lokaal (RTC) — geen downloads, altijd offline.
- **Geluid:** schakelaar op de Scherm-pagina per Clock Point
  (`display_sound_enabled`, standaard aan; `UpdateClockDisplaySoundAction`,
  bewaart meteen). Ping en claim-status leveren `sound_enabled`; de firmware
  bewaart de keuze en piept dan niet meer bij toetsen, prikkingen of het
  QR-scherm. Oudere firmware negeert het veld.
- Audit: `clock_point.display_pairing_issued`, `display_claim_confirmed`,
  `display_claim_denied`, `display_unlinked`, `display_secret_rotated`,
  `display_schedule_updated`, `display_sound_updated`,
  `album_windows_updated`; `clock_display.image_uploaded`, `image_deleted`.

### 5g.8 Klantstatistieken (`/klanten`, Time-entitlement)

- Zichtbaar overal waar `hasTimeModule()` geldt — Checkmate én Facility+Time.
  Facility zonder Time toont geen stats-UI (ook geen lege nul-blokken); met Time
  maar zonder bezoeken wél, met nulwaarden.
- **`/klanten`:** compacte stats per klant in de meta-regel — bezoeken, gewerkte
  tijd (`WorkDurationFormatter`) en bezochte werkadressen voor de lopende maand,
  met link naar het klantstatistiekenscherm.
- **`/klanten/{customer}/statistieken`** (`customers.stats`, Checkmate-whitelisted
  via `customers.*`): maandkiezer (`?month=YYYY-MM`), totale gewerkte tijd, aantal
  bezoeken, uitsplitsing per werkadres, CSV-export en print (zelfde patroon als
  `time.shifts.export`/`print`).
- Één bron: `SummarizeCustomerWorkStatsAction::handle(int $tenantId,
  CarbonImmutable $from, CarbonImmutable $to)` — de aanroeper vertaalt de gekozen
  periode naar absolute grenzen in de tenant-tijdzone; de Action vergelijkt enkel
  absolute tijdstippen. Aggregatie via `WorkVisit → Location.customer_id`.
- **Definitie (hard):** uren = WorkVisit-**aanwezigheidsduur**; shift-pauzes
  worden niet afgetrokken. Open bezoeken tellen tot `now()`. Een bezoek dat de
  periode overlapt telt één keer per periode; minuten worden geclampt op de
  periodegrenzen (30/09 23:50→01/10 00:20 = 10 min in september, 20 min in
  oktober). Locaties zonder `customer_id` vallen buiten de stats; gedeactiveerde
  werkadressen tellen historisch mee (join op tabelniveau, niet via
  `Customer::locations()` — die filtert `is_active`).

---

## 6. Personen (Backoffice + Teams)

**Doel:** drie pagina’s onder **Personen**. **Backoffice** = collega-gebruikers (login).
**Teams** = operationele teams + workers.
**Uitvoerders** (`/workers`) = tenant-breed zoek-/filteroverzicht (grote teams).
Worker-aanmelding loopt via **Clock Point-QR** (`/time/{token}`), niet via een aparte team-QR.
**Sector/hospitality (`InternalTeams`, `category_slug`) eruit.**

### 6.0 Rollen (drie actoren — hard)
- **Beheerder (`admin`)** — login-account; **kan alles**: collega-accounts aanmaken/bewerken/
  deactiveren, **bedrijfsgegevens** aanpassen, teams aanmaken/deactiveren, workers beheren,
  abonnement. (`superuser` = platformrol die kan overnemen, los van dit scherm.)
- **Medewerker (`employee`)** — login-account; **kan minder**: operationeel (dashboard, meldingen
  incl. goedkeuren, taken, locaties/units, kalender) + workers/teams-inhoud beheren. **Geen**
  categorieën wijzigen of aan teams koppelen (alleen bekijken), **geen** accountbeheer, **geen** bedrijfsgegevens, **geen** abonnement. Optioneel **beperkt tot
  toegewezen locaties**: vinkje **Alle locaties (ook nieuwe)** (`users.sees_all_locations`)
  of minstens één locatie, nooit geen.
- **Worker** — veldmedewerker **zonder login** (identificatie via naam + persoonlijk icoon op het
  QR-portaal). **Handelt taken af.** Elke worker kan **teamleader** zijn.
- **Teamleader** = een worker met vlag `is_teamleader`. Mag **iconen vrijgeven** (lockout + icoon van
  een collega-worker resetten) en **een gekoppelde gsm vrijgeven** — in het **veld-portaal**.
  Gsm vrijgeven: teamleader bevestigt eerst het eigen icoon, of de eigen pincode als PIN aan staat.
- Implementatie: `users.role` (`admin`|`employee`), `workers.is_teamleader` (bool). Géén losse
  "team-manager"-user-pivot meer (RBAC verloopt via `role`).

### 6.1 Collega-gebruikers (alleen admin)
- Lijst + aanmaken/bewerken/deactiveren van gebruikers, met **rol** (admin/medewerker);
  welkomst-/accountmail (set-password-link via reset-broker). `users.is_active` → inactief = geen login.
  Bij een nieuwe collega vult WinProx een sterk wachtwoord in (zichtbaar). De beheerder kan het
  aanpassen of een nieuw voorstel vragen. Bij bewerken blijven de velden leeg.
- Medewerker: vinkje **Alle locaties (ook nieuwe)** (standaard aan) of minstens één locatie
  (`SyncUserLocationsAction`, fout `location_required`). Nooit geen locatie. Migratie: bestaande
  medewerkers zonder locatie houden Alle locaties. Met Time-module:
  optioneel **prikklok-team** → gekoppeld worker-profiel (`workers.user_id`, telt niet dubbel als licentie).
- Sidebar **Personen → Backoffice** (`/team?section=backoffice`). Een medewerker ziet de collega’s van haar locaties (met Alle locaties: iedereen, ook beheerders). Teams: alleen teams met een uitvoerder van haar locaties, teams die overal inklokken en lege teams (`InternalTeam::scopeVisibleTo`). Alleen een beheerder voegt collega’s toe of bewerkt hun account. De cijfers op het beginscherm, overuren, alarmen en afwezigheidsaanvragen (ook de foto), Clock Points en het fotoalbum volgen diezelfde locaties. Ook de lijsten van meldingen en taken, de kalender, de export, de zoekbalk en de API volgen die locaties; een nieuwe melding kan alleen op haar eigen locaties. Onder Je organisatie kan een beheerder toelaten dat een medewerker ook de aanwezigheid van andere Clock Points ziet. Standaard uit.

### 6.2 Teams
- Sidebar **Personen → Teams** (`/team?section=teams`): teamlijst (geen checklists).
- Onder de titel staat «Eén team is genoeg om te starten…» zolang er geen team is.
  Zodra er een team is: «Beheer hier de teams binnen je organisatie en voeg uitvoerders toe».
- Lijst: teamnaam, aantal actieve workers, actief/inactief. Een klik op de
  teamnaam opent de teampagina (`/team/{team}`): gegevens, documenten,
  mededelingen en de uitvoerders van dat team. Een medewerker met gekozen
  locaties ziet alleen uitvoerders die aan minstens één van die locaties
  hangen. Filter **Locatie** staat op de lijst en op de teampagina en toont
  alleen teams en uitvoerders die aan die locatie gekoppeld zijn. Een team
  dat overal mag inklokken blijft staan, met al zijn uitvoerders. Uitvoerders
  zonder locatie verdwijnen tot u weer alle locaties kiest. Het aantal
  volgt die filter. Verwijderen van een team kijkt nog naar alle uitvoerders,
  niet naar de gefilterde lijst.
- **Documenten en mededelingen voor uitvoerders** hangen aan het team, niet aan
  de locatie. Ze staan niet op het unit-QR-portaal en tellen niet mee in het
  documentenquotum (10/20/30/40). Doelgroep: heel het team, of één uitvoerder
  (bijvoorbeeld een contract). Beheerlijst: filter **Doelgroep** (alle · heel het
  team · per uitvoerder), **Status** (actief · inactief · bij mededelingen ook
  verlopen) en zoeken (omschrijving/titel en naam uitvoerder); standaard
  actief + alle doelgroepen; volgorde teambreed eerst, dan per uitvoerder;
  25 per pagina. Een teller in de uitvoerdersrij (ballon «Documenten beheren» / «Mededelingen beheren») opent de lijst van dat team op die persoon.
  Een persoonlijk bestand verhuist mee als de
  uitvoerder van team wisselt; een teambreed bestand blijft op dat team.
  Zelfde bestandstypes als locatiedocumenten, max. 10 MB, privé-disk. Op Clock
  Point ziet de aangemelde uitvoerder alleen de eigen tegels, en alleen als er
  iets is — ook zonder Time. Download loopt via de sessie, niet via een
  publieke URL. Een teamleader ziet de contracten van collega’s niet. Een tegel
  met nieuwe inhoud staat direct onder de aanmeldkaart, met een blauwe teller.
  Zodra de uitvoerder die tegel opent, is alles wat dan zichtbaar is gelezen en
  keert de tegel terug naar onderen; nieuwe inhoud brengt ze opnieuw omhoog.
  Deze leesstand wordt per uitvoerder bewaard.
- **Geopend (team-documenten en -mededelingen):** kolom `opened_worker_ids` (JSON, uitvoerder-id's)
  op `team_documents` en `team_announcements` — **geen datum of uur** (privacy): geen audit-rij,
  `updated_at` blijft staan (`MarkTeamLibraryOpenedAction`, rij-lock in transactie). Document =
  geopend bij download door de uitvoerder via Clock Point (beheerder telt niet); mededelingen =
  alle zichtbare bij het openen van het scherm Mededelingen. Nieuw bestand of gewijzigde tekst →
  lijst leeg + `is_revised` (pil **Gewijzigd** i.p.v. **Nieuw**); status/doelgroep wijzigen laat
  de lijst staan. Clock Point: ongeopend bovenaan, geopend grijzer; teller op de tegel = ongeopend
  (mededelingen geopend tijdens dit bezoek blijven tot sluiten bovenaan). Beheer: knop **Geopend x/y**
  (actieve uitvoerders van de doelgroep) → popup per uitvoerder Geopend / Nog niet geopend
  (`ListTeamLibraryOpensAction`, Policy `update`).
- Aanmaken/bewerken (naam, `sort_order`, actief, **`clocks_all_locations`** voor invallers) — **aanmaken/deactiveren = admin**; inhoud
  bewerken = admin of medewerker. Geen sectorcopy.
- **Clock Point-QR** (Time-module, standaard aan): printbare QR → `/time/{token}` geeft een
  scan om in of uit te klokken. De e-mail-aanmeldlink is `/cp/{token}` (transactionele golden
  path: default-mailer + WinProx-template + groene CTA, §14.2; geen QR-afbeelding). In het
  QR-venster kunt u die link kopiëren of via WhatsApp delen. De link geeft
  **geen** scan: aanmelden, rooster, uren en verlof wel, inklokken op een vaste prikklok niet.
  Standaardnaam van het eerste
  Clock Point: **Aanmelden** (niet Inloggen/Inklokken); die generieke naam blijft op het
  portaal verborgen. Na een geslaagde aanmelding verdwijnt ook de kop **Aanmelden**
  (en een eigen Clock Point-naam); logo, hulp en welkom blijven. **Afmelden** sluit de
  portaal-sessie (opnieuw icoon of PIN); dat is geen uitklokken. De gsm blijft gekoppeld
  tot beheer of teamleader vrijgeeft. Geen knop **Aanmelden als andere medewerker**
  (ook niet bij icoon, PIN of blokkade). Op elk Clock Point-portaal staat het WinProx-icoon
  om de aanmeldlink op het startscherm van de gsm te zetten. Op Android tikt de uitvoerder
  het icoon: Chrome zet WinProx op het startscherm. Na Installeren toont het portaal alleen
  «WinProx wordt geïnstalleerd» (browser sluiten, daarna openen via het nieuwe icoon), ook na
  het browser-event `appinstalled` en bij installeren via het Chrome-menu: er komt geen
  «Klaar!»-scherm, want Android Chrome vuurt `appinstalled` al terwijl de WebAPK nog gebouwd
  wordt. Dat scherm heeft geen knop en blokkeert de pagina; een sessionStorage-vlag
  (`wp-pwa-installing`) toont het opnieuw bij herladen of terugkeren in dezelfde browsertab,
  zodat de uitvoerder niet in de browser verder werkt. Niet in de geïnstalleerde app zelf
  (standalone) en niet op iPhone. `appinstalled` verbergt wel de installeerknop. Ook zo in het OPS-portaal. Op iPhone via Deel → Zet op beginscherm.
  Het icoon opent `/time-portal/{tenant}`, dat doorverwijst naar de vaste aanmeldlink
  (`/cp/{qr_token}`), niet de sticker-URL en niet de draaiende scherm-QR. De service
  worker laat die doorverwijzing aan de browser over; volgt hij ze zelf, dan weigert Chrome
  het antwoord en toont de geïnstalleerde app "site niet bereikbaar". Die schermcode vervalt na het venster; een app die ermee geïnstalleerd
  is, gaat bij openen door naar die vaste link, zonder scan. Het icoon blijft zichtbaar
  na aanmelden. De manifest-scope is de site-root, zodat een Android-scan van sticker of
  klokscherm de geïnstalleerde app opent (bestaand icoon opnieuw zetten, anders houdt
  Android de oude scope). Op iPhone opent de camera Safari; daar blijft inklokken in die
  browser. **Push naar de gekoppelde gsm** (alleen die gsm, alleen in de app vanaf het startscherm, na een tik op
  Pushmeldingen aanzetten; de knop verdwijnt meteen bij toestemming of bij weigering,
  zonder de pagina te verversen): dienst
  gepubliceerd, gewijzigd of gecorrigeerd; verlof of recup goedgekeurd of geweigerd; nieuw
  document of nieuwe mededeling; een taak persoonlijk toegewezen (één keer per taak); een
  nieuwe teamtaak zonder vaste persoon (max. 1 push per kwartier per uitvoerder); na de
  dagelijkse tick één ochtendpush per uitvoerder met het aantal nieuwe wederkerende taken;
  taken pas na goedkeuring van de melding. **Herinnering bij vergeten in- of uitklokken**
  (Instellingen › Uurrooster, standaard aan, marge 1–60 min, standaard 5): nog niet
  ingeklokt de marge na de start van een gepubliceerd werkblok (bij glijtijd: einde van het
  inklokvenster; één push per blok, niet meer na het einde van het blok, niet bij een
  afwezigheid of goedgekeurd verlof die dag), en nog ingeklokt de marge na het laatste
  gepubliceerde blok van die inklokdag (één push per dienst). Zonder rooster geen
  herinnering. De uitvoerder zet het onderaan het portaal zelf uit (`workers.clock_reminders`).
  Geen sms. De melding bevat geen documenttekst. Bij geweigerde of geblokkeerde
  meldingen blijft **Meldingen staan uit** zichtbaar met stappen om ze in de
  telefooninstellingen weer toe te staan (Android: app-info én Chrome-site-instellingen
  voor winprox.app); **Opnieuw controleren** abonneert bij toestemming, toont de knop
  opnieuw als de vraag weer kan, en meldt anders dat ze nog uit staan. Lukt het
  abonneren niet, dan verschijnt een korte foutmelding. Na herstel abonneert de app opnieuw
  zonder verversen. In de browser verdwijnt het installatie-icoon zodra Android de app als
  geïnstalleerd meldt. Op een vaste prikklok is er vanuit dat icoon geen inklokknop; Checkmate klokt
  daar wel in en uit. Geen App Store. Zonder GPS-werkbezoeken blijven
  taakacties alleen-lezen (afhandelen via unit-QR). Met Time + GPS-werkbezoeken: teamtaken
  starten/afronden op Clock Point zolang er een open werkbezoek is op die klantlocatie;
  inspectiestops (unit check) ter plaatse op dezelfde bezoek-locatie, in stopvolgorde.
  Inklokken blijft onder Aanwezigheid (verse QR-scan).

### 6.3 Workers
- Sidebar **Personen → Uitvoerders** (`/workers`): zoek/filter op naam, team, locatie, status,
  plus **Te controleren** voor uitvoerders die een teamleader net aanmaakte.
  Zelfde tellers als op de teampagina: **document** en **mededeling**, met ballon
  «Documenten beheren» / «Mededelingen beheren». Klik opent de lijst van dat team
  op die persoon.
- Een teamleader maakt op Clock Point alleen voor- en achternaam. Die uitvoerder blijft
  als dashboardtegel **Nieuwe uitvoerder** tot beheer de persoon opslaat of deactiveert.
  Aanmaken in beheer zet die tegel niet.
- Per team: workers toevoegen (voor-/achternaam), blok **Inklokken op locaties**: bovenaan
  **Overal inklokken (ook nieuwe locaties)** (`workers.clocks_all_locations`), anders minstens
  één locatie (`location_worker`). Lege koppeling zonder vlag = op geen enkele locatie
  (wel op een Clock Point zonder locatie). Een locatie wissen (import ongedaan maken,
  starterpakket, klant) weigert `LocationDeletionGuard` zolang er een Clock Point aan hangt of ze
  de laatste locatie is van een beperkte medewerker of van een uitvoerder zonder Overal. Samenvatting «Locaties: A, B» of «Overal
  inklokken». Standaard bij aanmaken/import zonder locatiekolom: medewerker met beperkte
  locaties → zijn locaties, Overal uit; beheerder/onbeperkt → Overal aan. Een beperkte
  medewerker kan de vlag niet wijzigen (`WorkerPolicy::changeClocksAllLocations`), vinkt alleen
  eigen locaties aan/uit en andere gekoppelde locaties blijven staan
  (`SetWorkerLocationScopeAction`, audit `worker.location_scope_updated`). Zichtbaarheid voor een
  beperkte medewerker: uitvoerders van zijn locaties plus wie overal inklokt (vlag of team).
  Migratie: bestaande uitvoerders zonder locatie kregen de vlag. Lijst met **status-pills** + **Bewerken**; **teamleader-vlag**,
  icoon/gsm/PIN-reset, actief/inactief en verwijderen zitten in de bewerk-modal.
  Staat pincode aan, dan toont de lijst geen «geen icoon bevestigd» (aanmelden
  vraagt geen icoon) en staat **Icoon resetten** niet in de modal. Het blok
  Prikklok blijft weg tot er een actie is (gsm vrijgeven, pincode wissen of
  passkey verwijderen).
- **Optionele portretfoto** bij aanmaken/bewerken: uitsnede via Cropper.js (vierkant/rond), daarna
  client-side verkleind (max. ~400px); getoond in ronde avatar op **Time → Aanwezigheid**,
  **Uitvoerders** en **Teams** (zelfde stijl; zonder foto = initiaal; hover toont grotere preview).
- Icoon-set = **12** (zie QR-portaal); lockout automatisch na 2 foute pogingen.
- **Ontgrendelen** (sinds 17 dec 2026, één knop; vervangt Icoon resetten / Pincode resetten):
  `UnlockWorkerAction` heft de lockout op én wist de aanmeldmethode (audit `worker.unlocked`,
  payload `reset`). Pincodemodus: pincode weg, gsm blijft gekoppeld. Icoonmodus: icoon + toestel-
  koppeling weg (anders vraagt het onthouden toestel nog het oude icoon), klokscherm-pincode blijft.
  Passkeys blijven. Ook zonder blokkade bruikbaar (vergeten pincode/icoon). Beginschermtegel
  (1 persoon: voornaam + één bevestiging; meerdere: lijst), bewerk-modal en teamleader op het
  portaal (`TeamleaderUnlockWorkerAction`). In icoonmodus blijft Pincode resetten enkel voor een
  klokscherm-pincode.
- **Automatisch vrijgeven** na `tenants.worker_lockout_release_minutes` (Instellingen → Time,
  Nooit / 5 / 15 / 60 min, standaard 5), gelijk voor icoon en pincode: lui bij de volgende poging
  (`WorkerIconGuard::isBlocked`) en elke minuut via `winprox:workers-release-expired-lockouts`
  (audit `worker.lockout_expired`).
- **Clock Point-lookup** filtert op locatie van het Clock Point (`Worker::canClockAt` /
  `Worker::scopeClocksAtLocation`): checkmate, punt zonder locatie, overal-vlag van uitvoerder
  of **invallerteam** (`clocks_all_locations`), of gekoppeld aan die locatie.
- **Eén open WorkShift** per worker; **Verplaats naar hier** / «andere prikklok» verschijnt pas bij aanwezigheidsbewijs op dit punt (verse QR-scan of checkmate-vrijprik). Louter het startscherm (`/cp`, onthouden van een eerdere QR) toont gewoon **Ingeklokt** met de echte prikklok — geen elders-melding. Zonder scan blijft de neutrale hoofdactie **Uitklokken** (zelfde dienst: `presence_clock_point_id` + hop in `location_hops`, geen nieuwe shift). Een ander Clock Point op de **zelfde locatie** telt als dezelfde plek (`WorkShift::isPresentAtSamePlace` — punten zonder locatie: zelfde punt-id, of dezelfde naam als vangnet).
- **Thuisgroep (uurrooster):** optioneel `workers.default_unit_id` → unit met `roster_code` (zie §5g.5). Cel-plek `D1/G1` blijft apart.
- **Licentie:** actieve users + actieve workers **zonder** `user_id` (gekoppeld collega+worker = 1 licentie).

### 6.4 Desktop SSO — Microsoft Entra OIDC (v1)

**Status:** gebouwd. Knop **Inloggen met Microsoft** op `/login` als `ENTRA_CLIENT_ID` +
`ENTRA_CLIENT_SECRET` gezet zijn. Callback: `/auth/microsoft/callback`.
**Kosten:** geen extra SSO-SaaS (geen WorkOS). App-registratie zelf is **Entra ID Free (€0)**.
Wel nodig: een **eigen Microsoft-directory** (Azure-account). Aanmelden vraagt meestal
**creditcard ter verificatie**; Microsoft rekent Entra ID Free niet aan. Geen VM’s of andere
Azure-diensten aanzetten — anders wordt het pay-as-you-go. **Niet** het M365-ontwikkelaarsprogramma
(sandbox, vaak Visual Studio-abonnement, niet voor productie).

**Wie:** alleen beheerder (`admin`) en medewerker (`employee`) op een computer of tablet.
**Niet:** uitvoerders, Clock Point-QR, unit-QR, gasten, superuser. Op een smartphone opent ook e-mail + wachtwoord het beheer niet (`EnsureBackofficeDesktop`).

**Protocol:** Microsoft Entra ID via OpenID Connect (OIDC). Geen SAML, geen SCIM, geen Google,
geen betaalde SSO-dienst (WorkOS e.d.).

**Gedrag (wanneer de knop er is):**
- Alleen **bestaande** WinProx-users; e-mail moet gelijk zijn aan het Microsoft-account
  (`mail` of UPN). Geen match → weigeren, geen nieuw account.
- Geen automatische accounts (geen JIT): collega’s blijven via `CreateColleagueAction` +
  licentielimiet (collega's + uitvoerders).
- E-mail + wachtwoord blijft; `users.password` blijft verplicht (o.a. tenant-purge).
- `is_active=false` → weigeren. Superuser nooit via Entra.
- Zelfregistratie van een nieuwe tenant blijft e-mail + wachtwoord (geen “aanmelden met Microsoft”).
- API blijft Sanctum-tokens. SSO is geen koppeling met Ultimo/IWMS/CMMS.

**Voorwaarde — eigen directory.** Een app kan niet “buiten een map” bestaan. Zonder Azure-/Entra-
tenant toont App-registraties: *toepassingen buiten een map afgeschaft*. Oplossing: **Aanmelden
voor Azure** ([gratis Azure-account](https://azure.microsoft.com/pricing/purchase-options/azure-account))
met het WinProx-werkaccount. Daarna opnieuw **App-registraties**. Niet “Lid worden van het
M365-ontwikkelaarsprogramma”.

**App-registratie** (handmatig in [Entra admin center](https://entra.microsoft.com) — niet via
deze repo; Azure CLI ontbreekt lokaal):

1. **App registrations** → New registration. Naam: `WinProx`.
2. Supported account types: **Accounts in any organizational directory (Multitenant)** —
   geen persoonlijke Microsoft-accounts (Hotmail/Xbox).
3. Redirect URI, platform **Web** (allebei, exact zoals de browser de app opent):
   - Productie: `https://winprox.app/auth/microsoft/callback`
   - Lokaal: `http://localhost/auth/microsoft/callback` — Azure staat **http** alleen toe voor
     hostnaam `localhost` (niet `127.0.0.1`; die zou **https** eisen). `APP_URL` lokaal dus
     `http://localhost` (zonder poort in de Azure-URI).
4. **Certificates & secrets:** client secret aanmaken; waarde alleen in lokale `.env`, nooit in git.
5. API permissions (delegated, Microsoft Graph): `openid`, `profile`, `email`.
6. Bewaar Application (client) ID + secret intern. Placeholders: `.env.example` (`ENTRA_*`).
   `ENTRA_TENANT=organizations` (niet `common` — anders *unauthorized_client / not enabled for consumers*).

**Niet in v1:** wachtwoordlogin uitzetten, automatische user-provisioning, per-klant SAML,
SSO voor uitvoerders.

### 6.4a Berichten (1-op-1, opt-in)
Licht berichtensysteem (v1, beslist 15 dec 2026). Een uitvoerder of backofficemedewerker
stuurt een ander één bericht van max. 500 tekens. Voor meerdere mensen tegelijk blijft de
teammededeling (§6.2).
- **Aan/uit:** Instellingen → Berichten (`tenants.messages_enabled`, standaard uit). Checkmate:
  nooit (`Tenant::messagesEnabled()`, de route staat niet op de Checkmate-whitelist).
- **Bereik** (`messages_contact_scope`, `MessageContactScope`): `location` (standaard) = wie
  minstens één vestiging deelt, met dezelfde regels als de rest (overal inklokken, alle
  locaties, beheerder = alle), plus teamgenoten van een uitvoerder; `tenant` = iedereen.
  Symmetrisch, dus antwoorden lukt altijd zolang beiden bereikbaar zijn. Nooit de
  superuser, nooit gedeactiveerden (`ListMessageContactsAction`).
- **Gsm-portaal:** tegel Berichten met teller → gesprekken → gesprek (`ManagesPortalMessages`).
  Push zonder de tekst (`portal.messages.push_*`, opent `?open=messages`). Gesprek vernieuwt
  elke 20 s.
- **Beheer:** menu-item Berichten onder Personen, met teller (`MessagesNavLink`), pagina `/berichten`
  (`messages.index`). Geen push voor backoffice.
- **Privé (hard):** alleen afzender en ontvanger. Geen meeleesscherm, ook niet voor de
  beheerder of de superuser in de supportweergave (`DirectMessagePolicy`). Tekst versleuteld
  in de database (`encrypted` cast, kolom TEXT). Audit `direct_message.sent` met alleen ids.
- **Bewust geen API en geen webhook:** een API-sleutel hangt aan de oudste beheerder
  (`CreateApiTokenAction`); via de API zou een andere beheerder diens berichten lezen. Een
  webhook zou de tekst naar buiten sturen.
- **Wissen:** na 90 dagen (`data_retention.direct_messages_days`, `PruneDirectMessagesAction`
  in `winprox:retention-prune`). Uitvoerder of medewerker verwijderd → het hele gesprek weg
  (FK-cascade op beide kanten). Tenant verwijderd → alles weg. Eigen berichten zitten in de
  GDPR-export van een medewerker.
- **Niet in v1:** groepen, foto's, koppelen aan taken, vertaling, bewerken of wissen,
  leesbevestiging bij de afzender. Pas bouwen als klanten erom vragen.

### 6.5 NIET overnemen
Hospitality `InternalTeams`-component, `category_slug`, triage-categorieën, `SectorUiCopy`/JSON
sector-suffixes, marketing-query-params. Property→Location.

**Device:** desktop-first (beheer). **Bouwvolgorde:** ná de QR-portaal-build (deelt worker/team-model).

---

## 6b. Rapporten (list-export → later builder)

**Doel:** gefilterde zoekresultaten downloaden/afdrukken zonder aparte BI-module.

### Fase 1 (nu) — export op zoekschermen
- Knop **Download rapport** (`x-wp-list-export`) op filterpanelen: submenu **CSV** + **Afdrukken (PDF via Ctrl+P)**.
- Zelfde filters als de lijst; export = alle matching rijen tot harde limiet (5000), niet alleen de
  zichtbare pagina/groepslimiet.
- Datasets: **Meldingen** (incl. inspectierondes-filter), **Taken**, **Time/uren**, **Reserveringen**,
  **Unit checks**, **Unitmetingen**, **ESG-metingen** (alleen met ESG-module / Policy).
- Architectuur: filter-DTO → **Export*Action** (tenant + actor-vrij; geen HTTP in Action) → dunne
  CSV/print-controller + Policy `viewAny`. Print = backoffice-kaartlayout; CSV = data-tabel.
- **Geen** server-Excel/Word/PDF-libraries in fase 1.

### Fase 2 (later) — Organisatie → Rapporten
- Sidebar onder Organisatie: **Rapporten** (naast Instellingen / API / Abonnement).
- Opgeslagen configs (naam, dataset, filters, kolommen, formaat), periodes, evt. geplande mail.
- **Hergebruik exact dezelfde Export-Actions** — geen tweede querypad.

---

## 7. Abonnement (proefperiode / plan)

**Doel:** abonnementsstatus (admin): proefperiode/grace, planlimieten, export/purge.
Bron: `Subscription.php`, `subscription.blade.php`, `Tenant.php`, `config/billing.php`,
`EnsureActiveSubscriptionOrTrial`. **WinProx (maand, 5/10/25/50 licenties, Time inbegrepen) + Corporate op maat. Betaling maandelijks via Stripe Checkout (`STRIPE_OFFER_CHECKOUT`, default aan). Tenants kiezen zelf een formule (`BILLING_ALLOW_SELF_ACTIVATION`, default true); Corporate blijft op aanvraag / Superuser.**

### 7.1 Status & toegang (behouden, generiek)
- Tenant-velden: `trial_ends_at`, `billing_plan`, `billing_active_until`, `billing_units_cap`
  (Corporate: afgesproken licenties; documenten tot 500; units onbeperkt), `is_active`, `stripe_customer_id` (optioneel).
- `hasFullAppAccess()` = trial **of** betaald **of** grace; middleware blokkeert de app
  (behalve `billing.*`, `faq.*`, logout) wanneer geen toegang.
- **Proefperiode-capsule** (dashboard §1 + dit scherm): resterende dagen + de vijf
  battery-PNG's (`public/images/battery1.png`–`battery5.png`, vol=groen tot leeg=rood).
  Niveau altijd over de **laatste 30 dagen** (6 dagen per blok); meer dan 30 dagen resterend
  = vol. Geen animatie.

### 7.2 Plannen
- **WinProx** (`winprox_5` / `winprox_10` / `winprox_25` / `winprox_50`): **maandelijks**,
  gemeten in **licenties** (collega's met login + uitvoerders). **Units = licenties × 10**
  (50 / 100 / 250 / 500). **Documenten** los: 10 / 20 / 30 / 40. Locaties en foto's onbeperkt
  (elke nieuwe locatie krijgt automatisch een unit «Hele locatie» die meetelt). Compacte
  prijskaart: maandpakket · units/documenten · *Prikklok, uurrooster, CIAO (RSZ) inbegrepen.*
  Geen IoT/ESG/API-vermelding op deze formules (alleen Corporate). Clock Point blijft de
  aanmeld-QR.
- **Prijs (maandelijks via Stripe):** **59€** (5), **99€** (10), **199€** (25), **349€** (50).
  Euroteken na het bedrag (NL/FR/DE/ES/IT); in EN vóór (€59).
- **Trial:** zelfde limieten als **winprox_5** (5 licenties, 50 units, 10 documenten), Time
  inbegrepen, geen IoT/ESG/API.
- **Corporate:** vanaf **100 licenties** of wanneer API/webhooks nodig zijn.
  Superuser zet `billing_plan=corporate` + `billing_units_cap` via Platform → Organisaties
  (zelfde plan-kiezer). Op dat scherm heet het getal **licenties**. Zolang de tenant op Corporate zit, kan die zelf geen andere
  formule kiezen, ook niet via Stripe. Alleen een Superuser wijzigt het plan.
  **API & webhooks:** het scherm staat alleen voor de superuser in de supportweergave van die organisatie.
  De beheerder ziet het menu-item niet. Op Abonnement staat dat WinProx de koppeling regelt (`info@winprox.app`).
  Een nieuwe sleutel hangt aan de oudste actieve beheerder van die organisatie, zodat de API op die tenant blijft.
  De status op Abonnement toont het afgesproken aantal licenties (`billing_units_cap`).
  Dat getal is de seatlimiet (collega's + uitvoerders). Documenten zijn beperkt tot 500.
  Units, locaties en foto's zijn onbeperkt.
  **Jaarlijks** (365 dagen) of op maat; niet via Stripe Checkout.
  Time + IoT + ESG + API. Prijs op maat (geen Stripe price_id).
- **Checkmate** (`checkmate` / `checkmate_trial`): veldwerk-preset op hetzelfde product —
  inklokken, uren, CIAO en GPS-klantbezoeken (blokkerende straal, default 100 m)
  + `customers_on_location`. Geen Time-module: geen uurrooster en geen verlof.
  Locaties krijgen «Hele locatie»-units (upgrade naar Facility zonder data-kloof).
  **5€ per actieve uitvoerder per maand**; aantal licenties via `billing_seats_qty`.
  Proef (`checkmate_trial`): **25 licenties**, 30 dagen — Abonnement toont Checkmate-copy
  (geen Facility-units/documenten).
  `checkmate_mode` whitelist: Dashboard, Plaatsen (Klanten/Locaties; Units niet
  in menu), Uitvoerders, Time, Instellingen, Abonnement. Categorieën stil
  (default «Klantlocatie»). Locatie-detail zonder units-lijst,
  documenten/mededelingen. Klant-CSV maakt werkadressen (+ stille site-unit);
  Facility-locatie-import op Locaties verborgen. Eén Clock Point («Aanmelden»):
  geen extra, geen deactiveren, geen vestigingslocatie. Portaal: klok,
  klantbezoek, pauze, Mijn uren. Dashboard: pulserende kaart met actieve
  uitvoerders zonder rijksregisternummer (de naam linkt naar die uitvoerder).
  Die persoon zet tegels weg in **Weggezette kaders**. **Wat is er nieuw?** gaat er niet in.
  Volledige spec: `docs/CHECKMATE.md`.
- **Instellingen — klanten op locatie** (`tenants.customers_on_location`): toont
  **Klanten** in het menu (Facility) of forceert aan op Checkmate. Locaties koppelen
  aan een klant (DDT/GPS op de locatie). Uit = eigen sites (bv. crèche).
- **`winprox_100`:** blijft in config (niet in catalogus).
- Plankaarten + vergelijkingstabel op publieke `/pricing` (informatief + trial-registratie).
  Rechtsboven een knop **Afdrukken** (`window.print()`); bij afdrukken verdwijnen de menubalk,
  de knoppen en de schaduwen, en blijven plankaarten en tabelrijen heel op één pagina.
  In de app: status + limieten + **formule activeren** (Stripe Checkout indien geconfigureerd;
  anders gesimuleerde activatie in lokale/dev-setup zonder price IDs). Superuser kan ook
  toewijzen via Platform.
- **Grace-periode** na verloop behouden.

### 7.3 Stripe
- Checkout **zichtbaar** wanneer `STRIPE_OFFER_CHECKOUT` (default aan) + `STRIPE_SECRET` +
  maandelijkse `STRIPE_PRICE_WINPROX_*` (zie `.env.example`).
- Webhook: `checkout.session.completed` (activeren), `invoice.paid` (verlengen
  `billing_active_until`), `customer.subscription.deleted` (beeindigen).
- Corporate **niet** in Stripe. Peppol-/boekhoud-PDF’s: later (Stripe blijft incasso).

### 7.4 Gegevens verwijderen (tenant purge)
Self-service wispad voor tenant-admins (niet medewerkers), onder Abonnement.

**Trial** (`Tenant::purgeTrack() === trial`):
1. Export aanbieden (`account.data-export`) + checkbox + wachtwoord.
2. Bevestigingsmail naar **alle** admins → link zet status “bevestigd via e-mail”.
3. Admin voert uit (opnieuw wachtwoord) → SQL-snapshot **zonder media** → hard delete tenant (cascade) → resultaatmail met tellingen; snapshot 30 dagen.

**Betaald / grace / legacy** (`paid` track):
1. Zelfde start (export + wachtwoord) → mail naar alle admins.
2. Na bevestiging: **cool-down 7 dagen**; mail met “wordt doorgvoerd op [datum uur] door WinProx-administratie”.
3. App-banner: “Nog X dagen tot verwijderen…”. Reminder-mail op **T−2**.
4. Alleen **superuser** voert uit ná gepland tijdstip → snapshot → delete → resultaatmail.
5. Snapshot retentie **30 dagen** (`winprox:tenant-purge-maintenance`).

**Verlopen proef zonder abonnement** (`expired_trial` track, automatisch):
1. Na trial-einde: login blijft mogelijk **alleen** voor billing/abonnement (`EnsureTenantHasAppAccess`).
2. **T+7**: waarschuwingsmail naar **alle** admins (locale per admin) + plan auto-purge op **T+14**.
3. **T−2** (T+12): reminder-mail; CTA abonneren + exportvermelding.
4. **T+14**: scheduler voert purge uit via dezelfde `ExecuteTenantPurgeAction` (snapshot + hard delete).
5. Abonnementsactivatie annuleert openstaande `expired_trial`-aanvragen.
6. Self-service purge mag naast dit spoor bestaan (één open aanvraag tegelijk).
7. Bij elke geplande purge (paid cool-down of expired_trial) ook interne mail naar `info@winprox.app`
   (`tenant_purge.ops_notification_email`).

**Nooit gebruikt account** (`unused` track):
1. Zelfregistratie zonder **e-mailverificatie** blijft geblokkeerd (`EnsureUserEmailIsVerified`);
   publieke pagina's en QR-portalen blijven wel open. Bevestigingsmail: dezelfde preflight als promo
   (geldige syntax; geen verzending naar eerder gebouncete adressen). Uitschrijven van marketingmails blokkeert deze bevestigingsmail niet.
2. **T+7** (`unverified_registration_days`): `winprox:tenant-purge-maintenance` wist de tenant via
   dezelfde `ExecuteTenantPurgeAction` (snapshot + hard delete), **zonder** mail naar het
   (mogelijk valse) adres.
3. Superuser kan zo'n account ook meteen wissen in `/platform/tenants` — organisatienaam typen ter
   bevestiging; badge “E-mail niet bevestigd” markeert verdachte aanmeldingen. Het bevestigingsvenster
   toont eerst de aantallen die verdwijnen (`CollectTenantPurgeCountsAction`, alleen wat > 0 is).
4. Audit blijft op platformniveau bewaard (`tenant_purge.unused_deleted`, zonder `tenant_id`).
5. Collega's die een beheerder zelf aanmaakt gelden meteen als geverifieerd (geen zelfregistratie).

**Wat wordt gewist (alle sporen):** alle tenant-rijen (cascade + expliciet voor `audit_logs`,
`contact_messages`, `tenant_purge_requests`), alle bestanden op de publieke disk
(`ExecuteTenantPurgeAction::MEDIA_PATH_COLUMNS` + de tenant-mappen) en de API-tokens, sessies,
reset- en e-mailtokens van de tenant-gebruikers. De afmeldlijst (`email_unsubscribes`) blijft bewust
staan. Nieuwe upload-kolom of tenant-tabel: toevoegen aan `MEDIA_PATH_COLUMNS` en
`CollectTenantPurgeCountsAction` (`TenantPurgeTest` faalt anders). De resultaatmail toont alleen
aantallen > 0.

Config: `config/tenant_purge.php`. Actions onder `app/Actions/TenantPurge/`.

### 7.4a Bewaarde bestanden
Onderaan Abonnement staat voor een Time- of Checkmate-beheerder het kader **Bewaarde bestanden**, ook als er nog geen bestand is. Het lopende jaar en het vorige jaar blijven in het scherm. Op 1 februari gaat het jaar daarvoor in een zip (uurrooster, geklokte uren, aanvragen; Checkmate alleen de geklokte uren), drie jaar beschikbaar. Foto's bij een aanvraag blijven zes maanden bij de aanvraag en daarna nog één maand in een maandbestand in hetzelfde kader. De publieke prijspagina toont het kader niet.

**Metingen (Sense, unitmetingen, ESG), elke organisatie:** een jaar na de oudste meting die nog in WinProx staat, zet `winprox:retention-prune` de eerste 6 maanden in één zip in dit kader (`ArchiveTenantMeasurementsAction`, soort `measurements`). Het kader verschijnt dan ook voor een organisatie zonder Time. De zip blijft één maand (een late run: minstens een maand). Het beginscherm meldt het aan wie Abonnement mag beheren, en waarschuwt de laatste week. Op dezelfde twee momenten gaat er een e-mail naar die beheerders en naar elke superuser, elk in de eigen taal (`SendMeasurementArchiveMailsAction`, elke mail één keer per zip; een mislukte mail wordt de volgende dag opnieuw geprobeerd en houdt de zip nooit tegen). Daarna wist dezelfde job die metingen (alles vóór het einde van het blok) en de zip. Zonder zip wordt niets gewist. Zo staat er altijd minstens 6 maanden online. Opvolgtaken bij een ESG-meting blijven.

### 7.5 NIET overnemen
`micro_hospitality`, hospitality-trialplan-split, demo/marketing-query-params, sector-subtitels,
battery-PNG-widget als losse kaart (de vijf PNG's zitten in de compacte capsule).

---

## 8. FAQ & kennisbank (+ WinProx-assistent)

**Doel:** in-app FAQ-accordeon voor ingelogde gebruikers; voedt de **help-chat/assistent**
(zie dashboard §1). Bron: `faq.blade.php`, `lang/*/faq.json`, `lang/*/page-help.json`,
`HelpChat.php`, `config/help_chat_faq.php`, `config/help_chat_page_help.php`,
`HelpChatKnowledgeBaseEntry`, `HelpChatUnansweredQuestion`.

### 8.1 FAQ-pagina
- De ?-popup (paginahulp) heeft rechts van de titel een printicoon. Afdrukken toont alleen die hulp.
- Accordeon met FAQ-items per **slug** (geen DB-categoriemodel nodig). Facility-specifieke items
  (bv. interne teams, opvolging, **microsoft_login** voor desktop SSO) **herschrijven**
  (geen contractor-flow).
- **V2-opslag: `lang/[locale]/faq.json`** (4 talen, pariteit) — **niet** de oude dubbele
  JSON+PHP-opslag. Let op cross-platform regel: vermijd `__('FAQ')` dat botst met een `faq`-groep;
  gebruik unieke per-page keys.

### 8.2 WinProx-assistent (help-chat)
- Volgorde: **tenant-inzicht** (DB-tellingen) → **kennisbank** → **pagina-hulp-patronen**
  (`config/help_chat_page_help.php`, zelfde bron als handleiding) → **FAQ-samenvattingen**
  (`config/help_chat_faq.php`) → **handleiding doorzoeken** (alle `page-help`-hoofdstukken +
  Aan de slag via `HelpChatPageHelpMatcher::searchManual`) → **geen match** (niet opslaan).
  Een kennisbankpatroon matcht als de vraag dat patroon bevat, of als een woord van
  minstens 8 tekens uit het patroon in de vraag staat. De opgeslagen zin
  «Ik weet niet hoe ik moet inchecken» antwoordt daardoor ook op «inchecken»,
  vóór de handleiding.
  **Geen automatische helpdesk-mail** — na elk antwoord knop **Doorsturen naar helpdesk**
  (`EscalateHelpChatAnswerAction`: mail + opslaan in `help_chat_unanswered_questions` voor
  superuser-overzicht), ook wanneer de assistent wél een antwoord gaf.
  Beantwoordt de superuser de vraag (Platform → Help of Ops), dan ziet de vraagsteller het
  antwoord 30 dagen in de assistent, met een stip op de knop tot het venster geopend is.
  Een portaalvraag heeft geen account en krijgt geen antwoord in de assistent.
- Rate-limit (bv. 30/min). Gekoppeld aan de FAQ (§dashboard-assistent = dezelfde feature).
- Op het **Clock Point-portaal** staat dezelfde knop. Antwoorden komen uit dezelfde hulp.
  Na elk antwoord kan de vraag worden doorgestuurd naar de helpdesk. Er is geen
  beheeraccount: de mail en het overzicht noemen het Clock Point en de organisatie.
  Het tenant-overzicht (tellingen) blijft in het beheer.
- Onderschrift: bij **NL**-locale hulplijn als plain text in het beheer; op Clock Point
  en in andere talen staat die regel niet.
- **Superuser-beheer** (buiten dit menu): doorgestuurde vragen (knop **Beantwoorden** →
  kennisbank-item) + Q&A-kennisbank. Kennisbank-antwoorden krijgen **vertaalslots** voor alle
  overige talen; vertaling via **Platform → Vertalingen (Ollama)** (zelfde pipeline als
  meldingen/checklists).

### 8.3 NIET overnemen
Contractor/owner-FAQ-slugs, hospitality-only help-chat-entries, real-estate `how_it_works`-flow,
dubbele FAQ-opslag, sector-suffixes, mojibake (DE umlauts correct: ä/ö/ü/ß), foutieve facility-copy.

---

## 9. Juridische documenten (legal)

**Doel:** statische juridische documenten (privacy, voorwaarden, cookies, DPA, subverwerkers),
publiek + in-app, per taal. Bron: `routes/web.php` (legal.*), `layouts/legal.blade.php`,
`legal/content/{locale}/*`, `config/legal.php`.

### 9.1 Documenten & weergave
- Vijf documenten: **privacy, voorwaarden (terms), cookies, DPA, subverwerkers**.
- Per-locale inhoud; **laatst bijgewerkt**-datum (config); navigatie tussen documenten.
- Facility-ingelogd: opent in **nieuw tabblad** vanuit sidebar; geen "← WinProx"-marketingterug.

### 9.2 V2-opzet
- **Eén schone legal-layout** met token-CSS/`wp-*` (geen aparte Arial `legal-pages.css`-stack;
  eigen Vite-entry mag volgens stijlregel, maar dan token-gebaseerd).
- Labels/meta in `lang/[locale]/legal.json` (4 talen). Operator-/jurisdictieblok uit config.
- **Geen** acceptatie/versietracking (zoals V1) tenzij later gewenst.

### 9.3 NIET overnemen
`DemoSectorCopy` + `?sector=`-marketing, dubbele nav-labels, Arial niet-token CSS-stack.

---

## 10. Contact

**Doel:** eenvoudige contactpagina. Bron: `contact.blade.php` (gast), `contact-auth.blade.php`
(ingelogd). V1 = **geen** formulier/tabel, enkel **mailto** + verwijzing naar de assistent.

### 10.1 V2
- Ingelogd: app-layout, kaart met dashboard-link + **mailto** (`info@winprox.app`) + verwijzing naar
  de **assistent** rechtsonder.
- Gast: publieke layout, mailto + login-verwijzing.
- Sidebar-label **vertaald** (niet hardcoded "Contact").
- **BESLIST: mailto behouden** (zoals V1) + verwijzing naar de assistent; geen formulier/tabel.

### 10.2 NIET overnemen
Hospitality/facility lead-copy-varianten (één facility-copy), demo/marketing-query-params,
foutieve `card_body_facility` (hotel-tekst in DE).

---

## 11. Welcome / landingspagina (publiek)

**Doel:** publieke marketing-/landingspagina. **Facility-only, voorlopig ZONDER demo.**

**SEO / meertaligheid (hard):** elke marketingpagina heeft een **unieke URL per taal**
(`/{locale}/`, `/{locale}/hospitality|industry|healthcare|government|realestate|work-on-location`, `/{locale}/pricing`,
`/{locale}/contact`, `/{locale}/legal/…`). `/` en oude paden zonder prefix **redirecten** naar
de gelokaliseerde URL. Oude `/{locale}/promo` **301** naar de campagne-landing (met `ref`) of
`/{locale}/government`. In `<head>`: hreflang + canonical. Sitemap: `/sitemap.xml` (vermeld in
`robots.txt`). **`/llms.txt`** (index) + **`/llms-full.txt`** (Markdown-dump van fiches en
juridische pagina's) + **`.md`-varianten** van `/{locale}/docs/…` en `/{locale}/legal/…`.
Die crawler-URL's zijn **zonder sessiecookie** (`Cache-Control: public`) zodat Perplexity `fetch_url`
en soortgelijke tools geen login-achtige `Set-Cookie` zien. `robots.txt` laat PerplexityBot /
Perplexity-User expliciet toe.
**IndexNow** (Bing e.a.): key-bestand in site-root +
`php artisan marketing:indexnow-submit` na deploy/content-wijziging (`config/indexnow.php`).
App/QR-portals blijven cookie/`?lang=` (geen SEO-prefix).
**Marktdomeinen:** `winprox.be` (nl + fr) en `winprox.nl` (nl) naast `winprox.app`; beide staan online sinds 18 december 2026.
Live per markt via `MARKETING_BE_LIVE` / `MARKETING_NL_LIVE` (server-`.env`, `config/marketing.php`; standaard uit, zodat een deploy vóór DNS niets openzet).
Uit: apex én www 302 naar `.app`, geen hreflang. Aan: marketing, juridisch en fiches
blijven op het domein; hreflang `nl-BE` / `fr-BE`; app-paden 302 naar `.app`.
`MARKETING_*_PERMANENT=true` maakt die redirects en `www` → apex 301.
Login, mail en `APP_URL` blijven op `.app`. `.nl` verschijnt pas in hreflang als het live is.

**Markt-specifieke zichtbaarheid** (per marktrij in `config/marketing.php`):
- `hidden_paths` — publieke paden die op die markt 404 geven (`.nl`: `/checkmate`;
  Checkmate/CIAO is een Belgisch product). `MarketingDomain::routeHidden()` deelt dezelfde
  beslissing met nav, hero-tegel, related links, sitemap, video-entries, hreflang en
  `llms.txt`. Bare `/checkmate` zonder locale redirect naar `.app`.
- `hidden_doc_sections` — productdocs-kaarten met `"key"` (bv. `checkmate` in
  `features.full` en `technical.right`) die op die markt uit HTML én Markdown verdwijnen
  (`MarketingDomain::filterDocSections`). Alleen kaartniveau, geen zinsfiltering.
- `hidden_faq_items` — FAQ-slugs uit `config/faq.php` die op die markt wegvallen
  (`.nl`: `checkmate`, `ddt_number` — Belgische RSZ). `FaqSections::orderedItems()`
  filtert, dus FAQ-pagina én FAQPage-JSON-LD blijven automatisch gelijk.
- **Vertaal-overlay:** `lang/markets/{market}/{locale}/{page}.json` merged bovenop
  `lang/{locale}/{page}.json` (`JsonTranslationLoader`, markt via `MarketingDomain::marketKey`).
  Alleen verschillende keys; `.nl` bevat nl-NL-woordkeuze (mobiel i.p.v. gsm,
  salarisadministratie i.p.v. sociaal secretariaat) en CIAO-loze varianten van
  overgebleven marketingteksten. Productkaarten die de overlay aanpast
  (`winprox_time`, `time_clock`, `measurements`, `summary`, `privacy`,
  `outbound_webhooks`) worden op `key` gemerged, niet op hun plaats in de lijst.
  Lijstregels blijven een nummer. `npm run check:locales` faalt als zo'n nummer
  in de basis ontbreekt of naar een ander type wijst, en als die `key`-waarde
  tussen de talen verschilt. Twee regels die van plaats wisselen vangt dat niet.
  `lang/markets` is géén locale (parity-script filtert op tweeletters).
  Console/queue hebben geen markt → basis-nl.

### 11.1 Structuur (minimaal — eerste gesprek)
- **Nav:** WinProx-logo, **taal-pillen**, **Prijzen**, **Features-overzicht**, **Prikklok**
  (`/{locale}/prikklok`, WinProx Time), **Checkmate (CIAO)** (`/{locale}/checkmate`, verborgen
  op winprox.nl), **Meer** (about, technical, API & Webhooks), **Inloggen**, **Gratis proberen**.
  Geen module-badges (Facility/Time/ESG/IoT) in de nav. Navlabel **Prikklok** blijft het zoekwoord;
  de pagina en het bestaande Time-logo dragen de naam **WinProx Time**.
  Drie korte kaarten op die pagina: Time, Sense, Trace. De uitleg staat op
  `/{locale}/prikklok/sense` en `/{locale}/prikklok/trace`. Productfiches en
  `docs/legal/` verwijzen alleen. De Trace-afspraak staat in `docs/legal/trace/`.
- **Hero (één viewport):** foto `images/welcome/welcome_reception.jpg` in een afgerond kader
  (niet pagina-breed); copy-kader (80% dekkend beige) **op** de foto, links, zodat de
  receptie rechts zichtbaar blijft.
  *Bespaar als een PRO.* · *Digitale prikklok. Minder administratie.* ·
  *Urenregistratie, meldingen, taken en metingen. WinProx registreert, organiseert en volgt op.
  Zo bespaart u tijd en voorkomt u fouten.* · **Scan → Prik → Uren → Secretariaat**
  (met iconen) · CTA's **Gratis proberen** / **Bekijk hoe het werkt**.
  Over de kaders een vierkant geel **Checkmate-bord**: badge *Checkmate* ·
  *Check in and out @ work* · beperkte formule voor in-/uitchecken op locatie
  (schoonmaak nu; bouw niet algemeen beschikbaar) · **€5 per uitvoerder per maand**
  (Checkmate-prijs, niet de prijs van CIAO in gewone pakketten) — linkt naar
  `/{locale}/checkmate`. Verborgen op winprox.nl.
  Geen GPS-claim. CIAO in gewone Belgische pakketten via Instellingen (RSZ-koppeling met
  ondernemingsnummer wordt bevestigd vóór doorgifte). Bouw-RSZ blijft achter scope, niet live.
- **Klokblok:** bestaand Time-logo (`images/welcome/winprox_time_module_logo.jpg`, zelfde asset
  als de Time-featurepagina) in het bestaande klokblok; CTA's Ontdek WinProx Time / Bekijk de prikklok.
- **Video:** korte demo (`video/welcome.mp4`, alle talen) onder de hero, met ruimte erboven.
  Geen assistent-clip in de topnav.
- **Footer:** productfiches, juridisch, contact.
- **Facility, Time, ESG, IoT, CIAO** blijven in productfiches, pricing, sectorlandings en handleiding —
  niet als module-secties op de homepage. Time is de herkenbare naam voor prikklok, uren en rooster
  binnen WinProx. Facility-werkorganisatie (meldingen, taken, inspectierondes) hoort bij de gewone
  licentiepakketten, geen extra SKU. Corporate is een contractueel aanbod voor grotere organisaties;
  ESG, IoT en API zijn mogelijke onderdelen. Uitzondering: het hero-Checkmate-bord mag de beperkte
  formule aankondigen (geen 100 %-bouwclaim).

### 11.2 Zonder demo (voorlopig)
- **Verwijderen:** alle "Probeer demo"-CTA's, `demo.index`-links en de flow-stap "demo".
- **Hoe werkt het** → herschrijven naar productflow: **1) QR scannen & melden · 2) taak naar team ·
  3) afgehandeld** (i.p.v. demo→register→login).
- **QR-leaflet:** behouden als **illustratie** (statisch voorbeeld); **geen** live demo-portaal-link
  (`WelcomePageDemoPortal`) zolang demo uit staat. Later eventueel koppelen aan een echt voorbeeld.
- Demo kan in een **latere fase** terugkomen (apart beslissen).

### 11.3 Schoon maken (V2-regels)
- `DemoSectorCopy::trans(...)` → **`lang/[locale]/welcome.json`** (4 talen, pariteit), unieke keys.
- **Geen** sector-/marketing-query-params (`$publicMarketingFlow`, `?sector=`), geen sector-redirects
  in de `/`-route.
- **`wp-welcome-*`** CSS behouden maar **token-gebaseerd** (emerald + neutralen, geen losse hexen);
  geen inline Tailwind-soup. Publieke layout (`layouts/public`).
- Screenshots: eigen, actuele WinProx-screenshots als assets (TODO) i.p.v. de oude.

### 11.4 NIET overnemen
Sector-hub/real-estate/hospitality welcome-varianten + `/`-sector-routing, demo-flow, marketing-query-
params, `DemoSectorCopy`. Property→Location in copy.

### 11.5 Campagne-landings (geen productsectoren)
Zes **campagne-landings** (`/{locale}/hospitality|industry|healthcare|government|realestate|work-on-location`): één
Facility-product, sectorvoorbeelden in de copy. Alle zes mogen langer (e-mailbezoeker).
Video: speler als het bestand bestaat (`{slug}_promo_{locale}.mp4` e.d.); elke landing
reserveert de videoplek (placeholder tot het bestand er is). Government-NL valt tijdelijk
terug op `video/nl/issue_nl_01.mp4` tot er een eigen government-video is. Vastgoed gebruikt
per taal `video/{locale}/hospitality_long_{LOCALE}.mp4` tot er een eigen vastgoed-video is.
Schoonmaak/bouw (`work-on-location`) gebruikt per taal `video/welcome_cleaning_{LOCALE}.mp4`
(nu NL + EN; andere talen placeholder tot het bestand er is).
Geen demo-CTA, geen prijs op de landing, geen “geen langdurig contract”. CTA’s alleen in de hero.
Foto’s per sector via `SectorLandingVisuals` (`public/images/landing/…`); ontbrekende assets
vallen terug op de tekstlayout. Vastgoed gebruikt `images/landing/general/`; de sluitbanner
legt witte copy over het donkere vlak van `welcome_07.jpg` (volledig beeld, beide personen zichtbaar).
Industrie gebruikt `images/landing/industry/` met gemixte beeldgroottes (compact, breed, feature)
en een sluitbanner met linkse scrim. Horeca gebruikt `images/landing/hospitality/` met selectie
(compact, breed, tall) en een sluitbanner met scrim. Zorg gebruikt `images/landing/healthcare/`
met selectie (compact, breed, tall, feature) en een sluitbanner met scrim. Overheid gebruikt
`images/landing/gouvernment/` met selectie (compact, breed, tall) en een sluitbanner met scrim.
Schoonmaak/bouw (`work-on-location`) gebruikt `images/landing/work_on_location/` (hero,
`screenshot_cleaning.jpg` naast “Wie is waar”, `image02` links van de workflow-stappen,
plaatsen, rollen) plus `images/landing/general/` voor waarom en sluitbanner met scrim.
Vroeg op de pagina: blok uurrooster (publiceren, verlof/recup via Clock Point).
Copy: Clock Point, GPS-werkbezoek, taken/unit checks en inspectierondes. CIAO in gewone Belgische
pakketten via Instellingen (RSZ-koppeling bevestigen vóór doorgifte); bouw-CIAO voorbereid achter
RSZ-scope, geen 100 %-compliance-claim. Checkmate is de beperkte formule (niet deze landing).
Dit blijft **geen** tenant-productsector.
Campagnes hebben een **verplichte landing**; `{{promo_url}}` bouwt die URL met `?ref=`. Dit is
**geen** V1-sectorhub en **geen** productvariant.

---

## QR-portaal (publiek, ná scan) — uitgebreid, overnemen uit `winprox_old`

> Dit is het scherm dat een bezoeker/worker ziet **na het scannen van een QR-code**. In de oude
> app is dit zeer uitgebreid en werkt het goed → **gedrag overnemen**, maar **schoon herschreven**
> (Property→Location, één sector, geen contractors/owners, geen debug-logging, geen dode variabelen).
> Onze huidige nieuwe bouw heeft slechts een **minimale** meld-/portaalversie; dit hoofdstuk
> beschrijft de **doel**-functionaliteit.

### QR-types / persona's
- **Unit-QR** (`/melden/{unit_token}`, oud: `facility.report.show`): **burger** én **on-site worker**
  zien dezelfde URL; de worker-acties verschijnen alleen als het toestel als veldtoestel herkend
  wordt (device-cookie/verified sessie).
- **Clock Point-QR** (`/time/{token}`): **worker**-aanmelding (naam + icoon), in-/uitklokken en
  overzicht van open teamtaken. Zonder GPS-werkbezoeken zijn taakacties **alleen-lezen**
  (afhandelen via **unit-QR**). Met Time + GPS-werkbezoeken: teamtaken starten/afronden
  op Clock Point (notitie + foto’s) zolang een open `WorkVisit` de klantlocatie van de
  taak dekt; inspectierondes van vandaag staan na inklokken onder **Vandaag**
  (alleen locaties) en onder **Open taken** (omschrijving, prio/status, volgende
  stop; knop Unit check alleen na Start werk op die locatie). Ter plaatse opent
  die knop de unit check zonder unit-QR. Zonder GPS-bezoek blijven unit-checks
  via de unit-QR. Na aanmelden geen kop **Aanmelden** en geen wisselknop; de gsm blijft
  van die uitvoerder tot beheer of teamleader vrijgeeft. Op elk Clock Point-portaal
  staat het startscherm-icoon (Android: één tik; iPhone: Deel). Dat opent de aanmeldlink,
  niet de sticker. (Vervangt de oude team-QR `/team/{token}`.)
  Met Time: tegel **Mijn overzicht** (kaders + eigen diensten; zonder uurrooster **Mijn uren**) en optioneel tegel
  **Evacuatielijst** (brandicoon) na aanmelden — alleen als Instellingen → Prikklok-beveiliging
  dat aanzet (**standaard aan**); checkbox dat de raadpleging
  uitzonderlijk is en wordt gelogd; daarna de lijst van ingeklokten (per locatie,
  nieuwste inklokking bovenaan). Geen extra QR.

### Unit-portaal — secties (burger)
`home · new · issues · issue_detail · documents · announcements`
- **home**: tenant-logo, locatie/unit-regel, tegels: **Nieuwe melding** (altijd), en — alleen indien
  niet leeg — **Open meldingen**, **Mededelingen**, **Documenten**. **Open meldingen** verdwijnt als
  de categorie **Vroegere meldingen tonen** uit heeft. Voor veldworkers extra: blok met
  open taken + sign-in. Als uitvoerder werken (melden, checks, metingen, taken) kan alleen op
  units van locaties waar de uitvoerder mag inklokken (`WorkerDeviceSession::workerCanActOnUnit`
  → `Worker::canClockAt`); elders bezoekersweergave en melding `not_your_location`.
- **new** (melden): veld **omschrijving** (verplicht, min 3) + **tot 4 foto's** (`image`, max 10 MB).
  Optioneel voornaam/achternaam/e-mail; verplicht wanneer categorie **én** unit
  `require_reporter_contact` aan staan (alleen anonieme QR-melders — niet voor ingelogde
  veldwerkers). Optionele **e-mailbevestiging** (`require_reporter_email_verification` op
  categorie **én** unit): de melding wordt vastgehouden tot de melder de link in de mail
  klikt (geen Issue, taak of `IssueCreated` tot dan). Zelfde publieke QR-rate-limits als
  bij direct indienen. Preflight: geldige syntax; geen verzending naar eerder gebouncete
  adressen. Uitschrijven van marketingmails blokkeert deze bevestigingsmail niet.
  Submit zonder die poort → maakt:
  - `Issue` (`source=qr`, ongekeurd tot moderatie), gescoped op tenant/location/unit.
  - Foto's via `IssuePhotoStorage` (client comprimeert ≤1600px/JPEG ~72%, queue; server geen resize).
  - **Automatisch een taak** voor het **standaardteam van de unit** (oud: `FacilityQrIntake`),
    starttaakstatus = onze `Nieuw`/`assigned`-equivalent; geen team → enkel melding.
  - Daarna flash "melding verzonden" → sectie `issues`. Met e-mailbevestiging: flash "check inbox".
- **issues**: lijst open meldingen van deze unit (omschrijving), → **detail**. Verborgen wanneer de categorie **Vroegere meldingen tonen** uitstaat.
- **issue_detail**: omschrijving + datum; burger ziet evt. statusregel ("gepland"/"in uitvoering");
  worker ziet sign-in + taakacties.
- **documents**: titel + omschrijving; downloadlink alleen als `is_public && !requires_verification`,
  anders "verificatie vereist". Bron: documenten gekoppeld aan **locatie** (en optioneel unit),
  `is_active`, gepubliceerd (`published_at ≤ now`). (Oud: `PropertyDocument`.)
- **announcements** (mededelingen): bericht-tekst; `is_active`, gepubliceerd en niet verlopen
  (`expires_at`). Use-case: "volgende week groot onderhoud". (Oud: `PropertyAnnouncement`.)

### Worker-identificatie & verificatie (anti-misbruik) — **BESLIST: volledig overnemen**
Bedoeld voor gedeelde telefoons op de werkvloer:
1. **Naam** (voor- + achternaam) → opzoeken in het team. Statussen: `found` (→ icoonstap),
   `claimable` (match zonder icoon), `ambiguous` (meerdere matches), `not_found`.
2. **Persoonlijk icoon** bevestigen (uit een vaste set iconen) → bewijst identiteit.
   **BESLIST: 12 iconen** (oud waren er 8). Porten: `heart, plane, car, star, zap, gem, crown, moon`
   (+ PNG-assets uit `public/icons/login`); **4 nieuwe** toevoegen (voorstel: `bell, leaf, key,
   anchor`) met bijbehorende PNG's + vertaalde labels (`worker_icon.*` in nl/en/fr/de).
3. **Device-cookie** (1 jaar) onthoudt de worker per toestel; **unit-field-trust** ~12u na
   geslaagde on-site icoonbevestiging.
4. **Lockout**: na **2** foute icoonpogingen geblokkeerd (sessie + worker-rij
   `field_icon_locked_at`); beheerder kan ontgrendelen/icoon resetten.
5. **"Aanmelden als andere medewerker"** alleen op **unit-QR** (wist device/sessie/trust).
   Clock Point heeft die knop niet: één gsm per uitvoerder. Na aanmelden wel **Afmelden**
   (sessie uit, toestelkoppeling blijft tot beheer of teamleader vrijgeeft).
6. **Clock Point** herstelt verificatie via de device-cookie (geen wipe bij elke scan).
   **BESLIST: open registratie** via Clock Point als er precies **één** actief team zonder
   workers is (onboarding: worker + icoon aanmaken). Daarna identificeren bestaande workers
   zich met naam + icoon.

### Worker-taakafhandeling
- **Start**: taak → `In uitvoering` (`started_at`).
- **Afhandelen**: optionele notitie (max 2000) + tot 4 foto's → vastgelegd als `IssueUpdate`
  (notitie/foto's); taak → `Afgehandeld` (`completed_at`).
- **Rollup**: zijn er geen open taken meer op de melding → melding → `Gesloten`.
- Worker ziet de **melder-foto's** bij de taak (op de publieke worker-weergave).
- **Offline veld (fase 1):** wie de unit-QR online heeft geladen, kan zonder bereik taken
  starten/afronden, een melding maken (met foto's) en een unit check doen. Acties gaan in een
  IndexedDB-outbox en POST `/portal/field-sync` (toestelcookie + CSRF, bestaande Actions,
  idempotent via `field_sync_receipts`). In-/uitklokken op Clock Point blijft **online** en
  vraagt een verse QR-scan. Geen Livewire-offline, geen worker-tokens. Elk Clock Point-portaal
  biedt het startscherm-icoon (Android installeert, iPhone via Deel, geen App Store).

### Toegang/gating (oud: `ResidentPortalAccess`)
Portaal **inactief** (alle acties no-op, toon reden) bij o.a.: tenant zonder geldig abonnement,
tenant inactief, locatie inactief, unit inactief, team inactief. Onbekende, beschadigde,
inactieve of vervallen QR-tokens tonen één publieke foutkaart met knop naar de startpagina
(niet de generieke 404). Niet-toegewezen stickers blijven het koppelportaal.

### Locale
`?lang=nl|fr|en|de|es|it` → sessie + cookie (1 jaar); taal-pillen op het portaal; standaard nl.
(Marketingpagina’s: zie §11 — locale in het pad, niet via `?lang=`.)

### Layout/UX (alleen structuur, geen kleuren)
Mobile-first kaart, grote tapbare tegels op home, full-width primaire knoppen, sticky acties,
foto-picker 96×96 met previews, worker-iconenraster, status-chips. Minimale `standard`-stijl.

### NIEUW t.o.v. oude app: moderatie/blur (alleen publiek)
De oude app heeft **geen** blur/goedkeuring (geen `approved_at`). Dit is **onze nieuwe eis**:
- Een via QR aangemaakte melding is **niet goedgekeurd** (`approved_at` null).
- Op de **publieke** portaalpagina's worden **omschrijving én foto's geblurd** met overlay
  "Wacht op controle" tot een beheerder/medewerker goedkeurt (`ApproveIssueAction`).
- **Beheerschermen blurren nooit** (zie de hardregel bovenaan).

### NIET overnemen (cruft / vereenvoudiging)
- `debug-d00184.log`-logging in `render()`; dode render-variabelen (`showFieldWorkerTaskEntry`,
  `issueUpdatePhotoPaths`).
- `property_*`-redirect, generieke `ReportIssue`/`TeamFieldPortal`, JSON
  `report.documents`/`report.announcements` (wij doen Livewire), sector/hospitality/contractor/owner-
  takken. Property→Location overal.
- Unit-portaal `claimable` doodlopend → **BESLIST**: registratie/onboarding loopt via **Clock Point**
  (open registratie bij precies één leeg team); de unit-QR doet enkel identificatie van bestaande workers.

### Bron-bestanden (oud, ter referentie bij herbouw)
`app/Livewire/FacilityUnitPortal.php`, `app/Livewire/FacilityTeamFieldPortal.php`,
`app/Support/FacilityUnitPortal.php`, `app/Support/FacilityTeamFieldPortal.php`,
`app/Support/FacilityQrIntake.php`, worker-stack (`FacilityWorkerSession`,
`FacilityWorkerPortalVerification`, `FacilityWorkerIcon`, `FacilityWorkerIconSignInGuard`,
`FacilityUnitWorkerSignIn`), `FacilityWorkerIssueEvidence`, `ResidentPortalAccess`,
`resources/views/livewire/facility-unit-portal.blade.php` (+ team-variant),
`resources/js/image-upload-compress.js`.
