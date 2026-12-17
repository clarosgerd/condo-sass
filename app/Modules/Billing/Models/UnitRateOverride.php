<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * E3: monto ajustado a mano para una vivienda dentro de una versión de la tarifa.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $account_rate_id
 * @property int $unit_id
 * @property int $amount centavos
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read AccountRate $rate
 */
class UnitRateOverride extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['unit_id', 'amount'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    /**
     * @return BelongsTo<AccountRate, $this>
     */
    public function rate(): BelongsTo
    {
        return $this->belongsTo(AccountRate::class, 'account_rate_id');
    }

    public function auditType(): string
    {
        return __('Ajuste de tarifa');
    }

    public function auditLabel(): string
    {
        return $this->rate->auditLabel().' · '.__('unidad').' '.$this->unit_id;
    }
}
