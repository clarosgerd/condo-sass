<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\BankStatement;
use App\Modules\Billing\Models\BankStatementLine;
use App\Modules\Billing\Models\BankStatementMatch;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Support\StatementMatches;
use App\Modules\Billing\Support\StatementMovements;
use Illuminate\Support\Facades\DB;

/**
 * CO2 (CON-02): para cada línea por revisar del extracto, el movimiento de la cuenta que calza: sin
 * cruzar, con el mismo monto y sentido y hasta 3 días antes o después. Si hay varios, gana el de la
 * misma referencia; si igual queda más de uno, no se propone nada y elige la administración. Un
 * movimiento se propone a una sola línea. Devuelve cuántas propuso.
 */
final class ProposeMatches
{
    public const int DAYS = 3;

    public function handle(BankStatement $statement): int
    {
        return DB::transaction(function () use ($statement): int {
            $treasury = Treasury::query()->lockForUpdate()->findOrFail($statement->treasury_id);
            StatementMatches::assertEditable($statement->id);
            $lines = $statement->lines()->where('status', 'pending')->orderBy('posted_on')->orderBy('row')->get();

            if ($lines->isEmpty()) {
                return 0;
            }

            $from = $lines->min('posted_on')->subDays(self::DAYS);
            $to = $lines->max('posted_on')->addDays(self::DAYS);
            $free = array_values(array_filter(StatementMovements::between($treasury, $from, $to), fn (array $movement): bool => $movement['line_id'] === null));
            $taken = [];
            $proposed = 0;

            foreach ($lines as $line) {
                $candidates = array_values(array_filter($free, fn (array $movement): bool => ! isset($taken[StatementMovements::key($movement['type'], $movement['id'])])
                    && $movement['amount'] === $line->amount
                    && abs($line->posted_on->diffInDays($movement['date'], false)) <= self::DAYS));

                if (count($candidates) > 1 && $line->reference !== null) {
                    $reference = StatementMatches::normalize($line->reference);
                    $candidates = array_values(array_filter($candidates, fn (array $movement): bool => $reference !== '' && StatementMatches::normalize($movement['reference']) === $reference));
                }

                if (count($candidates) !== 1) {
                    continue;
                }

                [$movement] = $candidates;
                $taken[StatementMovements::key($movement['type'], $movement['id'])] = true;
                $this->propose($line, $treasury, $movement['type'], $movement['id'], $movement['amount']);
                $proposed++;
            }

            return $proposed;
        });
    }

    private function propose(BankStatementLine $line, Treasury $treasury, string $type, int $id, int $amount): void
    {
        BankStatementMatch::query()->create([
            'treasury_id' => $treasury->id, 'bank_statement_line_id' => $line->id, 'movement_type' => $type, 'movement_id' => $id, 'amount' => $amount,
        ]);
        $line->forceFill(['status' => 'proposed'])->save();
    }
}
