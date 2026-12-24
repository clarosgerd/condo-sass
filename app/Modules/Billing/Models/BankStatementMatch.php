<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * CO2 (CON-02 … CON-04): un movimiento del sistema que explica (o se propone que explique) una
 * línea del extracto. `amount` con signo, visto desde la cuenta: lo que entra positivo.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $treasury_id
 * @property int $bank_statement_line_id
 * @property string $movement_type
 * @property int $movement_id
 * @property int $amount
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read BankStatementLine $line
 */
class BankStatementMatch extends Model
{
    use BelongsToCondominium;

    protected $fillable = ['treasury_id', 'bank_statement_line_id', 'movement_type', 'movement_id', 'amount', 'created_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['movement_id' => 'integer', 'amount' => 'integer'];
    }

    /**
     * @return BelongsTo<BankStatementLine, $this>
     */
    public function line(): BelongsTo
    {
        return $this->belongsTo(BankStatementLine::class, 'bank_statement_line_id');
    }
}
