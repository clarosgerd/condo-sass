<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * H2: la multa que generó un cargo vencido. La multa es un cargo más (con su débito en el libro y
 * su auditoría); esta fila solo une los dos y recuerda si ya se avisó por correo.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $charge_id el cargo vencido
 * @property int $fee_charge_id el cargo de la multa
 * @property int|null $rule_id
 * @property CarbonImmutable $applied_on
 * @property Carbon|null $notified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Charge $charge
 * @property-read Charge $feeCharge
 */
class LateFee extends Model
{
    use BelongsToCondominium;

    protected $fillable = ['charge_id', 'fee_charge_id', 'rule_id', 'applied_on'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['applied_on' => 'immutable_date', 'notified_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Charge, $this>
     */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(Charge::class);
    }

    /**
     * @return BelongsTo<Charge, $this>
     */
    public function feeCharge(): BelongsTo
    {
        return $this->belongsTo(Charge::class, 'fee_charge_id');
    }
}
