<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * PR1: lo presupuestado de una cuenta en un mes (centavos, mayor que cero; sin fila, cero). Los
 * cambios se ven en las versiones del presupuesto, no en la auditoría.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $budget_id
 * @property int $account_id
 * @property int $month 1 a 12
 * @property int $amount
 * @property-read Budget $budget
 * @property-read Account $account
 */
class BudgetLine extends Model
{
    use BelongsToCondominium;

    public $timestamps = false;

    protected $fillable = ['budget_id', 'account_id', 'month', 'amount'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['month' => 'integer', 'amount' => 'integer'];
    }

    /**
     * @return BelongsTo<Budget, $this>
     */
    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
