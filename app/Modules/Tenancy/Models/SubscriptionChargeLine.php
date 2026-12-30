<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * PL2/SP2: una línea del cobro mensual de una administradora: el plan; las viviendas de un condominio
 * (units = viviendas facturables, base = precio por vivienda); o el uso de un condominio en un mes
 * (viviendas que pagaron, lo recaudado, porcentaje y monto). Guarda los datos con que se calculó: cambiar el
 * plan o el porcentaje después no cambia lo cobrado.
 *
 * @property int $id
 * @property int $subscription_charge_id
 * @property string $kind plan | units | usage
 * @property string $description
 * @property int|null $source_condominium_id
 * @property CarbonImmutable|null $usage_period
 * @property int|null $units
 * @property int|null $base centavos
 * @property int|null $rate puntos básicos
 * @property int $amount centavos
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SubscriptionCharge $charge
 */
final class SubscriptionChargeLine extends Model
{
    public const string PLAN = 'plan';

    public const string UNITS = 'units';

    public const string USAGE = 'usage';

    protected $fillable = ['kind', 'description', 'source_condominium_id', 'usage_period', 'units', 'base', 'rate', 'amount'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'usage_period' => 'immutable_date',
            'units' => 'integer',
            'base' => 'integer',
            'rate' => 'integer',
            'amount' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<SubscriptionCharge, $this>
     */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(SubscriptionCharge::class, 'subscription_charge_id');
    }
}
