<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\BankStatement;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Support\StatementReconciliation;
use App\Shared\Money\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * CO2b (CON-05): cierra la conciliación de un extracto cuando cuadra: la cuenta tiene saldo inicial,
 * no quedan líneas por revisar hasta su última fecha y la diferencia es cero. Guarda los números del
 * cierre. Cerrado, lo cruzado no se toca sin reabrirlo.
 */
final class CloseStatement
{
    public function handle(BankStatement $statement, ?int $userId = null): BankStatement
    {
        return DB::transaction(function () use ($statement, $userId): BankStatement {
            Treasury::query()->lockForUpdate()->findOrFail($statement->treasury_id);
            $statement = BankStatement::query()->lockForUpdate()->findOrFail($statement->id);

            if ($statement->isClosed()) {
                throw ValidationException::withMessages(['statement' => __('Este extracto ya está cerrado.')]);
            }

            $result = StatementReconciliation::for($statement);

            if ($result['system'] === null) {
                throw ValidationException::withMessages(['statement' => __('Cargá el saldo inicial de la cuenta en Cajas para poder conciliar.')]);
            }

            if ($result['unresolved'] > 0) {
                throw ValidationException::withMessages(['statement' => trans_choice('{1} Queda una línea por revisar hasta el :date.|[2,*] Quedan :count líneas por revisar hasta el :date.', $result['unresolved'], ['count' => $result['unresolved'], 'date' => $statement->period_to->format('d/m/Y')])]);
            }

            if ($result['difference'] !== 0) {
                throw ValidationException::withMessages(['statement' => __('No cuadra: hay una diferencia de :amount.', ['amount' => Money::format((int) $result['difference'])])]);
            }

            $statement->forceFill(['closed_at' => now(), 'closed_by' => $userId, 'reconciliation' => $result])->save();

            return $statement;
        });
    }
}
