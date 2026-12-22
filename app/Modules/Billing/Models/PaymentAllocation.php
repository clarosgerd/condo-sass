<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * G1: qué parte de un abono cubrió un cargo. Solo se inserta; RP3: ReleaseChargePayments las borra al
 * anular un cargo pagado, y el libro guarda el movimiento.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $payment_id
 * @property int $charge_id
 * @property int $amount centavos
 * @property Carbon|null $created_at
 * @property-read Payment $payment
 * @property-read Charge $charge
 */
class PaymentAllocation extends Model
{
    use BelongsToCondominium;

    public const UPDATED_AT = null;

    protected $fillable = ['payment_id', 'charge_id', 'amount'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return BelongsTo<Charge, $this>
     */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(Charge::class);
    }
}
