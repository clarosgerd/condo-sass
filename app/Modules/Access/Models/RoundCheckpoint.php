<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * RD1 (ACC-17): un punto de control de las rondas (portón, piscina, parqueo). Su QR lleva el token;
 * no se borra, se desactiva (las marcas lo siguen nombrando).
 *
 * @property int $id
 * @property int $condominium_id
 * @property string $name
 * @property string|null $hint dónde está el cartel
 * @property string $token
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class RoundCheckpoint extends Model
{
    use Audited, BelongsToCondominium;

    /** Lo que lleva el QR: el prefijo y el token. */
    public const string QR_PREFIX = 'RONDA:';

    protected $fillable = ['name', 'hint', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        self::creating(function (self $checkpoint): void {
            $checkpoint->token ??= Str::lower(Str::random(24));
        });
    }

    public function qrContent(): string
    {
        return self::QR_PREFIX.$this->token;
    }

    /** El token de lo que leyó la cámara: con el prefijo o solo. */
    public static function tokenFrom(string $read): string
    {
        $read = trim($read);

        return Str::lower(str_starts_with(Str::upper($read), self::QR_PREFIX) ? substr($read, strlen(self::QR_PREFIX)) : $read);
    }

    public function auditType(): string
    {
        return __('Punto de ronda');
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
