<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Cameras\ReceiveCameraCardAction;
use App\Actions\Ops\ArmHardwareBluetoothAction;
use App\Http\Requests\Cameras\StoreCameraCardFileRequest;
use App\Http\Requests\Cameras\StoreCameraCardListRequest;
use App\Http\Requests\Cameras\StoreCameraCardSavedRequest;
use Illuminate\Http\JsonResponse;

class CameraCardController extends Controller
{
    public function show(string $mac, ReceiveCameraCardAction $receive): JsonResponse
    {
        return $this->success([
            'pull' => $receive->poll($mac),
            'bluetooth' => app(ArmHardwareBluetoothAction::class)->armed($mac),
        ]);
    }

    public function list(StoreCameraCardListRequest $request, string $mac, ReceiveCameraCardAction $receive): JsonResponse
    {
        /** @var list<array{name: string, bytes: int}> $files */
        $files = $request->validated('files');

        return $this->success([
            'next' => $receive->replaceList($mac, $files),
        ]);
    }

    public function saved(StoreCameraCardSavedRequest $request, string $mac, ReceiveCameraCardAction $receive): JsonResponse
    {
        $receive->saved($mac, (string) $request->validated('name'));

        return $this->success([
            'pull' => 'files',
        ]);
    }

    public function fail(string $mac, ReceiveCameraCardAction $receive): JsonResponse
    {
        $receive->fail($mac);

        return $this->success([
            'pull' => 'idle',
        ]);
    }

    public function file(StoreCameraCardFileRequest $request, string $mac, ReceiveCameraCardAction $receive): JsonResponse
    {
        return $this->success([
            'next' => $receive->storeFile($mac, (string) $request->validated('name'), $request->getContent()),
        ]);
    }
}
