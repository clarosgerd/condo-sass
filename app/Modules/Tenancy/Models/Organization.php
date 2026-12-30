<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Modules\Tenancy\Database\Factories\OrganizationFactory;
use App\Modules\Tenancy\Enums\OrganizationStatus;
use App\Shared\Audit\Audited;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * La administradora: el cliente del SaaS. Agrupa condominios y no pertenece a ninguno, por eso no
 * usa el scope de condominio.
 *
 * @property int $id
 * @property string $name
 * @property string $country
 * @property int|null $plan_id
 * @property-read Plan|null $plan
 * @property OrganizationStatus $status
 * @property string|null $contact_email
 * @property string|null $phone
 * @property string|null $tax_id
 * @property CarbonImmutable|null $requested_at
 * @property CarbonImmutable|null $rejected_at
 * @property int|null $rejected_by
 * @property string|null $reject_reason
 * @property int|null $next_plan_id
 * @property-read Plan|null $nextPlan
 * @property CarbonImmutable|null $next_plan_from
 * @property int|null $usage_rate PL2: porcentaje propio del cobro por uso; null toma el del plan
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use Audited, HasFactory;

    /** El estado no es asignable en masa: cambia con SuspendOrganization, ActivateOrganization o RejectOrganization. */
    protected $fillable = ['name', 'country', 'plan_id', 'contact_email', 'phone', 'tax_id', 'usage_rate'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'active', 'country' => 'BO'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => OrganizationStatus::class, 'requested_at' => 'immutable_datetime', 'rejected_at' => 'immutable_datetime', 'next_plan_from' => 'immutable_date', 'usage_rate' => 'integer'];
    }

    /**
     * X6: el plan al que pasa desde `next_plan_from`.
     *
     * @return BelongsTo<Plan, $this>
     */
    public function nextPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'next_plan_id');
    }

    /**
     * X6: el plan que rige en un mes: el programado, si ya empezó.
     */
    public function planFor(CarbonImmutable $period): ?Plan
    {
        return $this->next_plan_from !== null && $this->next_plan_from->lte($period) ? $this->nextPlan : $this->plan;
    }

    /**
     * J4: lo que la plataforma le cobró.
     *
     * @return HasMany<SubscriptionCharge, $this>
     */
    public function subscriptionCharges(): HasMany
    {
        return $this->hasMany(SubscriptionCharge::class);
    }

    /**
     * J4: lo que le pagó a la plataforma.
     *
     * @return HasMany<SubscriptionPayment, $this>
     */
    public function subscriptionPayments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    /**
     * X3: los comprobantes de transferencias que avisó.
     *
     * @return HasMany<SubscriptionReceipt, $this>
     */
    public function subscriptionReceipts(): HasMany
    {
        return $this->hasMany(SubscriptionReceipt::class);
    }

    /**
     * Para las rutas `{organization}/comprobantes/{receipt}`.
     *
     * @return HasMany<SubscriptionReceipt, $this>
     */
    public function receipts(): HasMany
    {
        return $this->subscriptionReceipts();
    }

    /**
     * X1: quiénes responden por ella ante la plataforma.
     *
     * @return HasMany<OrganizationManager, $this>
     */
    public function managers(): HasMany
    {
        return $this->hasMany(OrganizationManager::class);
    }

    /**
     * @return HasMany<Condominium, $this>
     */
    public function condominiums(): HasMany
    {
        return $this->hasMany(Condominium::class);
    }

    /**
     * D8: el plan contratado (puede no tener).
     *
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function isActive(): bool
    {
        return $this->status === OrganizationStatus::Active;
    }

    protected static function newFactory(): OrganizationFactory
    {
        return OrganizationFactory::new();
    }

    public function auditType(): string
    {
        return __('Administradora');
    }

    public function auditLabel(): string
    {
        return $this->name;
    }

    /** Es de la plataforma: no pertenece a ningún condominio. */
    public function auditCondominiumId(): ?int
    {
        return null;
    }
}
