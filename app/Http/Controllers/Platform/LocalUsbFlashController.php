<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Actions\Ops\DetectUsbFlashTargetAction;
use App\Actions\Ops\FlashUsbClockAction;
use App\Data\Ops\UsbFlashSighting;
use App\Http\Requests\Ops\FlashUsbClockRequest;
use Illuminate\Http\JsonResponse;

class LocalUsbFlashController
{
    public function detect(FlashUsbClockRequest $request, DetectUsbFlashTargetAction $detect): JsonResponse
    {
        return $this->payload($detect->handle($request->string('board')->toString()));
    }

    public function run(FlashUsbClockRequest $request, FlashUsbClockAction $flash): JsonResponse
    {
        $userId = $request->user()?->id;

        return $this->payload($flash->handle(
            strtoupper($request->string('mac')->toString()),
            $request->string('board')->toString(),
            $userId !== null ? (int) $userId : null,
        ));
    }

    private function payload(UsbFlashSighting $seen): JsonResponse
    {
        return response()->json([
            'status' => $seen->status,
            'type' => $seen->typeLabel,
            'mac' => $seen->macDisplay,
            'raw' => $seen->mac,
            'message' => $seen->message(),
        ]);
    }
}
