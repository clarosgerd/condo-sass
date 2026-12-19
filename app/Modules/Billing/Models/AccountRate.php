<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Modules\Billing\Enums\RateMethod;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * E3 (BIL-02): tarifa de una cuenta desde un mes. Vale hasta que empieza la versión siguiente.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $account_id
 * @property CarbonImmutable $effective_from
 * @property RateMethod $method
 * @property int|null $amount centavos: por vivienda (fijo) o total a repartir (alícuota)
 * @property array<string, int>|null $amounts_by_type centavos por tipo de unidad
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Account $account
 */
class AccountRate extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['account_id', 'effective_from', 'method', 'amount', 'amounts_by_type'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'effective_from' => 'immutable_date',
            'method' => RateMethod::class,
            'amount' => 'integer',
            'amounts_by_type' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * @return HasMany<UnitRateOverride, $this>
     */
    public function overrides(): HasMany
    {
        return $this->hasMany(UnitRateOverride::class);
    }

    public function auditType(): string
    {
        return __('Tarifa');
    }

    public function auditLabel(): string
    {
        return $this->account->code.' '.$this->effective_from->format('m/Y');
    }
}
