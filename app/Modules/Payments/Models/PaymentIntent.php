<?php

declare(strict_types=1);

namespace App\Modules\Payments\Models;

use App\Models\User;
use App\Modules\Payments\Enums\IntentStatus;
use App\Modules\Payments\Enums\Resolution;
use App\Modules\Payments\Enums\ReviewReason;
use App\Modules\Payments\Models\Concerns\HasPaymentOwner;
use App\Shared\Tenancy\CondominiumScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * V1: un cobro por QR. `purpose` y `subject` dicen qué se paga, en los términos del módulo que lo
 * pidió: este no los interpreta.
 *
 * @property int $id
 * @property int|null $condominium_id
 * @property bool $is_platform
 * @property int $account_id
 * @property string $reference
 * @property string|null $provider_id
 * @property string $purpose
 * @property array<string, mixed> $subject
 * @property string $description
 * @property int $amount
 * @property string $currency
 * @property IntentStatus $status
 * @property ReviewReason|null $review_reason
 * @property string|null $qr_image
 * @property CarbonImmutable $expires_at
 * @property int|null $paid_amount
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $checked_at
 * @property int|null $created_by
 * @property Resolution|null $resolution
 * @property int|null $resolved_by
 * @property CarbonImmutable|null $resolved_at
 * @property string|null $resolution_note
 * @property CarbonImmutable|null $refunded_on
 * @property string|null $refund_reference
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PaymentAccount $account
 * @property-read User|null $creator
 * @property-read User|null $resolver
 */
class PaymentIntent extends Model
{
    use HasPaymentOwner;

    protected $fillable = ['purpose', 'subject', 'description', 'amount', 'currency', 'expires_at', 'created_by'];

    protected function casts(): array
    {
        return [
            'is_platform' => 'boolean',
            'subject' => 'array',
            'amount' => 'integer',
            'status' => IntentStatus::class,
            'review_reason' => ReviewReason::class,
            'expires_at' => 'immutable_datetime',
            'paid_amount' => 'integer',
            'paid_at' => 'immutable_datetime',
            'checked_at' => 'immutable_datetime',
            'resolution' => Resolution::class,
            'resolved_at' => 'immutable_datetime',
            'refunded_on' => 'immutable_date',
        ];
    }

    /** W2: entró un pago que no se registró solo y nadie decidió todavía. */
    public function needsReview(): bool
    {
        return $this->status === IntentStatus::Mismatch && $this->resolution === null;
    }

    /** El estado para mostrar: si ya se resolvió, en qué quedó. */
    public function displayLabel(): string
    {
        return $this->resolution?->label() ?? $this->status->label();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /**
     * Sin el filtro por condominio: la base ya exige que la cuenta sea del mismo dueño.
     *
     * @return BelongsTo<PaymentAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(PaymentAccount::class, 'account_id')->withoutGlobalScope(CondominiumScope::class);
    }
}
