<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Models\User;
use App\Modules\Billing\Enums\LedgerSource;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Support\ReceiptNumber;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * G1 (BIL-07): un pago de una vivienda. Se asigna a sus cargos abiertos más antiguos; lo que sobra
 * queda a favor y se aplica a los cargos que lleguen después. No se edita: los errores se corrigen
 * con un reintegro (G4).
 *
 * La vivienda va por id: Billing no lee la tabla de Tenancy.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $receipt_number correlativo del recibo en el condominio (G2)
 * @property int $unit_id
 * @property PaymentMethod $method
 * @property int $amount centavos
 * @property CarbonImmutable $paid_on
 * @property string|null $reference
 * @property string|null $notes
 * @property string|null $receipt_path comprobante, en el disco privado
 * @property string|null $receipt_name nombre original del comprobante
 * @property int|null $recorded_by
 * @property int|null $payment_intent_id W1: el cobro por QR que lo creó
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property int $treasury_id
 * @property-read Treasury $treasury
 * @property-read User|null $recorder
 */
class Payment extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['treasury_id', 'receipt_number', 'unit_id', 'method', 'amount', 'paid_on', 'reference', 'notes', 'receipt_path', 'receipt_name', 'recorded_by', 'payment_intent_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'amount' => 'integer',
            'receipt_number' => 'integer',
            'paid_on' => 'immutable_date',
        ];
    }

    /**
     * @return HasMany<PaymentAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    /**
     * G4: lo que se devolvió de este abono.
     *
     * @return HasMany<Refund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /**
     * CJ1: la caja por donde entró o salió la plata.
     *
     * @return BelongsTo<Treasury, $this>
     */
    public function treasury(): BelongsTo
    {
        return $this->belongsTo(Treasury::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * Asientos del abono en el libro.
     *
     * @return HasMany<LedgerEntry, $this>
     */
    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class, 'source_id')->where('source_type', LedgerSource::Payment);
    }

    /** Lo que el abono todavía no cubrió ni se reintegró (G4): queda a favor de la vivienda. */
    public function unallocated(): int
    {
        return $this->amount - (int) $this->allocations()->sum('amount') - (int) $this->refunds()->sum('amount');
    }

    /** "000123", como va en el recibo. */
    public function receiptLabel(): string
    {
        return ReceiptNumber::format($this->receipt_number);
    }

    public function auditType(): string
    {
        return __('Abono');
    }

    public function auditLabel(): string
    {
        return __('Recibo :number', ['number' => $this->receiptLabel()]);
    }
}
