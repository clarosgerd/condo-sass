<?php

declare(strict_types=1);

namespace App\Modules\Staff\Models;

use App\Modules\Staff\Enums\StaffDocumentKind;
use App\Shared\Audit\Audited;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * PE1 (PER-01): un documento de una persona del personal (contrato, antecedentes, certificado), con
 * vencimiento opcional. El archivo va en el disco privado y se baja solo con permiso.
 *
 * @property int $id
 * @property int $staff_member_id
 * @property StaffDocumentKind $kind
 * @property string $title
 * @property Carbon|null $expires_on
 * @property string $file_path
 * @property string $file_name
 * @property string $mime_type
 * @property int $file_size
 * @property int|null $uploaded_by
 * @property Carbon|null $expiry_notified_for
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class StaffDocument extends Model
{
    use Audited;

    /** Días antes del vencimiento en que se avisa "vence pronto". */
    public const int EXPIRING_DAYS = 30;

    protected $fillable = ['kind', 'title', 'expires_on'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => StaffDocumentKind::class,
            'expires_on' => 'date',
            'expiry_notified_for' => 'date',
        ];
    }

    /**
     * @return BelongsTo<StaffMember, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_member_id');
    }

    /** null (sin vencimiento o lejos), "expiring" (en los próximos 30 días) o "expired". */
    public function expiry(CarbonImmutable $today): ?string
    {
        if ($this->expires_on === null) {
            return null;
        }

        $expires = $this->expires_on->toDateString();

        return match (true) {
            $expires < $today->toDateString() => 'expired',
            $expires <= $today->addDays(self::EXPIRING_DAYS)->toDateString() => 'expiring',
            default => null,
        };
    }

    public function auditType(): string
    {
        return __('Documento del personal');
    }

    public function auditLabel(): string
    {
        return $this->title;
    }

    /** Es de la administradora: no va a la auditoría del condominio activo de quien la edita. */
    public function auditCondominiumId(): ?int
    {
        return null;
    }
}
