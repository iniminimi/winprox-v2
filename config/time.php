<?php

return [
    /**
     * Open shifts ouder dan dit aantal uren worden automatisch gesloten.
     * Facility Time: default per team (`internal_teams.stale_shift_hours`, max. 24).
     * Checkmate: altijd deze globale waarde.
     */
    'stale_shift_hours' => (int) env('TIME_STALE_SHIFT_HOURS', 16),

    /**
     * Open shift langer dan dit aantal uren → aandacht op aanwezigheid.
     * Facility Time: default per team (`internal_teams.long_shift_hours`, max. 24).
     * Checkmate: altijd deze globale waarde.
     */
    'long_shift_hours' => (int) env('TIME_LONG_SHIFT_HOURS', 10),

    /** Shift zonder geregistreerde pauze na dit aantal uren → aandacht. */
    'break_reminder_hours' => (int) env('TIME_BREAK_REMINDER_HOURS', 6),

    /** Max. rijen per team-sectie vóór "toon meer". */
    'presence_team_page_size' => (int) env('TIME_PRESENCE_TEAM_PAGE_SIZE', 50),

    /** Standaard QR-rotatie-interval (maanden) wanneer tenant geen eigen waarde heeft. 0 = uit. */
    'qr_rotation_months_default' => (int) env('TIME_QR_ROTATION_MONTHS_DEFAULT', 6),

    /** Hop naar een ander Clock Point binnen dit aantal minuten → aandacht. */
    'rapid_hop_minutes' => (int) env('TIME_RAPID_HOP_MINUTES', 5),

    /**
     * Na een verse Clock Point-QR-scan (volle page-load): zolang mag je één prik
     * (in, uit of verplaatsen) doen. Een open tab of poll verlengt dit niet.
     */
    'punch_scan_seconds' => (int) env('TIME_PUNCH_SCAN_SECONDS', 120),

    /** Straal (meter) waarbinnen GPS-werkbezoeken een unit-pin mogen starten. Default 50; min 10. */
    'gps_visit_radius_meters' => (int) env('TIME_GPS_VISIT_RADIUS_METERS', 50),

    /**
     * Uurrooster (gepland vs geklokt): in- en uitklok binnen dit aantal minuten
     * te vroeg telt als ok. Exact dit aantal minuten te laat is een afwijking.
     * De prik zelf blijft altijd geregistreerd.
     */
    'roster_attendance_tolerance_minutes' => max(0, (int) env('TIME_ROSTER_ATTENDANCE_TOLERANCE_MINUTES', 15)),

    // Klokschermen (ESP32-TFT met roterende QR).

    /**
     * Lengte van één QR-venster in seconden. Het klokscherm krijgt dit bij elke
     * ping (rotation_seconds) en wisselt dan mee: geen firmware-update nodig.
     * Een foto van de QR werkt hoogstens dit venster plus de speling lang.
     */
    'display_window_seconds' => (int) env('TIME_DISPLAY_WINDOW_SECONDS', 600),

    /** Speling in seconden rond een venster (klokdrift, scan net na een wissel). */
    'display_window_grace_seconds' => (int) env('TIME_DISPLAY_WINDOW_GRACE_SECONDS', 60),

    /** Geldigheid van een pairing-code (XXXX-XXXX) in minuten. */
    'display_pairing_ttl_minutes' => (int) env('TIME_DISPLAY_PAIRING_TTL_MINUTES', 10),

    /** Max. nieuwe pending claims per Clock Point per uur (defence-in-depth). */
    'display_claims_per_hour' => (int) env('TIME_DISPLAY_CLAIMS_PER_HOUR', 5),

    /** Beheer toont een gekoppeld scherm als online zolang de laatste ping jonger is dan dit (minuten). */
    'display_online_minutes' => max(1, (int) env('TIME_DISPLAY_ONLINE_MINUTES', 3)),

    /** Scherm toont "synchronisatie nodig"-waarschuwing na zoveel uur offline. */
    'display_offline_warn_hours' => (int) env('TIME_DISPLAY_OFFLINE_WARN_HOURS', 24),

    /** Scherm stopt QR's na zoveel uur zonder succesvolle ping (default 7d). */
    'display_offline_block_hours' => (int) env('TIME_DISPLAY_OFFLINE_BLOCK_HOURS', 168),

    /** Foute PIN-pogingen op het scherm vóór de worker kort geblokkeerd is. */
    'display_pin_max_attempts' => max(1, (int) env('TIME_DISPLAY_PIN_MAX_ATTEMPTS', 2)),

    /** Zolang (seconden) blijft die worker geblokkeerd na te veel foute PIN's. */
    'display_pin_lockout_seconds' => max(10, (int) env('TIME_DISPLAY_PIN_LOCKOUT_SECONDS', 60)),
];
