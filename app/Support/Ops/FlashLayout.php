<?php

declare(strict_types=1);

namespace App\Support\Ops;

/**
 * Welke bestanden op welk adres: elke flash-map beschrijft zichzelf.
 *
 * Staat er een flash.json naast firmware.bin, dan gelden die adressen, bv.
 * {"bootloader": "0x0", "partitions": "0x8000", "boot_app0": "0x10000", "firmware": "0x20000"}
 * (OTA-tabel). De camera met OTA zet er ook haar modellen in (human_face_feat, pedestrian_det,
 * human_face_det): die staan in eigen partities en gaan alleen bij de USB-flash mee. Zonder flash.json: de oude indeling (bootloader 0x0, partities
 * 0x8000, firmware 0x10000). Staan bootloader.bin en partitions.bin naast
 * firmware.bin, dan gaan die mee, niet de algemene paden uit config: de D1
 * kreeg zo de OTA-tabel van de D1S met zijn programma op 0x10000 en bleef in
 * de bootloader herstarten (7 december 2026). Nooit iets op 0xE000: daar staat de laatste
 * NVS-pagina met de wifi. Zelfde regels als scripts/toesteltest.py in winprox-clock.
 */
final class FlashLayout
{
    public const FILE = 'flash.json';

    /** @var list<string> */
    private const NAMES = ['bootloader', 'partitions', 'boot_app0', 'firmware', 'human_face_feat', 'pedestrian_det', 'human_face_det'];

    /** @var list<string> */
    private const REQUIRED = ['bootloader', 'partitions', 'firmware'];

    private const NVS_PAGE = 0xE000;

    private const FLASH_SIZE = 0x800000;

    /**
     * @return list<array{offset: string, path: string}>|null null = ongeldige flash.json of bestand ontbreekt
     */
    public static function images(string $bootloader, string $partitions, string $firmware): ?array
    {
        $manifest = dirname($firmware).DIRECTORY_SEPARATOR.self::FILE;
        if ($firmware !== '' && is_file($manifest)) {
            return self::fromManifest($manifest);
        }

        $dir = $firmware !== '' ? dirname($firmware) : '';
        foreach (['bootloader' => &$bootloader, 'partitions' => &$partitions] as $name => &$path) {
            $own = $dir.DIRECTORY_SEPARATOR.$name.'.bin';
            if ($dir !== '' && is_file($own)) {
                $path = $own;
            }
        }
        unset($path);

        $images = [
            ['offset' => '0x0000', 'path' => $bootloader],
            ['offset' => '0x8000', 'path' => $partitions],
            ['offset' => '0x10000', 'path' => $firmware],
        ];
        foreach ($images as $image) {
            if ($image['path'] === '' || ! is_file($image['path'])) {
                return null;
            }
        }

        return $images;
    }

    /**
     * @return list<array{offset: string, path: string}>|null
     */
    private static function fromManifest(string $manifest): ?array
    {
        $data = json_decode((string) file_get_contents($manifest), true);
        if (! is_array($data)) {
            return null;
        }

        $images = [];
        $seen = [];
        foreach ($data as $name => $offset) {
            if (! is_string($name) || ! in_array($name, self::NAMES, true) || ! is_string($offset)) {
                return null;
            }
            if (preg_match('/^0x[0-9a-fA-F]{1,6}$/', $offset) !== 1) {
                return null;
            }
            $address = (int) hexdec(substr($offset, 2));
            if ($address === self::NVS_PAGE || $address >= self::FLASH_SIZE || $address % 0x1000 !== 0) {
                return null;
            }
            if (isset($seen[$address])) {
                return null;
            }
            $path = dirname($manifest).DIRECTORY_SEPARATOR.$name.'.bin';
            if (! is_file($path)) {
                return null;
            }
            $seen[$address] = true;
            $images[] = ['offset' => '0x'.strtoupper(dechex($address)), 'path' => $path, 'address' => $address];
        }

        foreach (self::REQUIRED as $name) {
            if (! array_key_exists($name, $data)) {
                return null;
            }
        }
        if ((int) hexdec(substr((string) $data['bootloader'], 2)) !== 0
            || (int) hexdec(substr((string) $data['partitions'], 2)) !== 0x8000) {
            return null;
        }

        usort($images, fn (array $a, array $b): int => $a['address'] <=> $b['address']);

        return array_map(fn (array $image): array => ['offset' => $image['offset'], 'path' => $image['path']], $images);
    }
}
