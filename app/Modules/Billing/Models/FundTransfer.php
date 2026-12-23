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
 * FO1 (FON-04): plata que se aparta del saldo libre a un fondo (`in`) o vuelve al saldo libre (`out`),
 * con motivo. No cambia el saldo del condominio. No se borra: se anula con motivo mientras su mes
 * esté abierto.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $fund_id
 * @property 'in'|'out' $direction
 * @property int $amount
 * @property CarbonImmutable $transferred_on
 * @property string $reason
 * @property int|null $recorded_by
 * @property CarbonImmutable|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Fund $fund
 * @property-read User|null $recorder
 * @property-read User|null $voider
 */
class FundTransfer extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['fund_id', 'direction', 'amount', 'transferred_on', 'reason', 'recorded_by'];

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
     * @return BelongsTo<Fund, $this>
     */
    public function fund(): BelongsTo
    {
        return $this->belongsTo(Fund::class);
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
        return __('Movimiento de un fondo');
    }

    public function auditLabel(): string
    {
        return $this->transferred_on->format('d/m/Y');
    }
}
