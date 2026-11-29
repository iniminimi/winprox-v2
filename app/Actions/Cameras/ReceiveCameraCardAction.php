<?php

declare(strict_types=1);

namespace App\Actions\Cameras;

use App\Enums\HardwareDeviceType;
use App\Models\CameraCardFile;
use App\Models\HardwareDevice;
use App\Support\Ops\HardwareMac;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class ReceiveCameraCardAction
{
    public function poll(string $mac): string
    {
        $device = $this->find($mac);
        $this->touch($device);

        $pull = (string) $device->card_pull;

        return in_array($pull, ['files', 'snap', 'look', 'arm'], true) ? $pull : 'idle';
    }

    public function saved(string $mac, string $name): void
    {
        if (! preg_match('/^p\d{4}\.jpg$/', $name)) {
            throw ValidationException::withMessages([
                'name' => ['name'],
            ]);
        }

        $device = $this->find($mac);
        $this->touch($device);

        if ($device->card_pull !== 'snap') {
            throw ValidationException::withMessages([
                'pull' => ['idle'],
            ]);
        }

        $row = CameraCardFile::query()->firstOrNew([
            'hardware_device_id' => $device->id,
            'name' => $name,
        ]);
        if (! $row->exists) {
            $row->byte_size = 0;
            $row->path = null;
        }
        $row->save();

        $device->card_pull = 'files';
        $device->save();
    }

    public function fail(string $mac): void
    {
        $device = $this->find($mac);
        $this->touch($device);

        if (! in_array($device->card_pull, ['snap', 'look', 'arm'], true)) {
            throw ValidationException::withMessages([
                'pull' => ['idle'],
            ]);
        }

        $device->card_pull = 'fail-'.$device->card_pull;
        $device->save();
    }

    /**
     * @param  list<array{name: string, bytes: int}>  $files
     */
    public function replaceList(string $mac, array $files): ?string
    {
        $device = $this->pulling($mac);

        if ($files === []) {
            return $this->nextName($device);
        }

        DB::transaction(function () use ($device, $files): void {
            $names = [];
            foreach ($files as $file) {
                $name = $file['name'];
                $names[] = $name;
                $row = CameraCardFile::query()->firstOrNew([
                    'hardware_device_id' => $device->id,
                    'name' => $name,
                ]);
                $row->byte_size = (int) $file['bytes'];
                if (! $row->exists) {
                    $row->path = null;
                }
                $row->save();
            }

            $gone = CameraCardFile::query()
                ->where('hardware_device_id', $device->id)
                ->when($names !== [], fn ($query) => $query->whereNotIn('name', $names))
                ->get();

            foreach ($gone as $row) {
                if ($row->path !== null && $row->path !== '') {
                    Storage::disk('local')->delete($row->path);
                }
                $row->delete();
            }
        });

        return $this->nextName($device);
    }

    public function storeFile(string $mac, string $name, string $bytes): ?string
    {
        if (! preg_match('/^(?:p\d{4}|s0001|l0001|b000[1-3])\.jpg$/', $name)) {
            throw ValidationException::withMessages([
                'name' => ['name'],
            ]);
        }

        $max = min(1_500_000, max(1, (int) config('camera.max_upload_kb', 8192)) * 1024);
        if (strlen($bytes) < 4 || strlen($bytes) > $max || ! str_starts_with($bytes, "\xFF\xD8")) {
            throw ValidationException::withMessages([
                'file' => ['file'],
            ]);
        }

        $device = $this->accepting($mac);
        $row = CameraCardFile::query()
            ->where('hardware_device_id', $device->id)
            ->where('name', $name)
            ->first();

        if ($row === null && $this->isTestFile((string) $device->card_pull, $name)) {
            $row = new CameraCardFile([
                'hardware_device_id' => $device->id,
                'name' => $name,
            ]);
        }

        if ($row === null || ($device->card_pull !== 'files' && ! $this->isTestFile((string) $device->card_pull, $name))) {
            throw ValidationException::withMessages([
                'name' => ['name'],
            ]);
        }

        $path = 'camera-cards/'.$device->id.'/'.$name;
        Storage::disk('local')->put($path, $bytes);
        $row->path = $path;
        $row->byte_size = strlen($bytes);
        $row->save();

        if ($device->card_pull === 'snap' || $device->card_pull === 'look') {
            $device->card_pull = null;
            $device->save();

            return null;
        }

        if ($device->card_pull === 'arm') {
            $ready = CameraCardFile::query()
                ->where('hardware_device_id', $device->id)
                ->whereIn('name', ['b0001.jpg', 'b0002.jpg', 'b0003.jpg'])
                ->whereNotNull('path')
                ->count();
            if ($ready >= 3) {
                $device->card_pull = null;
                $device->save();
            }

            return null;
        }

        return $this->nextName($device);
    }

    private function pulling(string $mac): HardwareDevice
    {
        $device = $this->accepting($mac);

        if ($device->card_pull !== 'files') {
            throw ValidationException::withMessages([
                'pull' => ['idle'],
            ]);
        }

        return $device;
    }

    private function accepting(string $mac): HardwareDevice
    {
        $device = $this->find($mac);
        $this->touch($device);

        if (! in_array($device->card_pull, ['files', 'snap', 'look', 'arm'], true)) {
            throw ValidationException::withMessages([
                'pull' => ['idle'],
            ]);
        }

        return $device;
    }

    private function isTestFile(string $pull, string $name): bool
    {
        return match ($pull) {
            'snap' => $name === 's0001.jpg',
            'look' => $name === 'l0001.jpg',
            'arm' => in_array($name, ['b0001.jpg', 'b0002.jpg', 'b0003.jpg'], true),
            default => false,
        };
    }

    private function find(string $mac): HardwareDevice
    {
        $normalized = HardwareMac::normalize($mac);
        if (! HardwareMac::isValid($normalized)) {
            throw new ModelNotFoundException();
        }

        $device = HardwareDevice::query()
            ->where('mac', $normalized)
            ->where('type', HardwareDeviceType::Camera->value)
            ->first();

        if ($device === null) {
            throw new ModelNotFoundException();
        }

        return $device;
    }

    private function touch(HardwareDevice $device): void
    {
        $device->last_seen_at = now();
        $device->save();
    }

    private function nextName(HardwareDevice $device): ?string
    {
        $row = CameraCardFile::query()
            ->where('hardware_device_id', $device->id)
            ->whereNull('path')
            ->orderBy('name')
            ->first();

        if ($row === null) {
            $device->card_pull = null;
            $device->save();

            return null;
        }

        return $row->name;
    }
}
