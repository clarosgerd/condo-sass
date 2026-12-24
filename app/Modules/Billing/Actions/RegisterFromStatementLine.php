<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\BankStatementLine;
use App\Modules\Billing\Models\BankStatementMatch;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Support\StatementMatches;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * CO2 (CON-04): una línea que no está en el sistema se carga desde el extracto, con su fecha, monto
 * y referencia, en esta cuenta: un débito como egreso (una comisión del banco), un crédito como
 * abono de una vivienda, o cualquiera de los dos como traspaso con otra caja. La línea queda
 * registrada y unida al movimiento nuevo. Las reglas de cada movimiento (mes cerrado, cuenta
 * activa) son las de siempre.
 */
final class RegisterFromStatementLine
{
    public function __construct(
        private readonly RegisterExpense $expense,
        private readonly RegisterPayment $payment,
        private readonly RegisterTreasuryTransfer $transfer,
    ) {}

    /**
     * @param  array{kind: string, account_id?: int|null, supplier_id?: int|null, description?: string|null, unit_id?: int|null, treasury_id?: int|null}  $data
     */
    public function handle(BankStatementLine $line, array $data, ?int $userId = null): BankStatementLine
    {
        return DB::transaction(function () use ($line, $data, $userId): BankStatementLine {
            $treasury = Treasury::query()->lockForUpdate()->findOrFail($line->treasury_id);
            $line = BankStatementLine::query()->lockForUpdate()->findOrFail($line->id);
            StatementMatches::assertStatus($line, StatementMatches::OPEN);
            StatementMatches::assertEditable($line->bank_statement_id);
            $amount = abs($line->amount);
            $reference = $line->reference === null ? null : mb_substr($line->reference, 0, 100);

            [$type, $id] = match ($data['kind']) {
                'expense' => $line->amount < 0
                    ? ['expense', $this->expense->handle([
                        'account_id' => (int) ($data['account_id'] ?? 0),
                        'supplier_id' => $data['supplier_id'] ?? null,
                        'spent_on' => $line->posted_on,
                        'description' => mb_substr(trim((string) ($data['description'] ?? '')) ?: $line->description, 0, 255),
                        'amount' => $amount,
                        'method' => ExpenseMethod::Transfer,
                        'reference' => $reference,
                        'treasury_id' => $treasury->id,
                    ], $userId)->id]
                    : throw ValidationException::withMessages(['kind' => __('Un egreso es plata que sale: esta línea es un crédito.')]),
                'payment' => $line->amount > 0
                    ? ['payment', $this->payment->handle([
                        'unit_id' => (int) ($data['unit_id'] ?? 0),
                        'method' => PaymentMethod::Transfer,
                        'amount' => $amount,
                        'paid_on' => $line->posted_on,
                        'reference' => $reference,
                        'treasury_id' => $treasury->id,
                    ], $userId)->id]
                    : throw ValidationException::withMessages(['kind' => __('Un abono es plata que entra: esta línea es un débito.')]),
                'transfer' => ['transfer', $this->transfer->handle([
                    // Un crédito entra a esta cuenta desde la otra caja; un débito sale hacia ella.
                    'from_treasury_id' => $line->amount > 0 ? (int) ($data['treasury_id'] ?? 0) : $treasury->id,
                    'to_treasury_id' => $line->amount > 0 ? $treasury->id : (int) ($data['treasury_id'] ?? 0),
                    'amount' => $amount,
                    'transferred_on' => $line->posted_on,
                    'reference' => $reference,
                ], $userId)->id],
                default => throw ValidationException::withMessages(['kind' => __('Elegí qué registrar.')]),
            };

            $line->matches()->delete();
            BankStatementMatch::query()->create([
                'treasury_id' => $treasury->id, 'bank_statement_line_id' => $line->id, 'movement_type' => $type,
                'movement_id' => $id, 'amount' => $line->amount, 'created_by' => $userId,
            ]);
            $line->forceFill(['status' => 'registered', 'note' => null, 'resolved_by' => $userId, 'resolved_at' => now()])->save();

            return $line;
        });
    }
}
