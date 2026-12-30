<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Modules\Billing\Database\Factories\AccountFactory;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ServiceType;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * E1 (BIL-01): cuenta de cobranza del condominio, por ejemplo EXPEN (expensas), EXTRA (cuotas
 * extraordinarias) o AGUA (consumo de agua). Clasifica tarifas, cargos y asientos del libro.
 *
 * @property int $id
 * @property int $condominium_id
 * @property string $code
 * @property string $name
 * @property AccountType $type
 * @property bool $is_system
 * @property bool $is_active
 * @property int $due_day día del mes en que vencen sus cargos (F2)
 * @property ServiceType|null $service_type SP5: el servicio que cobra (luz, agua, gas u otro); solo de ingreso
 * @property bool $is_ordinary PL2: cuenta de cuota ordinaria (las expensas); desde SP2 el cobro de la plataforma toma lo recaudado
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Account extends Model
{
    use Audited, BelongsToCondominium;

    /** @use HasFactory<AccountFactory> */
    use HasFactory;

    // condominium_id e is_system NO van en $fillable: el sistema decide cuáles son de sistema.
    protected $fillable = ['code', 'name', 'type', 'is_active', 'due_day', 'is_ordinary', 'service_type'];

    /** @var array<string, mixed> */
    protected $attributes = ['type' => 'income', 'is_system' => false, 'is_active' => true, 'due_day' => 10, 'is_ordinary' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => AccountType::class,
            'service_type' => ServiceType::class,
            'is_system' => 'boolean',
            'is_ordinary' => 'boolean',
            'is_active' => 'boolean',
            'due_day' => 'integer',
        ];
    }

    /**
     * E3: versiones de la tarifa, por mes desde el que valen.
     *
     * @return HasMany<AccountRate, $this>
     */
    public function rates(): HasMany
    {
        return $this->hasMany(AccountRate::class);
    }

    /**
     * @return HasMany<LedgerEntry, $this>
     */
    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    /**
     * @return HasMany<Charge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class);
    }

    /** Vencimiento de un cargo del período: el día de la cuenta, o el último del mes si es más corto. */
    public function dueDateFor(CarbonImmutable $period): CarbonImmutable
    {
        return $period->startOfMonth()->day(min($this->due_day, $period->daysInMonth));
    }

    /** Tiene tarifas o movimientos: ya no se borra, se desactiva. */
    public function isInUse(): bool
    {
        return $this->rates()->exists() || $this->ledgerEntries()->exists();
    }

    protected static function newFactory(): AccountFactory
    {
        return AccountFactory::new();
    }

    public function auditType(): string
    {
        return __('Cuenta');
    }

    public function auditLabel(): string
    {
        return $this->code;
    }
}
