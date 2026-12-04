<?php

return [
    /*
     * Diavoorstelling (rust-scherm 'photos') in de beheer-UI. Uit: de optie
     * staat uitgeschakeld in de keuzelijst en het beheer van schermfoto's is
     * verborgen. Code, data, API en firmware blijven werken.
     */
    'slideshow_ui' => (bool) env('SCREENS_SLIDESHOW_UI', false),
];
