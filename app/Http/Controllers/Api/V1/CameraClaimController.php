<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Cameras\EnrollBoxCameraAction;
use App\Actions\Cameras\LoadCameraPhotoKeyAction;
use App\Actions\Cameras\SubmitCameraClaimAction;
use App\Http\Requests\Cameras\EnrollBoxCameraRequest;
use App\Actions\Cameras\TouchCameraAction;
use App\Enums\CameraClaimStatus;
use App\Http\Requests\Cameras\SubmitCameraClaimRequest;
use App\Models\Camera;
use App\Models\CameraClaim;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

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
        }

        return $this->success($body);
    }
}
