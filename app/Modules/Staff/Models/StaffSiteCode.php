<?php

declare(strict_types=1);

namespace App\Modules\Staff\Models;

use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PE3 (PER-06, D-05): el QR fijo del condominio para que el personal con cuenta marque su propia
 * asistencia. El token va cifrado, para volver a imprimirlo; se reconoce por su hash.
 *
 * @property int $id
 * @property int $condominium_id
 * @property string $token
 * @property string $token_hash
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class StaffSiteCode extends Model
{
    use BelongsToCondominium;

    /** Lo que lleva el QR antes del token: así el lector sabe que es el del condominio. */
    public const string PREFIX = 'condo-sitio:';

    protected $hidden = ['token'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['token' => 'encrypted'];
    }

    public function content(): string
    {
        return self::PREFIX.$this->token;
    }
}
