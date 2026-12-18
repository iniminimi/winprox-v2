<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Cameras\ReadCameraPhotoAction;
use App\Models\CameraPhoto;
use App\Support\Tenancy;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class CameraPhotoFileController extends Controller
{
    /** Eén foto groot geopend: komt in de audit. */
    public function __invoke(CameraPhoto $photo, ReadCameraPhotoAction $read): Response
    {
        return $this->respond($photo, $read, recordView: true);
    }

    /** Tegel in de galerij: geen auditregel per tegel. */
    public function thumb(CameraPhoto $photo, ReadCameraPhotoAction $read): Response
    {
        return $this->respond($photo, $read, recordView: false);
    }

    private function respond(CameraPhoto $photo, ReadCameraPhotoAction $read, bool $recordView): Response
    {
        Gate::authorize('view', $photo);

        try {
            $bytes = $read->handle($photo, (int) Tenancy::id(), auth()->id(), $recordView);
        } catch (InvalidArgumentException) {
            abort(404);
        }

        return response($bytes, 200, [
            'Content-Type' => (string) $photo->mime,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
