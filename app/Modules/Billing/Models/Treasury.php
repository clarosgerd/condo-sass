<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Modules\Billing\Enums\TreasuryKind;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * CJ1 (CAJ-01 … CAJ-04): una caja del condominio, donde está la plata. La de efectivo la crea el
 * sistema; la cuenta de cobro sigue a la cuenta bancaria que ven los residentes (`bank_account_id`);
 * las demás cuentas las agrega la administración. No se borran: se desactivan con saldo cero.
 *
 * @property int $id
 * @property int $condominium_id
 * @property TreasuryKind $kind
 * @property string $name
 * @property int|null $bank_account_id
 * @property int $opening_balance
 * @property CarbonImmutable|null $opening_on
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read BankAccount|null $bankAccount
 */
class Treasury extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['kind', 'name', 'bank_account_id', 'opening_balance', 'opening_on', 'is_active'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => TreasuryKind::class,
            'opening_balance' => 'integer',
            'opening_on' => 'immutable_date',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<BankAccount, $this>
     */
    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    /** La cuenta de cobro: la que ven los residentes para pagar. */
    public function isCollection(): bool
    {
        return $this->bank_account_id !== null;
    }

    public function auditType(): string
    {
        return __('Caja');
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
