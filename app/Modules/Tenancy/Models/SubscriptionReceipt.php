<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Models\User;
use App\Modules\Tenancy\Enums\ReceiptStatus;
use App\Shared\Audit\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * X3: una transferencia que la administradora avisa con su comprobante. Hasta que el superadmin la
 * aprueba no es un pago.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $amount
 * @property string $currency
 * @property Carbon $paid_on
 * @property string|null $reference
 * @property string $receipt_path
 * @property string $receipt_name
 * @property int|null $submitted_by
 * @property ReceiptStatus $status
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $reject_reason
 * @property int|null $subscription_payment_id
 * @property Carbon|null $created_at
 * @property-read User|null $submitter
 */
final class SubscriptionReceipt extends Model
{
    use Audited;

    protected $fillable = ['organization_id', 'amount', 'currency', 'paid_on', 'reference', 'receipt_path', 'receipt_name', 'submitted_by'];

    /** @var list<string> */
    protected array $auditExcept = ['receipt_path'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => 'integer', 'paid_on' => 'date', 'status' => ReceiptStatus::class, 'reviewed_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function auditType(): string
    {
        return __('Comprobante de pago del plan');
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
