<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\CameraCardFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CameraCardFileController extends Controller
{
    public function __invoke(CameraCardFile $file): StreamedResponse
    {
        $device = $file->device;
        abort_if($device === null, 404);
        Gate::authorize('testCamera', $device);
        abort_if($file->path === null || $file->path === '', 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($file->path), 404);

        return $disk->response($file->path, $file->name, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
