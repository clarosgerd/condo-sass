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
 * @property string $name
 * @property string|null $document_number
 * @property string|null $phone
 * @property StaffPosition $position
 * @property Carbon|null $hired_on
 * @property bool $is_active
 * @property string|null $photo_path
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class StaffMember extends Model
{
    use Audited;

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
        ];
    }

    /**
     * @return HasMany<StaffDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(StaffDocument::class);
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
