<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Models\User;
use App\Modules\Tenancy\Support\UsageRate;
use App\Shared\Audit\Audited;
use App\Shared\Money\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
 * @property-read Collection<int, SubscriptionChargeLine> $lines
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
     * PL2: el detalle del cobro (plan y uso por condominio). Los cobros anteriores y los cargados a
     * mano no tienen.
     *
     * @return HasMany<SubscriptionChargeLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SubscriptionChargeLine::class)->orderBy('id');
    }

    /**
     * PL2: el detalle para mostrar. Sin líneas guardadas, una sola con el plan y el monto.
     *
     * @return list<array{description: string, detail: string|null, amount: string}>
     */
    public function presentLines(): array
    {
        if ($this->lines->isEmpty()) {
            return [[
                'description' => $this->plan_name === null ? __('Cobro del mes') : __('Plan :name', ['name' => $this->plan_name]),
                'detail' => null,
                'amount' => Money::format($this->amount, $this->currency),
            ]];
        }

        return array_values($this->lines->map(fn (SubscriptionChargeLine $line): array => [
            'description' => $line->description,
            'detail' => match ($line->kind) {
                SubscriptionChargeLine::USAGE => trans_choice(':rate de :base recaudado por :count vivienda|:rate de :base recaudado por :count viviendas', (int) $line->units, [
                    'count' => $line->units,
                    'rate' => UsageRate::label((int) $line->rate),
                    'base' => Money::format((int) $line->base, $this->currency),
                ]),
                SubscriptionChargeLine::UNITS => trans_choice(':count vivienda × :price|:count viviendas × :price', (int) $line->units, [
                    'count' => $line->units,
                    'price' => Money::format((int) $line->base, $this->currency),
                ]),
                default => null,
            },
            'amount' => Money::format($line->amount, $this->currency),
        ])->all());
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
