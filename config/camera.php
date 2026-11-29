<?php

return [

    /*
    | Foto's die de camera via wifi doorstuurt. De micro-SD op het toestel
    | blijft buiten WinProx. Na deze termijn wist de server de kopie.
    */
    'retention_days' => 30,

    'max_upload_kb' => 8192,

    /*
    | Camera in de doos van een klokscherm: een beheerder vraagt haar foto's op.
    | Ze komen versleuteld binnen (alleen deze server kan ze openen) en worden
    | na deze termijn gewist. Een opvraging blijft zo lang open voor de camera.
    */
    'box_retention_hours' => 24,

    'box_request_minutes' => 15,

    // Privésleutel voor de foto's (P-256, PEM). Buiten git en buiten de webroot.
    'photo_key_path' => env('CAMERA_PHOTO_KEY_PATH', storage_path('app/private/camera-photo-key.pem')),

];
