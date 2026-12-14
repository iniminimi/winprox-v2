<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Cameras\EnrollBoxCameraAction;
use App\Actions\Cameras\LoadCameraPhotoKeyAction;
use App\Actions\Cameras\SubmitCameraClaimAction;
use App\Actions\Ops\RecordHardwareDevicePingAction;
use App\Actions\Ota\BuildOtaPingPayloadAction;
use App\Actions\Ota\ResolveFirmwareDownloadAction;
use App\Http\Requests\Cameras\EnrollBoxCameraRequest;
use App\Actions\Cameras\TouchCameraAction;
use App\Enums\CameraClaimStatus;
use App\Enums\HardwareDeviceType;
use App\Http\Requests\Cameras\SubmitCameraClaimRequest;
use App\Models\Camera;
use App\Models\CameraClaim;
use App\Models\FirmwareRelease;
use App\Models\HardwareDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class CameraClaimController extends Controller
{
    public function enroll(EnrollBoxCameraRequest $request, EnrollBoxCameraAction $enroll, LoadCameraPhotoKeyAction $photoKey): JsonResponse
    {
        try {
            return $this->success([
                ...$enroll->handle(
                    (string) $request->validated('ticket'),
                    (string) $request->validated('public_key'),
                    (string) $request->validated('signature'),
                    $request->validated('mac'),
                ),
                'photo_key' => $photoKey->handle()['public'],
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function store(SubmitCameraClaimRequest $request, SubmitCameraClaimAction $submit): JsonResponse
    {
        $claim = $submit->handle(
            (string) $request->validated('code'),
            (string) $request->validated('device_hint'),
            $request->ip(),
        );

        return $this->success([
            'claim_token' => $claim->claim_token,
            'status' => CameraClaimStatus::Pending->value,
        ], 201);
    }

    public function show(string $claimToken): JsonResponse
    {
        $claim = CameraClaim::query()
            ->withoutGlobalScopes()
            ->where('claim_token', $claimToken)
            ->first();

        if ($claim === null) {
            abort(404);
        }

        $data = [
            'status' => $claim->status->value,
        ];

        if ($claim->status === CameraClaimStatus::Confirmed && $claim->issued_token !== null && $claim->expires_at?->isFuture()) {
            $camera = $claim->camera()->withoutGlobalScopes()->first();
            $data['camera_key'] = $claim->issued_token;
            $data['forwarding'] = (bool) $camera?->forwarding_enabled;
        }

        return $this->success($data);
    }

    public function status(Request $request, TouchCameraAction $touch): JsonResponse
    {
        $camera = $request->attributes->get('camera');
        abort_unless($camera instanceof Camera, 401);

        $touch->handle($camera);

        $body = ['forwarding' => (bool) $camera->forwarding_enabled];
        if ($camera->isBox()) {
            // Camera in de doos: publieke sleutel waarmee ze haar foto's versleutelt.
            $body['photo_key'] = app(LoadCameraPhotoKeyAction::class)->handle()['public'];
            // Zelfde uren als het scherm in de doos: daarbuiten kijkt de camera niet.
            $camera->loadMissing(['clockPoint', 'unit.screen']);
            $hours = $camera->clockPoint ?? $camera->unit?->screen;
            $body['on_from'] = $hours?->display_on_from !== null ? substr((string) $hours->display_on_from, 0, 5) : null;
            $body['on_until'] = $hours?->display_on_until !== null ? substr((string) $hours->display_on_until, 0, 5) : null;
            // Updates op afstand, zoals de ping van de prikklok: versie, plaats en resultaat
            // bewaren, en eventueel een update aanbieden. Mag de statuscheck nooit breken.
            $body = [...$body, ...$this->ota($request, $camera)];
        }

        return $this->success($body);
    }

    /**
     * Firmware voor een update op afstand van de camera in de doos. Ondertekende url (per
     * toestel, tijdelijk), de camerasleutel, en het toestel moet deze camera zijn (MAC) en in
     * een actieve uitrol van deze release zitten (ResolveFirmwareDownloadAction).
     */
    public function firmware(
        Request $request,
        FirmwareRelease $release,
        HardwareDevice $device,
        ResolveFirmwareDownloadAction $resolve,
    ): SymfonyResponse {
        $camera = $request->attributes->get('camera');
        abort_unless($camera instanceof Camera, 401);
        if ($device->type !== HardwareDeviceType::Camera || $device->mac === null || $device->mac !== $camera->device_hint) {
            return response()->json(['error' => 'not_available'], 403);
        }
        $path = $resolve->handle($release, $device, (string) $request->header('X-WinProx-Mac', ''));
        if ($path === null) {
            return response()->json(['error' => 'not_available'], 403);
        }

        return Storage::disk((string) config('ota.disk'))->response($path, $release->version.'.bin', [
            'Content-Type' => 'application/octet-stream',
        ]);
    }

    /** @return array<string, mixed> */
    private function ota(Request $request, Camera $camera): array
    {
        try {
            $device = $camera->device_hint !== null ? app(RecordHardwareDevicePingAction::class)->handle(
                (string) $camera->device_hint,
                $request->header('X-WinProx-Firmware'),
                null,
                null,
                $request->header('X-WinProx-Variant'),
                $request->header('X-WinProx-Ota-Slot'),
                $request->header('X-WinProx-Ota-Result'),
                HardwareDeviceType::Camera,
            ) : null;
            if ($device === null) {
                return [];
            }

            return app(BuildOtaPingPayloadAction::class)->handle($device);
        } catch (\Throwable $e) {
            Log::warning('OTA-velden van de camera niet verwerkt; statuscheck gaat door.', ['error' => $e->getMessage()]);

            return [];
        }
    }
}
