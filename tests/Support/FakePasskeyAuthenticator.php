<?php

namespace Tests\Support;

use App\Models\User;
use App\Models\UserPasskeyCredential;
use CBOR\ByteStringObject;
use CBOR\MapObject;
use CBOR\NegativeIntegerObject;
use CBOR\TextStringObject;
use CBOR\UnsignedIntegerObject;

/**
 * Software-toestel voor tests: maakt echte ES256-handtekeningen zoals Windows Hello of Touch ID.
 */
final class FakePasskeyAuthenticator
{
    private const FLAG_UP = 0x01;

    private const FLAG_UV = 0x04;

    private const FLAG_AT = 0x40;

    public string $credentialId;

    private \OpenSSLAsymmetricKey $key;

    private int $counter = 0;

    public function __construct(public string $rpId = 'localhost', public string $origin = 'http://localhost')
    {
        $this->credentialId = random_bytes(16);
        $settings = [
            'curve_name' => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ];
        $key = openssl_pkey_new($settings);
        if ($key === false) {
            // Windows-PHP vindt zijn openssl.cnf niet vanzelf: die van PHP zelf volstaat.
            $config = dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'extras'.DIRECTORY_SEPARATOR.'ssl'.DIRECTORY_SEPARATOR.'openssl.cnf';
            if (is_file($config)) {
                $key = openssl_pkey_new($settings + ['config' => $config]);
            }
        }
        if ($key === false) {
            throw new \RuntimeException('openssl_ec_unavailable');
        }
        $this->key = $key;
    }

    public function credentialIdB64(): string
    {
        return self::b64($this->credentialId);
    }

    /**
     * Bewaart deze sleutel rechtstreeks in de databank (zoals na een eerdere registratie).
     */
    public function storeFor(User $user, string $label = 'Edge op Windows'): UserPasskeyCredential
    {
        return UserPasskeyCredential::query()->create([
            'tenant_id' => (int) $user->tenant_id,
            'user_id' => (int) $user->id,
            'credential_id' => $this->credentialIdB64(),
            'credential_public_key' => base64_encode($this->coseKey()),
            'user_handle' => 'wp-user-'.$user->id,
            'transports' => ['internal'],
            'aaguid' => '00000000-0000-0000-0000-000000000000',
            'device_label' => $label,
            'sign_count' => 0,
        ]);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public function register(array $options): string
    {
        $clientData = json_encode([
            'type' => 'webauthn.create',
            'challenge' => self::reencode((string) $options['challenge']),
            'origin' => $this->origin,
            'crossOrigin' => false,
        ], JSON_UNESCAPED_SLASHES);

        $authData = hash('sha256', $this->rpId, true)
            .chr(self::FLAG_UP | self::FLAG_UV | self::FLAG_AT)
            .pack('N', $this->counter)
            .str_repeat("\0", 16)
            .pack('n', strlen($this->credentialId))
            .$this->credentialId
            .$this->coseKey();

        $attestation = (string) MapObject::create()
            ->add(TextStringObject::create('fmt'), TextStringObject::create('none'))
            ->add(TextStringObject::create('attStmt'), MapObject::create())
            ->add(TextStringObject::create('authData'), ByteStringObject::create($authData));

        return json_encode([
            'id' => $this->credentialIdB64(),
            'rawId' => $this->credentialIdB64(),
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => self::b64($clientData),
                'attestationObject' => self::b64($attestation),
                'transports' => ['internal'],
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public function assert(array $options, string $userHandle, ?string $origin = null, ?string $rpId = null): string
    {
        $this->counter++;
        $clientData = json_encode([
            'type' => 'webauthn.get',
            'challenge' => self::reencode((string) $options['challenge']),
            'origin' => $origin ?? $this->origin,
            'crossOrigin' => false,
        ], JSON_UNESCAPED_SLASHES);

        $authData = hash('sha256', $rpId ?? $this->rpId, true)
            .chr(self::FLAG_UP | self::FLAG_UV)
            .pack('N', $this->counter);

        openssl_sign($authData.hash('sha256', $clientData, true), $signature, $this->key, OPENSSL_ALGO_SHA256);

        return json_encode([
            'id' => $this->credentialIdB64(),
            'rawId' => $this->credentialIdB64(),
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => self::b64($clientData),
                'authenticatorData' => self::b64($authData),
                'signature' => self::b64($signature),
                'userHandle' => self::b64($userHandle),
            ],
        ]);
    }

    private function coseKey(): string
    {
        $details = openssl_pkey_get_details($this->key);
        $x = str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT);
        $y = str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);

        return (string) MapObject::create()
            ->add(UnsignedIntegerObject::create(1), UnsignedIntegerObject::create(2))
            ->add(UnsignedIntegerObject::create(3), NegativeIntegerObject::create(-7))
            ->add(NegativeIntegerObject::create(-1), UnsignedIntegerObject::create(1))
            ->add(NegativeIntegerObject::create(-2), ByteStringObject::create($x))
            ->add(NegativeIntegerObject::create(-3), ByteStringObject::create($y));
    }

    private static function reencode(string $value): string
    {
        $b64 = strtr($value, '-_', '+/');

        return self::b64((string) base64_decode($b64.str_repeat('=', (4 - strlen($b64) % 4) % 4)));
    }

    private static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
