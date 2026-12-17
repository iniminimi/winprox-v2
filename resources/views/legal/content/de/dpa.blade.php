<h2>1. Parteien</h2>

<p>Diese Auftragsverarbeitungsvereinbarung wird geschlossen zwischen:</p>

<p><strong>Kunde / Administrator (Tenant)</strong><br>
(Verantwortlicher für die Verarbeitung)</p>

<p>und</p>

@include('partials.wp-legal-operator')

<p>(nachstehend „WinProx“, der Auftragsverarbeiter)</p>

<p>
    Diese Vereinbarung richtet sich nach der Verordnung (EU) 2016/679 (DSGVO) und dem belgischen Bundesgesetz zum Datenschutz (Gesetz vom 30. Juli 2018); sie setzt Artikel 28 DSGVO für die Verarbeitung im Auftrag um.
</p>

<h2>2. Gegenstand</h2>

<p>
    WinProx verarbeitet personenbezogene Daten im Auftrag des Kunden im Zusammenhang mit der Nutzung der Plattform für
    Standortmanagement, QR-Meldungen und Nachverfolgung von Issues und Aufgaben sowie — falls aktiviert — optionale
    Zeiterfassung (Time), Unit-Messungen, ESG-/Compliance-Messungen und IoT Connect (Sensor-Events in den Workflow).
</p>

<h2>3. Zweck der Verarbeitung</h2>

<p>Die Verarbeitung umfasst:</p>

<ul>
    <li>Verwaltung von Issues und Aufgaben.</li>
    <li>Erfassung von Unit-Checks (OK/Nicht OK über Unit-QR), sofern für Kategorie und Unit aktiviert.</li>
    <li>Unit-Messdaten (Messfeld, Wert, Zeitpunkt, Unit, Quelle, optional Ausführender oder Benutzer).</li>
    <li>Erfassung von Unit-Messungen (Messwerte per Unit-QR), sofern an Kategorie und Unit aktiviert.</li>
    <li>Verwaltung von Benutzern und internen Teams.</li>
    <li>Verwaltung von Ausführenden (ohne Login) und Zuweisung zu Aufgaben.</li>
    <li>vorübergehende lokale Warteschlange auf dem Gerät des Ausführenden bis zur Synchronisation von Feldaktionen (Aufgaben, Meldungen, Fotos, Unit-Checks).</li>
    <li>optionale Zeiterfassung (Time): Ein-/Ausstempeln, Anwesenheit, Stundenliste (einschließlich etwaiger Team-Pauseminuten), Gerätebindung, optionales GPS beim Stempeln, Einsicht der eigenen Stunden am Clock Point, geplanter Dienstplan und Abwesenheiten (Urlaub, Ausgleich, Krank) die der Kunde erfasst, Mein Dienstplan am Clock Point und protokollierte Einsicht in die Evakuierungsliste (falls eingeschaltet).</li>
    <li>Verwaltung von Standorten und Units.</li>
    <li>Verwaltung von Kunden und deren Arbeitsadressen (Checkmate).</li>
    <li>Versand von E-Mail-Benachrichtigungen im Auftrag des Kunden.</li>
    <li>Protokollierung und Sicherheit.</li>
    <li>Erfassung und Nachverfolgung von ESG-/Compliance-Messungen (falls das Modul aktiviert ist).</li>
    <li>Verarbeitung von IoT-Events (Alarme zu Meldungen/Aufgaben; Messungen zu ESG, sofern konfiguriert).</li>
</ul>

<h2>4. Art der Daten</h2>

<ul>
    <li>Identifikationsdaten (Name, E-Mail-Adresse, Telefonnummer, soweit eingegeben).</li>
    <li>Standort- und Unit-Daten (Adressen, Standortdetails).</li>
    <li>Kunden- und Arbeitsadressdaten (Kundenname, Ansprechpartner, Adresse, GPS-Pin) — Checkmate.</li>
    <li>Issue- und Aufgabendaten (einschließlich Fotos und Beschreibungen).</li>
    <li>Unit-Check-Daten (Ergebnis, Zeitpunkt, Unit, optional GPS, Ausführender).</li>
    <li>Daten von Ausführenden und QR-Meldern, soweit vom Kunden erhoben (einschließlich vorübergehender Entwurfsmeldungen bis zur E-Mail-Bestätigung).</li>
    <li>Time-/Clock-Point-Daten (Anwesenheit, gekoppeltes Gerät, gehashte PIN falls gesetzt, Passkey falls aktiviert (öffentlicher Schlüssel, keine biometrischen Daten), optionales GPS beim Stempeln, Pauseminuten auf der Stundenliste inklusive angewendeter Team-Mindestpause — kein extra CIAO-Ereignis, geplanter Dienstplan und Abwesenheiten die der Kunde erfasst, Protokoll der Evakuierungslisten-Einsicht).</li>
    <li>Zugangs- und Sitzungsdaten.</li>
    <li>Abonnement- und Zugriffsmetadaten.</li>
    <li>ESG-/Compliance-Daten (Indikatordefinitionen, Messwerte, Verknüpfungen, Schwellennachverfolgung und optionale Zuordnung zu Ausführenden).</li>
    <li>IoT-Daten (Gateways, Sensormappings, Alarmregeln, Event-Status; kein Zeitreihen-Dump).</li>
    <li>optionale Funktionen, die der Kunde einschaltet: Nachrichten zwischen Ausführenden und Backoffice (Text, Absender, Empfänger, Zeitpunkt), Fotoalbum-Fotos pro Einheit mit den empfangenden E-Mail-Adressen und verschlüsselte Kamerafotos (Trace).</li>
</ul>

<h2>5. Pflichten von WinProx</h2>

<p>WinProx wird:</p>

<ul>
    <li>Daten nur auf Anweisung des Kunden verarbeiten.</li>
    <li>angemessene Sicherheitsmaßnahmen treffen.</li>
    <li>den Zugang auf befugte Personen beschränken.</li>
    <li>Vertraulichkeit gewährleisten.</li>
</ul>

<h2>6. Sicherheit</h2>

<p>WinProx stellt unter anderem bereit:</p>

<ul>
    <li>Mandantenisolierung.</li>
    <li>Zugangskontrolle.</li>
    <li>Protokollierung.</li>
    <li>automatische tägliche Backups über den Hosting-Anbieter (Cloud86), 7 Tage Aufbewahrung.</li>
    <li>Wiederherstellungsziele: RPO ≈ 24 Stunden (max. Datenverlust seit dem letzten nächtlichen Backup); RTO best effort, in der Regel innerhalb eines Werktags.</li>
</ul>

<h2>7. {{ __('legal.documents.subprocessors') }}</h2>

<p>
    WinProx kann Dritte für Hosting, Infrastruktur, E-Mail, (sofern genutzt) Zahlungen und (sofern genutzt) Microsoft-Anmeldung einsetzen.
</p>

<p>
    Diese Parteien werden sorgfältig ausgewählt und unterliegen angemessenen vertraglichen Garantien. Eine aktuelle Übersicht finden Sie unter
    <a href="{{ route('legal.subprocessors') }}">{{ __('legal.documents.subprocessors') }}</a>.
</p>

<h2>8. Datenschutzverletzungen</h2>

<p>
    WinProx informiert den Kunden unverzüglich bei einer Verletzung des Schutzes personenbezogener Daten.
</p>

<h2>9. Rechte betroffener Personen</h2>

<p>
    WinProx unterstützt den Kunden bei der Bearbeitung von Anfragen betroffener Personen, unter anderem über
    Plattformfunktionen für Export (Einstellungen → Datenschutz &amp; Datenexport), Benutzerdeaktivierung
    und Self-Service-Organisationslöschung (Abonnement), wie in der
    <a href="{{ route('legal.privacy') }}">{{ __('legal.documents.privacy') }}</a> beschrieben.
</p>

<h2>10. Aufbewahrungsfristen</h2>

<p>
    Daten werden gemäß der Aufbewahrungsrichtlinie in der
    <a href="{{ route('legal.privacy') }}">{{ __('legal.documents.privacy') }}</a> aufbewahrt, einschließlich:
</p>
<ul>
    <li>Benutzerkonten: aktiv + 24 Monate.</li>
    <li>Issues und Aufgaben: Vertragslaufzeit + 36 Monate.</li>
    <li>Unit-Checks: gleiche Aufbewahrung wie Issues und Aufgaben.</li>
    <li>unbestätigte QR-Meldungen (E-Mail-Hold): bis zum Ablauf des Bestätigungslinks (in der Regel 60 Minuten), danach Löschung inklusive Fotos; bestätigte Hold-Zeilen bis 7 Tage.</li>
    <li>Protokolle: 6 Monate.</li>
    <li>Fotos: 24 Monate nach Abschluss.</li>
    <li>Messungen (Sense-Raumklima, Unit-Messungen und ESG-Messungen): 12 Monate nach der ältesten Messung werden die ersten 6 Monate einen Monat lang als ZIP-Datei unter Abonnement bereitgestellt; danach werden diese Messungen und die Datei gelöscht. Das wiederholt sich, sodass immer mindestens 6 Monate Messungen verfügbar bleiben. Folgeaufgaben zu einer Messung folgen der Aufbewahrung von Meldungen und Aufgaben.</li>
    <li>IoT-Events und Gateway-/Sensor-Metadaten: Vertragslaufzeit + 36 Monate (sofern nicht früher durch Tenant-Löschung entfernt).</li>
    <li>betriebliche Infrastruktur-Backups (Hosting/Cloud86): 7 Tage.</li>
    <li>technischer SQL-Snapshot nach vollständiger Organisationslöschung (ohne Medien): max. 30 Tage.</li>
    <li>Nachrichten: 90 Tage; Fotoalbum pro Einheit: 7 Tage; Kamerafotos (Trace): 7 Tage.</li>
</ul>

<h2>11. Ende der Vereinbarung</h2>

<p>
    Bei Beendigung der Nutzung der Plattform:
</p>

<ul>
    <li>kann der Kunde Daten über die Plattform (JSON/ZIP) vor der Löschung exportieren.</li>
    <li>kann der Kunde (Administrator) eine vollständige Tenant-Löschung per Self-Service starten (Testphase: Ausführung nach E-Mail-Bestätigung; bezahlt: 7-Tage-Wartezeit und Ausführung durch WinProx-Administration).</li>
    <li>kann WinProx bei abgelaufener Testphase ohne Abonnement nach Warnung die Organisation automatisch löschen.</li>
    <li>werden Live-Daten endgültig gelöscht; ein technischer SQL-Snapshot ohne Mediendateien wird max. 30 Tage aufbewahrt und danach vernichtet.</li>
    <li>werden übrige Daten gemäß Aufbewahrungsrichtlinie gelöscht oder anonymisiert, vorbehaltlich gesetzlicher Aufbewahrungspflichten oder Litigation Holds.</li>
</ul>

<h2>12. Haftung</h2>

<p>
    Die Haftung von WinProx ist begrenzt wie in den
    <a href="{{ route('legal.terms') }}">{{ __('legal.documents.terms') }}</a> festgelegt.
</p>

<h2>13. Anwendbares Recht</h2>

<p>
    Auf diese Vereinbarung findet belgisches Recht Anwendung.
</p>
