<?php

/**
 * Lokaal flashen van een klokscherm aan USB. De productieserver heeft die poort niet.
 * Paden volgen .cursor/rules/clock-flash.mdc. Overschrijf ze via .env als de schijf anders ligt.
 * Standaard de bewaarde, op het toestel bewezen build (flash/<toestel>/laatst-goed in de
 * winprox-clock-repo), niet de bouwmap: die bevat de laatste, nog niet geteste build.
 */
return [
    // Platform > Toestellen: waarschuwing bij weinig geheugen of een uitblijvende ping.
    // Zelfde drempel als scripts/toesteltest.py in de winprox-clock-repo.
    'device_health' => [
        'min_max_alloc' => 25_000,
        'ping_stale_minutes' => 5,
    ],

    'usb_flash' => [
        'python' => env('OPS_USB_FLASH_PYTHON', 'C:\\Users\\domin\\AppData\\Local\\Programs\\Python\\Python313\\python.exe'),
        'esptool' => env('OPS_USB_FLASH_ESPTOOL', 'C:\\Users\\domin\\.platformio\\packages\\tool-esptoolpy\\esptool.py'),
        'bootloader' => env('OPS_USB_FLASH_BOOTLOADER', 'C:\\werkmap\\winprox-clock\\flash\\d1s\\laatst-goed\\bootloader.bin'),
        'partitions' => env('OPS_USB_FLASH_PARTITIONS', 'C:\\werkmap\\winprox-clock\\flash\\d1s\\laatst-goed\\partitions.bin'),
        'firmware' => [
            'd1' => env('OPS_USB_FLASH_FIRMWARE_D1', 'C:\\werkmap\\winprox-clock\\flash\\d1\\laatst-goed\\firmware.bin'),
            'd1s' => env('OPS_USB_FLASH_FIRMWARE_D1S', 'C:\\werkmap\\winprox-clock\\flash\\d1s\\laatst-goed\\firmware.bin'),
        ],
        'vid' => 0x1A86,
        'pid' => 0x7523,
        // Camera in de doos (XIAO ESP32-S3 Sense, OV3660): eigen USB-poort van de chip,
        // eigen build uit flash/camera/laatst-goed (winprox-camera-repo), niet uit de bouwmap.
        // Alleen bootloader, partitietabel en app: de koppeling (NVS) blijft.
        'cam' => [
            'vid' => 0x303A,
            'pid' => 0x1001,
            'bootloader' => env('OPS_USB_FLASH_CAM_BOOTLOADER', 'C:\\werkmap\\winprox-camera\\flash\\camera\\laatst-goed\\bootloader.bin'),
            'partitions' => env('OPS_USB_FLASH_CAM_PARTITIONS', 'C:\\werkmap\\winprox-camera\\flash\\camera\\laatst-goed\\partitions.bin'),
            'firmware' => env('OPS_USB_FLASH_CAM_FIRMWARE', 'C:\\werkmap\\winprox-camera\\flash\\camera\\laatst-goed\\firmware.bin'),
        ],
    ],
];
