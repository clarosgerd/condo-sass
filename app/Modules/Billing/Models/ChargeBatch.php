<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Models\User;
use App\Modules\Billing\Enums\RateMethod;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * F2 (BIL-03): una corrida de "generar cargos" para una cuenta y un período. Repetirla para el mismo
 * período crea otro lote con las viviendas que faltaban (las que ya tenían cargo se saltean).
 *
 * No usa Audited: lo que se audita es cada cargo que crea.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $account_id
 * @property CarbonImmutable $period primer día del mes
 * @property int $charges_count
 * @property int $total centavos
 * @property int|null $generated_by
 * @property string|null $concept PL1: solo en las emisiones extraordinarias
 * @property CarbonImmutable|null $due_date PL1
 * @property RateMethod|null $method PL1: fijo por vivienda o total por alícuota
 * @property int|null $amount PL1: centavos (por vivienda, o el total a repartir)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Account $account
 * @property-read User|null $generator
 */
class ChargeBatch extends Model
{
    use BelongsToCondominium;

    protected $fillable = ['account_id', 'period', 'charges_count', 'total', 'generated_by', 'concept', 'due_date', 'method', 'amount'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period' => 'immutable_date',
            'charges_count' => 'integer',
            'total' => 'integer',
            'due_date' => 'immutable_date',
            'method' => RateMethod::class,
            'amount' => 'integer',
        ];
    }

    /** PL1: salió de "Emitir cuota extraordinaria". */
    public function isExtraordinary(): bool
    {
        return $this->concept !== null;
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * @return HasMany<Charge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }
}
