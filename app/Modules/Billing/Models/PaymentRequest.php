<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Models\User;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Enums\PaymentRequestStatus;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * G3 (BIL-08): un residente avisa que pagó (transferencia o depósito) y sube el comprobante. La
 * administración la aprueba (se crea el abono) o la rechaza con motivo.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $unit_id
 * @property int|null $submitted_by
 * @property PaymentMethod $method
 * @property int $amount centavos
 * @property CarbonImmutable $paid_on
 * @property string|null $reference
 * @property string|null $notes
 * @property string $receipt_path comprobante, en el disco privado
 * @property string $receipt_name
 * @property PaymentRequestStatus $status
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $rejection_reason
 * @property int|null $payment_id el abono que se creó al aprobarla
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $submitter
 * @property-read User|null $reviewer
 * @property-read Payment|null $payment
 */
class PaymentRequest extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['unit_id', 'submitted_by', 'method', 'amount', 'paid_on', 'reference', 'notes', 'receipt_path', 'receipt_name'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'amount' => 'integer',
            'paid_on' => 'immutable_date',
            'status' => PaymentRequestStatus::class,
            'reviewed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function isPending(): bool
    {
        return $this->status === PaymentRequestStatus::Pending;
    }

    public function auditType(): string
    {
        return __('Solicitud de pago');
    }

    public function auditLabel(): string
    {
        return __('Solicitud del :date', ['date' => $this->paid_on->format('d/m/Y')]);
    }
}
