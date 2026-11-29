<?php

declare(strict_types=1);

namespace App\Actions\Cameras;

use Illuminate\Support\Facades\File;
use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * Het sleutelpaar waarmee camera's in de doos hun foto's versleutelen.
 * De camera krijgt alleen de publieke sleutel; de privésleutel blijft op
 * de server. Bestaat het bestand nog niet, dan wordt het één keer gemaakt.
 */
final class LoadCameraPhotoKeyAction
{
    /**
     * @return array{private: OpenSSLAsymmetricKey, public: string}
     */
    public function handle(): array
    {
        $path = (string) config('camera.photo_key_path');

        if (! File::exists($path)) {
            $options = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];
            // PHP op Windows vindt openssl.cnf niet vanzelf; op Linux is dit niet nodig.
            $cnf = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
            if (PHP_OS_FAMILY === 'Windows' && is_file($cnf)) {
                $options['config'] = $cnf;
            }
            $key = openssl_pkey_new($options);
            if ($key === false || ! openssl_pkey_export($key, $pem, null, $options)) {
                throw new RuntimeException('camera_photo_key_failed');
            }
            File::ensureDirectoryExists(dirname($path));
            File::put($path, $pem);
            @chmod($path, 0600);
        }

        $private = openssl_pkey_get_private((string) File::get($path));
        if ($private === false) {
            throw new RuntimeException('camera_photo_key_invalid');
        }
        $ec = openssl_pkey_get_details($private)['ec'] ?? null;
        if (! is_array($ec)) {
            throw new RuntimeException('camera_photo_key_invalid');
        }

        $raw = "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);

        return ['private' => $private, 'public' => base64_encode($raw)];
    }
}
