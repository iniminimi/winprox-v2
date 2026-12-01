<?php

/**
 * Lokaal flashen van een klokscherm aan USB. De productieserver heeft die poort niet.
 * Paden volgen .cursor/rules/clock-flash.mdc. Overschrijf ze via .env als de schijf anders ligt.
 */
return [
    'usb_flash' => [
        'python' => env('OPS_USB_FLASH_PYTHON', 'C:\\Users\\domin\\AppData\\Local\\Programs\\Python\\Python313\\python.exe'),
        'esptool' => env('OPS_USB_FLASH_ESPTOOL', 'C:\\Users\\domin\\.platformio\\packages\\tool-esptoolpy\\esptool.py'),
        'bootloader' => env('OPS_USB_FLASH_BOOTLOADER', 'C:\\werkmap\\winprox-clock\\.pio\\build\\indicator\\bootloader.bin'),
        'partitions' => env('OPS_USB_FLASH_PARTITIONS', 'C:\\werkmap\\winprox-clock\\.pio\\build\\indicator\\partitions.bin'),
        'firmware' => [
            'd1' => env('OPS_USB_FLASH_FIRMWARE_D1', 'C:\\werkmap\\winprox-clock\\flash\\d1\\firmware.bin'),
            'd1s' => env('OPS_USB_FLASH_FIRMWARE_D1S', 'C:\\werkmap\\winprox-clock\\.pio\\build\\indicator\\firmware.bin'),
        ],
        'vid' => 0x1A86,
        'pid' => 0x7523,
        // Camera in de doos (XIAO ESP32-S3 Sense, OV3660): eigen USB-poort van de chip,
        // eigen build. Alleen bootloader, partitietabel en app: de koppeling (NVS) blijft.
        'cam' => [
            'vid' => 0x303A,
            'pid' => 0x1001,
            'bootloader' => env('OPS_USB_FLASH_CAM_BOOTLOADER', 'C:\\werkmap\\winprox-camera\\.pio\\build\\xiao\\bootloader.bin'),
            'partitions' => env('OPS_USB_FLASH_CAM_PARTITIONS', 'C:\\werkmap\\winprox-camera\\.pio\\build\\xiao\\partitions.bin'),
            'firmware' => env('OPS_USB_FLASH_CAM_FIRMWARE', 'C:\\werkmap\\winprox-camera\\.pio\\build\\xiao\\firmware.bin'),
        ],
    ],
];
