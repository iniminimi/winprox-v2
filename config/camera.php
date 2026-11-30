<?php

return [

    /*
    | Foto's die de camera via wifi doorstuurt. De micro-SD op het toestel
    | blijft buiten WinProx. Na deze termijn wist de server de kopie.
    */
    'retention_days' => 30,

    'max_upload_kb' => 8192,

    /*
    | Camera in de doos van een klokscherm: ze stuurt elke foto meteen versleuteld
    | (alleen deze server kan ze openen). Na deze termijn gaan ze weg, en per
    | camera blijven er hooguit zoveel; daarboven gaan de oudste eerst weg
    | (de server heeft beperkte schijfruimte, ~40 KB per foto).
    */
    'box_retention_days' => 30,

    'box_max_photos' => 4000,

    // Privésleutel voor de foto's (P-256, PEM). Buiten git en buiten de webroot.
    'photo_key_path' => env('CAMERA_PHOTO_KEY_PATH', storage_path('app/private/camera-photo-key.pem')),

];
