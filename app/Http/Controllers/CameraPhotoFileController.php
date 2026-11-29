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
    public function __invoke(CameraPhoto $photo, ReadCameraPhotoAction $read): Response
    {
        Gate::authorize('view', $photo);

        try {
            $bytes = $read->handle($photo, (int) Tenancy::id(), auth()->id());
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
