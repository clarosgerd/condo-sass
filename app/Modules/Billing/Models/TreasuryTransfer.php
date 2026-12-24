<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Models\User;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * CJ1 (CAJ-03): un traspaso entre dos cajas del condominio (depositar el efectivo en el banco,
 * retirar para la caja chica). No cambia el saldo del condominio. No se borra: se anula con motivo
 * mientras su mes esté abierto.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $from_treasury_id
 * @property int $to_treasury_id
 * @property int $amount
 * @property CarbonImmutable $transferred_on
 * @property string|null $reference
 * @property string|null $notes
 * @property string|null $receipt_path
 * @property string|null $receipt_name
 * @property int|null $recorded_by
 * @property CarbonImmutable|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Treasury $from
 * @property-read Treasury $to
 * @property-read User|null $recorder
 * @property-read User|null $voider
 */
class TreasuryTransfer extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['from_treasury_id', 'to_treasury_id', 'amount', 'transferred_on', 'reference', 'notes', 'receipt_path', 'receipt_name', 'recorded_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'transferred_on' => 'immutable_date',
            'voided_at' => 'immutable_datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeValid(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    /**
     * @return BelongsTo<Treasury, $this>
     */
    public function from(): BelongsTo
    {
        return $this->belongsTo(Treasury::class, 'from_treasury_id');
    }

    /**
     * @return BelongsTo<Treasury, $this>
     */
    public function to(): BelongsTo
    {
        return $this->belongsTo(Treasury::class, 'to_treasury_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function auditType(): string
    {
        return __('Traspaso entre cajas');
    }

    public function auditLabel(): string
    {
        return $this->transferred_on->format('d/m/Y');
    }
}
