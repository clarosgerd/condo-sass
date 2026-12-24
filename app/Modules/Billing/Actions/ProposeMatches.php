<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\BankStatement;
use App\Modules\Billing\Models\BankStatementLine;
use App\Modules\Billing\Models\BankStatementMatch;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Support\StatementMatches;
use App\Modules\Billing\Support\StatementMovements;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * CO2 (CON-02): para cada línea por revisar del extracto, el movimiento de la cuenta que calza: sin
 * cruzar, con el mismo monto y sentido y hasta 3 días antes o después. Si hay varios, gana el de la
 * misma referencia; si igual queda más de uno, no se propone nada y elige la administración. Un
 * movimiento se propone a una sola línea. Devuelve cuántas propuso.
 *
 * CO3 (CON-07, D-09): el banco acredita juntos los pagos por QR de un día. Un crédito que no calza
 * con un solo movimiento se propone con los abonos por QR sin conciliar de un mismo día (el de la
 * línea o hasta 3 días antes) si son dos o más y suman justo su monto. Si calzan dos días, no se
 * propone.
 *
 * @phpstan-import-type Movement from StatementMovements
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
            $grouped = [];

            foreach ($lines as $line) {
                $candidates = array_values(array_filter($free, fn (array $movement): bool => ! isset($taken[StatementMovements::key($movement['type'], $movement['id'])])
                    && $movement['amount'] === $line->amount
                    && abs($line->posted_on->diffInDays($movement['date'], false)) <= self::DAYS));

                if (count($candidates) > 1 && $line->reference !== null) {
                    $reference = StatementMatches::normalize($line->reference);
                    $candidates = array_values(array_filter($candidates, fn (array $movement): bool => $reference !== '' && StatementMatches::normalize($movement['reference']) === $reference));
                }

                if (count($candidates) !== 1) {
                    if ($line->amount > 0) {
                        $grouped[] = $line;
                    }

                    continue;
                }

                [$movement] = $candidates;
                $taken[StatementMovements::key($movement['type'], $movement['id'])] = true;
                $this->propose($line, $treasury, [$movement]);
                $proposed++;
            }

            return $proposed + $this->proposeQrDays($grouped, $treasury, $free, $taken);
        });
    }

    /**
     * @param  list<BankStatementLine>  $lines  créditos que no calzaron con un solo movimiento
     * @param  list<Movement>  $free
     * @param  array<string, true>  $taken
     */
    private function proposeQrDays(array $lines, Treasury $treasury, array $free, array &$taken): int
    {
        $ids = array_column(array_filter($free, fn (array $movement): bool => $movement['type'] === 'payment'), 'id');

        if ($lines === [] || $ids === []) {
            return 0;
        }

        $qr = array_flip(Payment::query()->whereIn('id', $ids)->where('method', PaymentMethod::Qr)->pluck('id')->all());
        $proposed = 0;

        foreach ($lines as $line) {
            /** @var array<string, list<Movement>> $days */
            $days = [];

            foreach ($free as $movement) {
                $before = (int) CarbonImmutable::parse($movement['date'])->diffInDays($line->posted_on, false);

                if ($movement['type'] === 'payment' && isset($qr[$movement['id']]) && $before >= 0 && $before <= self::DAYS
                    && ! isset($taken[StatementMovements::key('payment', $movement['id'])])) {
                    $days[$movement['date']][] = $movement;
                }
            }

            $fits = array_values(array_filter($days, fn (array $day): bool => count($day) > 1 && array_sum(array_column($day, 'amount')) === $line->amount));

            if (count($fits) !== 1) {
                continue;
            }

            foreach ($fits[0] as $movement) {
                $taken[StatementMovements::key('payment', $movement['id'])] = true;
            }

            $this->propose($line, $treasury, $fits[0]);
            $proposed++;
        }

        return $proposed;
    }

    /**
     * @param  list<array{type: string, id: int, amount: int}>  $movements
     */
    private function propose(BankStatementLine $line, Treasury $treasury, array $movements): void
    {
        foreach ($movements as $movement) {
            BankStatementMatch::query()->create([
                'treasury_id' => $treasury->id, 'bank_statement_line_id' => $line->id, 'movement_type' => $movement['type'],
                'movement_id' => $movement['id'], 'amount' => $movement['amount'],
            ]);
        }

        $line->forceFill(['status' => 'proposed'])->save();
    }
}
