<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * FO1 (FON-01): un fondo, una parte del saldo del condominio apartada para un fin (reserva,
 * mantenimiento mayor). No es una cuenta bancaria. Arranca en `starts_on` con su saldo inicial; lo
 * de antes no cuenta. No se borra: se desactiva con saldo cero.
 *
 * @property int $id
 * @property int $condominium_id
 * @property string $name
 * @property string|null $description
 * @property int|null $target
 * @property int $opening_balance
 * @property CarbonImmutable $starts_on
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, FundAccount> $accounts
 */
class Fund extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['name', 'description', 'target', 'opening_balance', 'starts_on', 'is_active'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'target' => 'integer',
            'opening_balance' => 'integer',
            'starts_on' => 'immutable_date',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Las cuentas que lo alimentan, también las que ya no (con `until`).
     *
     * @return HasMany<FundAccount, $this>
     */
    public function accounts(): HasMany
    {
        return $this->hasMany(FundAccount::class);
    }

    public function auditType(): string
    {
        return __('Fondo');
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
