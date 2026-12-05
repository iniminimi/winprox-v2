<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Ota\CreateFirmwareUploadKeyAction;
use App\Actions\Ota\StoreFirmwareReleaseAction;
use App\Data\Ota\StoreFirmwareReleaseData;
use App\Http\Requests\Ota\StoreFirmwareReleaseRequest;
use App\Models\FirmwareRelease;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;

/**
 * Opladen door scripts/sign_release.py --upload, met de uploadsleutel (alleen firmware:upload).
 * Zelfde controles als het formulier op Toestellen; de versie wacht daarna op goedkeuring.
 */
class FirmwareReleaseController extends Controller
{
    public function store(StoreFirmwareReleaseRequest $request, StoreFirmwareReleaseAction $store): JsonResponse
    {
        // Alleen de aparte uploadsleutel, geen gewone API-sleutel met '*'.
        $token = $request->user()?->currentAccessToken();
        abort_unless($token !== null && $token->abilities === [CreateFirmwareUploadKeyAction::ABILITY], 403);
        $this->authorize('create', FirmwareRelease::class);

        $manifestFile = $request->file('manifest');
        $firmwareFile = $request->file('firmware');
        abort_unless($manifestFile instanceof UploadedFile && $firmwareFile instanceof UploadedFile, 422);

        $manifest = StoreFirmwareReleaseRequest::decodeManifest((string) $manifestFile->get());
        if ($manifest === null) {
            return $this->failed('ota_manifest_invalid');
        }

        try {
            $release = $store->handle(
                StoreFirmwareReleaseData::fromManifest($manifest),
                (string) $firmwareFile->get(),
                (int) $request->user()->id,
            );
        } catch (InvalidArgumentException $e) {
            return $this->failed($e->getMessage());
        }

        return $this->success([
            'id' => $release->id,
            'variant' => $release->variant->value,
            'version' => $release->version,
            'status' => $release->status->value,
        ], 201);
    }

    private function failed(string $code): JsonResponse
    {
        return response()->json([
            'error' => $code,
            'message' => __('ops.ota.errors.'.$code),
        ], 422);
    }
}
