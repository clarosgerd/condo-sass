<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Models\User;
use App\Shared\Audit\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * J4: lo que la plataforma le cobra a una administradora por un mes. Guarda el plan y las viviendas
 * facturables de ese momento: cambiar el plan después no cambia lo cobrado.
 *
 * @property int $id
 * @property int $organization_id
 * @property Carbon $period
 * @property string|null $plan_name
 * @property int $billable_units
 * @property int $amount
 * @property string $currency
 * @property Carbon $due_date
 * @property string|null $notes
 * @property int|null $created_by
 * @property Carbon|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Organization $organization
 */
final class SubscriptionCharge extends Model
{
    use Audited;

    protected $fillable = ['organization_id', 'period', 'plan_name', 'billable_units', 'amount', 'currency', 'due_date', 'notes', 'created_by', 'voided_at', 'voided_by', 'void_reason'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period' => 'date',
            'billable_units' => 'integer',
            'amount' => 'integer',
            'due_date' => 'date',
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
        return __('Cobro de suscripción');
    }

    public function auditLabel(): string
    {
        return $this->period->format('m/Y');
    }

    /** Es de la plataforma: no pertenece a ningún condominio. */
    public function auditCondominiumId(): null
    {
        return null;
    }
}
