<?php

declare(strict_types=1);

namespace App\Modules\Staff\Models;

use App\Modules\Staff\Enums\StaffPosition;
use App\Shared\Audit\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * PE1 (PER-01): una persona del personal de la administradora. No es de un condominio: trabaja en
 * los que tenga asignados. No se borra: se desactiva, y eso termina sus asignaciones abiertas.
 *
 * @property int $id
 * @property int $organization_id
 * @property int|null $user_id
 * @property string $name
 * @property string|null $document_number
 * @property string|null $phone
 * @property StaffPosition $position
 * @property Carbon|null $hired_on
 * @property bool $is_active
 * @property string|null $photo_path
 * @property string|null $notes
 * @property string|null $credential_token
 * @property string|null $credential_hash
 * @property Carbon|null $credential_issued_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class StaffMember extends Model
{
    use Audited;

    /** Lo que lleva el QR de la credencial antes del token: así el lector sabe que es del personal. */
    public const string CREDENTIAL_PREFIX = 'condo-personal:';

    protected $hidden = ['credential_token', 'credential_hash'];

    protected $fillable = ['name', 'document_number', 'phone', 'position', 'hired_on', 'is_active', 'notes'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => StaffPosition::class,
            'hired_on' => 'date',
            'is_active' => 'boolean',
            'credential_token' => 'encrypted',
            'credential_issued_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<StaffDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(StaffDocument::class);
    }

    public function credentialContent(): ?string
    {
        return $this->credential_token === null ? null : self::CREDENTIAL_PREFIX.$this->credential_token;
    }

    public function auditType(): string
    {
        return __('Personal');
    }

    public function auditLabel(): string
    {
        return $this->name;
    }

    /** Es de la administradora: no va a la auditoría del condominio activo de quien la edita. */
    public function auditCondominiumId(): ?int
    {
        return null;
    }
}
