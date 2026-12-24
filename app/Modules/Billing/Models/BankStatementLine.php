<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * CO1 (CON-01): un movimiento del extracto del banco. `amount` con signo: crédito (entra) positivo,
 * débito (sale) negativo. `status`: pending (por revisar), proposed (el sistema propone un
 * movimiento), matched (conciliada), registered (el movimiento se cargó desde la línea) o ignored
 * (no corresponde, con `note`).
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
 * @property string|null $note
 * @property int|null $resolved_by
 * @property CarbonImmutable|null $resolved_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read BankStatement $statement
 * @property-read Collection<int, BankStatementMatch> $matches
 */
class BankStatementLine extends Model
{
    use BelongsToCondominium;

    protected $fillable = ['treasury_id', 'bank_statement_id', 'row', 'posted_on', 'description', 'reference', 'amount', 'balance', 'fingerprint', 'occurrence', 'status', 'note', 'resolved_by', 'resolved_at'];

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
            'resolved_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<BankStatement, $this>
     */
    public function statement(): BelongsTo
    {
        return $this->belongsTo(BankStatement::class, 'bank_statement_id');
    }

    /**
     * @return HasMany<BankStatementMatch, $this>
     */
    public function matches(): HasMany
    {
        return $this->hasMany(BankStatementMatch::class, 'bank_statement_line_id');
    }
}
