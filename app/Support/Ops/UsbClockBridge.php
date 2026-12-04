<?php

declare(strict_types=1);

namespace App\Support\Ops;

use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * USB-klokscherm (ESP32-S3 via CH340) of camera in de doos (ESP32-S3, eigen USB).
 * De poort wordt niet met een korte serial-open aangeraakt: alleen list_ports,
 * daarna esptool.
 */
class UsbClockBridge
{
    /** @var list<string> */
    public const BOARDS = ['d1', 'd1s', 'cam'];

    /** Voortgang van het lopende flashen (één USB-toestel tegelijk op deze computer). */
    public const PROGRESS_KEY = 'ops.usb_flash.progress';

    /** esptool schrijft drie delen (bootloader, partitietabel, programma); vier met boot_app0 (OTA-tabel). */
    public const STEPS = 3;

    private int $steps = self::STEPS;

    /**
     * @return array{step: int, steps: int, percent: int}|null
     */
    public static function progress(): ?array
    {
        $value = Cache::get(self::PROGRESS_KEY);

        return is_array($value) ? $value : null;
    }

    public static function label(string $board): string
    {
        return match ($board) {
            'd1s' => 'D1S',
            'cam' => 'CAM OV3660',
            default => 'D1',
        };
    }

    public function available(?string $board = null): bool
    {
        if (! $this->toolsReady()) {
            return false;
        }

        foreach ($board === null ? ['d1', 'd1s'] : [$board] as $name) {
            if ($this->images($name) === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string>
     */
    public function clockPorts(string $board = 'd1s'): array
    {
        if (! $this->toolsReady()) {
            return [];
        }

        $ran = $this->run([
            $this->path('python'),
            '-c',
            "from serial.tools import list_ports\n"
            ."for p in list_ports.comports():\n"
            ."    print(f'{p.device}\\t{p.vid or 0}\\t{p.pid or 0}')\n",
        ], 20);

        if (! $ran['ok']) {
            return [];
        }

        $vid = (int) config($board === 'cam' ? 'ops.usb_flash.cam.vid' : 'ops.usb_flash.vid');
        $pid = (int) config($board === 'cam' ? 'ops.usb_flash.cam.pid' : 'ops.usb_flash.pid');
        $ports = [];
        foreach (preg_split('/\R/', $ran['output']) ?: [] as $line) {
            $parts = explode("\t", trim($line));
            if (count($parts) !== 3) {
                continue;
            }
            if ((int) $parts[1] === $vid && (int) $parts[2] === $pid && $this->isComPort($parts[0])) {
                $ports[] = $parts[0];
            }
        }

        return $ports;
    }

    public function readMac(string $port): ?string
    {
        if (! $this->isComPort($port)) {
            return null;
        }

        $ran = $this->run([
            $this->path('python'),
            $this->path('esptool'),
            '--chip', 'esp32s3',
            '--port', $port,
            '--baud', '115200',
            '--before', 'default_reset',
            '--after', 'hard_reset',
            '--connect-attempts', '5',
            '--no-stub',
            'read_mac',
        ], 45);

        return self::parseMac($ran['output']);
    }

    /**
     * De wifi-MAC uit de uitvoer van esptool read_mac. Chips met een EUI64 melden
     * eerst "MAC:" (8 bytes) en dan "BASE MAC:"; die laatste is de wifi-MAC.
     * Een adres met de multicast-bit is nooit de MAC van een toestel.
     */
    public static function parseMac(string $output): ?string
    {
        if (preg_match('/^\s*BASE MAC:\s*([0-9A-Fa-f]{2}(?::[0-9A-Fa-f]{2}){5})\s*$/m', $output, $match) !== 1
            && preg_match('/^\s*MAC:\s*([0-9A-Fa-f]{2}(?::[0-9A-Fa-f]{2}){5})\s*$/m', $output, $match) !== 1) {
            return null;
        }

        $mac = HardwareMac::normalize($match[1]);
        if (! HardwareMac::isValid($mac) || (hexdec(substr((string) $mac, 0, 2)) & 1) === 1) {
            return null;
        }

        return $mac;
    }

    public function flash(string $port, string $board): bool
    {
        if (! $this->available($board) || ! $this->isComPort($port)) {
            return false;
        }

        // Niet in tests: op Windows telt de limiet de kloktijd van de hele testrun.
        if (! app()->runningUnitTests()) {
            set_time_limit(320);
        }

        $images = $this->images($board);
        if ($images === null) {
            return false;
        }
        $this->steps = count($images);
        $writeArgs = [];
        foreach ($images as $image) {
            $writeArgs[] = $image['offset'];
            $writeArgs[] = $image['path'];
        }

        // esptool meldt "Writing at 0x... (NN %)" per deel en "Wrote N bytes" als een deel klaar is.
        $done = 0;
        $percent = 0;
        $this->putProgress(1, 0);
        $onOutput = function (string $type, string $chunk) use (&$done, &$percent): void {
            $done += preg_match_all('/Wrote \d+ bytes/', $chunk);
            // esptool 4: "Writing at 0x... (12 %)"; esptool 5: "Writing at 0x... [===>  ] 12.3% ...".
            if (preg_match_all('/Writing at 0x[0-9a-fA-F]+[^\r\n%]*?(\d+)(?:\.\d+)?\s*%/', $chunk, $found) > 0) {
                $percent = (int) end($found[1]);
            }
            $this->putProgress(min($done + 1, $this->steps), $done >= $this->steps ? 100 : $percent);
        };

        $ran = $this->run([
            $this->path('python'),
            $this->path('esptool'),
            '--chip', 'esp32s3',
            '--port', $port,
            '--baud', '115200',
            '--before', 'default_reset',
            '--after', 'hard_reset',
            '--connect-attempts', '5',
            '--no-stub',
            'write_flash', '-z',
            ...$writeArgs,
        ], 300, $onOutput);
        Cache::forget(self::PROGRESS_KEY);

        return $ran['ok'] && str_contains($ran['output'], 'Hash of data verified');
    }

    private function putProgress(int $step, int $percent): void
    {
        Cache::put(self::PROGRESS_KEY, ['step' => $step, 'steps' => $this->steps, 'percent' => $percent], 600);
    }

    /**
     * @param  list<string>  $command
     * @return array{ok: bool, output: string}
     */
    private function run(array $command, int $timeout, ?callable $onOutput = null): array
    {
        $process = new Process($command);
        $profile = $this->userProfile();
        $env = getenv() ?: [];
        // Zonder dit buffert Python de uitvoer van esptool tot het einde. Bij de snelle
        // USB van de camera kwam de voortgang dan pas binnen als het flashen al klaar was.
        $env['PYTHONUNBUFFERED'] = '1';
        if ($profile !== null) {
            $env['USERPROFILE'] = $profile;
            $env['APPDATA'] = $profile.'\\AppData\\Roaming';
            $env['LOCALAPPDATA'] = $profile.'\\AppData\\Local';
            $env['PYTHONPATH'] = $profile.'\\AppData\\Roaming\\Python\\Python313\\site-packages';
        }
        $process->setEnv($env);
        $process->setTimeout($timeout);

        try {
            $process->run($onOutput);
        } catch (ProcessTimedOutException) {
            return ['ok' => false, 'output' => ''];
        }

        return [
            'ok' => $process->isSuccessful(),
            'output' => $process->getOutput()."\n".$process->getErrorOutput(),
        ];
    }

    private function toolsReady(): bool
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return false;
        }

        foreach (['python', 'esptool'] as $key) {
            $path = $this->path($key);

            if ($path === '' || ! is_file($path)) {
                return false;
            }
        }

        return true;
    }

    private function path(string $key): string
    {
        return (string) config('ops.usb_flash.'.$key);
    }

    private function firmwarePath(string $board): string
    {
        return match ($board) {
            'd1', 'd1s' => (string) config('ops.usb_flash.firmware.'.$board),
            'cam' => (string) config('ops.usb_flash.cam.firmware'),
            default => '',
        };
    }

    private function bootloaderPath(string $board): string
    {
        return $board === 'cam' ? (string) config('ops.usb_flash.cam.bootloader') : $this->path('bootloader');
    }

    /**
     * Adressen uit flash.json in de map van firmware.bin, anders de oude indeling.
     *
     * @return list<array{offset: string, path: string}>|null
     */
    public function images(string $board): ?array
    {
        return FlashLayout::images($this->bootloaderPath($board), $this->partitionsPath($board), $this->firmwarePath($board));
    }

    private function partitionsPath(string $board): string
    {
        return $board === 'cam' ? (string) config('ops.usb_flash.cam.partitions') : $this->path('partitions');
    }

    private function userProfile(): ?string
    {
        $python = $this->path('python');
        if (preg_match('/^(C:\\\\Users\\\\[^\\\\]+)\\\\/i', $python, $match) === 1) {
            return $match[1];
        }

        return null;
    }

    private function isComPort(string $port): bool
    {
        return (bool) preg_match('/^COM\d+$/', $port);
    }
}
