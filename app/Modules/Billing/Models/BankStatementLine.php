<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * CO1 (CON-01): un movimiento del extracto del banco. `amount` con signo: crédito (entra) positivo,
 * débito (sale) negativo. `status` es para el cruce (CO2): por ahora, por revisar.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $treasury_id
 * @property int $bank_statement_id
 * @property int $row
 * @property CarbonImmutable $posted_on
 * @property string $description
 * @property string|null $reference
 * @property int $amount
 * @property int|null $balance
 * @property string $fingerprint
 * @property int $occurrence
 * @property string $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read BankStatement $statement
 */
class BankStatementLine extends Model
{
    use BelongsToCondominium;

    protected $fillable = ['treasury_id', 'bank_statement_id', 'row', 'posted_on', 'description', 'reference', 'amount', 'balance', 'fingerprint', 'occurrence', 'status'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'row' => 'integer',
            'posted_on' => 'immutable_date',
            'amount' => 'integer',
            'balance' => 'integer',
            'occurrence' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<BankStatement, $this>
     */
    public function statement(): BelongsTo
    {
        return $this->belongsTo(BankStatement::class, 'bank_statement_id');
    }
}
