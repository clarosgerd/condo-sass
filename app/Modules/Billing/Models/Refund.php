<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Models\User;
use App\Modules\Billing\Enums\LedgerSource;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * G4 (BIL-10): devolución a la vivienda de parte de lo que un abono dejó a favor. Tiene su débito
 * en el libro (EXPEN, donde está el saldo a favor) y no se edita.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $unit_id
 * @property int $payment_id
 * @property PaymentMethod $method
 * @property int $amount centavos
 * @property CarbonImmutable $refunded_on
 * @property string $reason
 * @property string|null $reference
 * @property int|null $recorded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Payment $payment
 * @property int $treasury_id
 * @property-read Treasury $treasury
 * @property-read User|null $recorder
 */
class Refund extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['treasury_id', 'unit_id', 'payment_id', 'method', 'amount', 'refunded_on', 'reason', 'reference', 'recorded_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'amount' => 'integer',
            'refunded_on' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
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
     * @return HasMany<LedgerEntry, $this>
     */
    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class, 'source_id')->where('source_type', LedgerSource::Refund);
    }

    public function auditType(): string
    {
        return __('Reintegro');
    }

    public function auditLabel(): string
    {
        return $this->reason;
    }
}
