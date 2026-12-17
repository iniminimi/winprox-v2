<?php

/**
 * WinProx Sense — klimaat per lokaal (D1S).
 * Hexwaarden zijn de lcd-kleuren; dezelfde constanten staan in App\Support\Sense\SensePalette.
 */
return [

    'stale_after_minutes' => 15,

    // Waarden buiten de band blijven zo lang op het beginscherm. Daarna
    // geldt dezelfde stilte als een scherm dat niets meer stuurt.
    'attention_max_hours' => 12,

    'defaults' => [
        'temperature' => ['low' => 20, 'target' => 21, 'high' => 24],
        'humidity' => ['low' => 40, 'target' => 50, 'high' => 60],
        'co2_high' => 900,
        'voc_high' => 150,
    ],

    // Leefruimte. Warme jaarhelft 1 mei–30 september, koude jaarhelft 1 oktober–30 april.
    // SyncSenseSeasonAction zet temperatuur en vocht om op die grens. CO₂ en VOC blijven staan.
    'presets' => [
        'winter' => [
            'temperature' => ['low' => 20, 'target' => 21, 'high' => 24],
            'humidity' => ['low' => 40, 'target' => 50, 'high' => 60],
        ],
        'summer' => [
            'temperature' => ['low' => 22, 'target' => 24, 'high' => 26],
            'humidity' => ['low' => 30, 'target' => 50, 'high' => 70],
        ],
    ],

    // SGP40-index, geen µg/m³. 100 is het gemiddelde van de sensor over 24 uur, geen gezondheidsgrens.
    // Groen tot 100, geel tot 150, oranje tot 250, daarna rood. Aandacht pas boven 150 én een half uur volgehouden.
    'voc' => [
        'attention_minutes' => 30,
        'zones' => [100, 150, 250],
    ],

    // Overzicht op de pagina Metingen. Let op = binnen de grens, maar dichtbij:
    // CO₂ en VOC vanaf 90 % van de bovengrens, temperatuur en vocht binnen
    // 10 % van de bandbreedte bij de onder- of bovengrens.
    'overview' => [
        'warning_ratio' => 0.9,
        'band_margin' => 0.1,
        'heatmap_hours' => [6, 20],
        'deviations' => 5,
    ],

    'ranges' => [
        'temperature' => ['min' => 12, 'max' => 34, 'step' => 0.5],
        'humidity' => ['min' => 30, 'max' => 80, 'step' => 1],
        'co2' => ['min' => 400, 'max' => 1600, 'step' => 50, 'center' => 900],
        'voc' => ['min' => 1, 'max' => 500, 'step' => 1],
    ],

    'reading' => [
        'temperature' => ['min' => -10, 'max' => 60],
        'humidity' => ['min' => 0, 'max' => 100],
        'co2' => ['min' => 0, 'max' => 40000],
        'voc' => ['min' => 1, 'max' => 500],
    ],

];
