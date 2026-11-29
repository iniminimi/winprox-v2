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

        return $device->card_pull === 'files' ? 'files' : 'idle';
    }

    /**
     * @param  list<array{name: string, bytes: int}>  $files
     */
    public function replaceList(string $mac, array $files): ?string
    {
        $device = $this->pulling($mac);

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
        if (! preg_match('/^p\d{4}\.jpg$/', $name)) {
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

        $device = $this->pulling($mac);
        $row = CameraCardFile::query()
            ->where('hardware_device_id', $device->id)
            ->where('name', $name)
            ->first();

        if ($row === null) {
            throw ValidationException::withMessages([
                'name' => ['name'],
            ]);
        }

        $path = 'camera-cards/'.$device->id.'/'.$name;
        Storage::disk('local')->put($path, $bytes);
        $row->path = $path;
        $row->byte_size = strlen($bytes);
        $row->save();

        return $this->nextName($device);
    }

    private function pulling(string $mac): HardwareDevice
    {
        $device = $this->find($mac);
        $this->touch($device);

        if ($device->card_pull !== 'files') {
            throw ValidationException::withMessages([
                'pull' => ['idle'],
            ]);
        }

        return $device;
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
