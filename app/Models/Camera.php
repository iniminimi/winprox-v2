<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\Cameras\CameraPublicKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Camera extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'unit_id',
        'clock_point_id',
        'forwarding_enabled',
        'pairing_code',
        'pairing_expires_at',
        'device_hint',
        'paired_at',
        'last_seen_at',
        'token_hash',
        'token_prefix',
    ];

    protected function casts(): array
    {
        return [
            'forwarding_enabled' => 'boolean',
            'pairing_expires_at' => 'datetime',
            'paired_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function clockPoint(): BelongsTo
    {
        return $this->belongsTo(ClockPoint::class);
    }

    public function claims(): HasMany
    {
        return $this->hasMany(CameraClaim::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(CameraPhoto::class);
    }

    public function isLinked(): bool
    {
        return $this->paired_at !== null && $this->token_hash !== null;
    }

    /** Korte camera-ID uit de sleutel (ABCD-1234); null voor een camera zonder eigen sleutel. */
    public function shortId(): ?string
    {
        return $this->key_fingerprint !== null ? CameraPublicKey::shortIdFor($this->key_fingerprint) : null;
    }

    public function hasOpenCode(): bool
    {
        return $this->pairing_code !== null && $this->pairing_expires_at?->isFuture();
    }

    /** Camera in de doos van een klokscherm: ingeschreven met een eigen sleutel. */
    /**
     * Hetzelfde toestel (zelfde MAC) hangt gekoppeld aan een Clock Point. Dan toont
     * het lokaal het niet nog eens als gekoppelde camera: het hoort bij de prikklok.
     */
    public function isAlsoLinkedAtClockPoint(): bool
    {
        if ($this->clock_point_id !== null || $this->device_hint === null || $this->device_hint === '') {
            return false;
        }

        return static::query()
            ->whereKeyNot($this->getKey())
            ->whereNotNull('clock_point_id')
            ->where('device_hint', $this->device_hint)
            ->whereNotNull('paired_at')
            ->whereNotNull('token_hash')
            ->exists();
    }

    public function isBox(): bool
    {
        return $this->key_fingerprint !== null;
    }

    /**
     * Fotoblok tonen: een gekoppelde camera in de doos, of een losgekoppelde camera
     * die nog bewaarde foto's heeft. Loskoppelen wist de sleutel, niet de foto's;
     * de beheerder moet ze blijven zien tot de bewaartermijn ze opruimt.
     */
    public function showsBoxPhotos(): bool
    {
        return ($this->isBox() && $this->isLinked()) || $this->photos()->exists();
    }

    /**
     * @return array{plain: string, hash: string, prefix: string}
     */
    public static function issueToken(): array
    {
        $plain = 'wpcam_'.Str::lower(Str::random(40));

        return [
            'plain' => $plain,
            'hash' => hash('sha256', $plain),
            'prefix' => substr($plain, 0, 16),
        ];
    }

    public static function hashToken(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    public function matchesToken(string $plainToken): bool
    {
        return $this->token_hash !== null
            && hash_equals($this->token_hash, self::hashToken($plainToken));
    }
}
