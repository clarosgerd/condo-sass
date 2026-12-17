<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Modules\Billing\Database\Factories\AccountFactory;
use App\Modules\Billing\Enums\AccountType;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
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
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Account extends Model
{
    use Audited, BelongsToCondominium;

    /** @use HasFactory<AccountFactory> */
    use HasFactory;

    // condominium_id e is_system NO van en $fillable: el sistema decide cuáles son de sistema.
    protected $fillable = ['code', 'name', 'type', 'is_active'];

    /** @var array<string, mixed> */
    protected $attributes = ['type' => 'income', 'is_system' => false, 'is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => AccountType::class,
            'is_system' => 'boolean',
            'is_active' => 'boolean',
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
