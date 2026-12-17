<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * H1: ajustes de cobranza del condominio activo (una fila por condominio, o ninguna: valen los de
 * por defecto).
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $delinquency_tolerance_months meses vencidos que se aceptan antes de EN MORA
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class BillingSettings extends Model
{
    use Audited, BelongsToCondominium;

    /** En la referencia, una vivienda con un mes vencido sigue VIGENTE. */
    public const int DEFAULT_TOLERANCE_MONTHS = 1;

    public const int MAX_TOLERANCE_MONTHS = 12;

    protected $fillable = ['delinquency_tolerance_months'];

    /** @var array<string, int> */
    protected $attributes = ['delinquency_tolerance_months' => self::DEFAULT_TOLERANCE_MONTHS];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['delinquency_tolerance_months' => 'integer'];
    }

    /** Los del condominio activo; si nunca se guardaron, los de por defecto (sin guardar). */
    public static function current(): self
    {
        return self::query()->firstOrNew();
    }

    public function auditType(): string
    {
        return __('Ajustes de cobranza');
    }

    public function auditLabel(): string
    {
        return __('Tolerancia de mora: :months meses', ['months' => $this->delinquency_tolerance_months]);
    }
}
