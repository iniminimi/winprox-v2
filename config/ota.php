<?php

/**
 * Firmware-updates op afstand (OTA) voor prikklokken en de camera in de doos. Zie docs/ota.md
 * in winprox-clock en AGENTS.md in winprox-camera.
 * De noodrem "Alle updates stoppen" staat in de database (platform_ota_settings), niet hier.
 */
return [
    // Publieke sleutel (ECDSA P-256) van scripts/sign_release.py. Dezelfde als src/ota_pubkey.h.
    // De privésleutel staat nooit op de server. Alleen de lokale testbank zet
    // OTA_PUBLIC_KEY_FILE op de test-sleutel (test-builds kennen alleen die).
    'public_key' => is_file((string) env('OTA_PUBLIC_KEY_FILE', '')) ? (string) file_get_contents((string) env('OTA_PUBLIC_KEY_FILE')) : (string) env('OTA_PUBLIC_KEY', "-----BEGIN PUBLIC KEY-----\n"
        ."MFkwEwYHKoZIzj0CAQYIKoZIzj0DAQcDQgAE8ZcJiXBfvmh5NjyRuEtpq3F3gAhY\n"
        ."ZV7Cn892KPuQzE+tcPVbrpFaBod8yvI7fN1iBvMNiwUsIRYojB2s8FuFrQ==\n"
        ."-----END PUBLIC KEY-----\n"),

    // Nachtvenster (lokale tijd van de prikklok) waarin ze mag downloaden.
    'window' => [
        'from' => env('OTA_WINDOW_FROM', '02:00'),
        'until' => env('OTA_WINDOW_UNTIL', '05:00'),
    ],

    // Geldigheid van de ondertekende download-url (elke ping geeft een nieuwe).
    'url_ttl_minutes' => 30,

    // Private disk voor de firmwarebestanden.
    'disk' => 'local',

    // Grootste beeld: één app-plaats van partitions_ota.csv (0x3F0000).
    'max_size' => 0x3F0000,

    // Camera (XIAO): één app-plaats van partitions.csv in winprox-camera (0x300000).
    'max_size_camera' => 0x300000,
];
