<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Models\User;
use App\Modules\Billing\Enums\MonthlyReportStatus;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * RE4 (REP-06, REP-07): la rendición de cuentas de un mes. Mientras se arma, los números salen en
 * vivo (MonthlyReportBuilder); al cerrarla quedan fijos en `snapshot` y ya no cambian aunque después
 * se registre un cobro con fecha de ese mes: ese entra en la rendición siguiente, como atrasado.
 *
 * @property int $id
 * @property int $condominium_id
 * @property CarbonImmutable $period primer día del mes
 * @property MonthlyReportStatus $status
 * @property int|null $opening_balance centavos; solo en la primera (las otras siguen a la anterior)
 * @property string|null $notes
 * @property array<string, mixed>|null $snapshot los números al cerrar
 * @property CarbonImmutable|null $closed_at
 * @property int|null $closed_by
 * @property string|null $observation
 * @property CarbonImmutable|null $observed_at
 * @property int|null $observed_by
 * @property CarbonImmutable|null $approved_at
 * @property int|null $approved_by
 * @property int|null $document_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $closer
 * @property-read User|null $observer
 * @property-read User|null $approver
 */
class MonthlyReport extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['period', 'status', 'opening_balance', 'notes'];

    /**
     * Los números van en la rendición, no en la auditoría.
     *
     * @var list<string>
     */
    protected array $auditExcept = ['snapshot'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period' => 'immutable_date',
            'status' => MonthlyReportStatus::class,
            'opening_balance' => 'integer',
            'snapshot' => 'array',
            'closed_at' => 'immutable_datetime',
            'observed_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'document_id' => 'integer',
        ];
    }

    /** "2026-12" */
    public function key(): string
    {
        return $this->period->format('Y-m');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function observer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'observed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function auditType(): string
    {
        return __('Rendición de cuentas');
    }

    public function auditLabel(): string
    {
        return $this->period->translatedFormat('F \d\e Y');
    }
}
