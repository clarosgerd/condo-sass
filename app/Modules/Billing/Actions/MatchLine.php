<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\BankStatementLine;
use App\Modules\Billing\Models\BankStatementMatch;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Support\StatementMatches;
use App\Modules\Billing\Support\StatementMovements;
use App\Shared\Money\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * CO2 (CON-02, CON-03): une una línea por revisar (o propuesta) con uno o varios movimientos de la
 * misma cuenta que suman su monto y no explican otra línea. Confirmar una propuesta es unirla con
 * su movimiento.
 */
final class MatchLine
{
    /**
     * @param  list<array{type: string, id: int}>  $movements
     */
    public function handle(BankStatementLine $line, array $movements, ?int $userId = null): BankStatementLine
    {
        return DB::transaction(function () use ($line, $movements, $userId): BankStatementLine {
            $treasury = Treasury::query()->lockForUpdate()->findOrFail($line->treasury_id);
            $line = BankStatementLine::query()->lockForUpdate()->findOrFail($line->id);
            StatementMatches::assertStatus($line, StatementMatches::OPEN);
            StatementMatches::assertEditable($line->bank_statement_id);

            if ($movements === []) {
                throw ValidationException::withMessages(['movements' => __('Elegí al menos un movimiento.')]);
            }

            $found = [];

            foreach ($movements as $wanted) {
                $key = StatementMovements::key($wanted['type'], $wanted['id']);
                $movement = StatementMovements::find($treasury, $wanted['type'], $wanted['id']);

                if ($movement === null || isset($found[$key])) {
                    throw ValidationException::withMessages(['movements' => __('Uno de los movimientos ya no está en esta cuenta: recargá la página.')]);
                }

                if ($movement['line_id'] !== null && $movement['line_id'] !== $line->id) {
                    throw ValidationException::withMessages(['movements' => __(':movement ya está cruzado con otra línea.', ['movement' => $movement['label']])]);
                }

                $found[$key] = $movement;
            }

            $sum = array_sum(array_column($found, 'amount'));

            if ($sum !== $line->amount) {
                throw ValidationException::withMessages(['movements' => __('Los movimientos suman :sum y la línea es de :amount.', ['sum' => Money::format($sum), 'amount' => Money::format($line->amount)])]);
            }

            $line->matches()->delete();

            foreach ($found as $movement) {
                BankStatementMatch::query()->create([
                    'treasury_id' => $treasury->id, 'bank_statement_line_id' => $line->id, 'movement_type' => $movement['type'],
                    'movement_id' => $movement['id'], 'amount' => $movement['amount'], 'created_by' => $userId,
                ]);
            }

            $line->forceFill(['status' => 'matched', 'note' => null, 'resolved_by' => $userId, 'resolved_at' => now()])->save();

            return $line;
        });
    }
}
