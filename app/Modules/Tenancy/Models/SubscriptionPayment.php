<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Models\User;
use App\Modules\Tenancy\Enums\SubscriptionPaymentMethod;
use App\Shared\Audit\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * J4: un pago de una administradora a la plataforma. Se descuenta de su saldo, empezando por el
 * cobro más viejo.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $amount
 * @property string $currency
 * @property Carbon $paid_on
 * @property SubscriptionPaymentMethod $method
 * @property string|null $reference
 * @property string|null $notes
 * @property int|null $recorded_by
 * @property int|null $payment_intent_id
 * @property Carbon|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class SubscriptionPayment extends Model
{
    use Audited;

    protected $fillable = ['organization_id', 'amount', 'currency', 'paid_on', 'method', 'reference', 'notes', 'recorded_by', 'payment_intent_id', 'voided_at', 'voided_by', 'void_reason'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'paid_on' => 'date',
            'method' => SubscriptionPaymentMethod::class,
            'voided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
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

    /**
     * @param  Builder<self>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    public function auditType(): string
    {
        return __('Pago de suscripción');
    }

    public function auditLabel(): string
    {
        return $this->paid_on->format('d/m/Y');
    }

    /** Es de la plataforma: no pertenece a ningún condominio. */
    public function auditCondominiumId(): null
    {
        return null;
    }
}
