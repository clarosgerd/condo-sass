<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\BankStatement;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Support\BankFees;
use App\Modules\Billing\Support\SystemAccounts;
use Illuminate\Validation\ValidationException;

/**
 * CO3 (CON-06, D-08): al importar un extracto, los débitos por revisar que la regla de la cuenta
 * reconoce como gastos del banco (comisiones, ITF, mantenimiento) se registran solos como egreso, con
 * la fecha, el monto y la referencia de la línea. Corre después de las propuestas: si el gasto ya estaba
 * cargado, queda propuesto y no se duplica. Si un egreso no se puede cargar (el mes tiene la rendición
 * cerrada, la cuenta elegida se desactivó), la línea queda por revisar. Devuelve cuántas registró.
 */
final class RegisterBankFees
{
    public function __construct(
        private readonly RegisterFromStatementLine $register,
        private readonly EnsureSystemAccounts $accounts,
    ) {}

    public function handle(BankStatement $statement, ?int $userId = null): int
    {
        $treasury = Treasury::query()->findOrFail($statement->treasury_id);
        $words = BankFees::words($treasury);

        if ($words === []) {
            return 0;
        }

        $lines = $statement->lines()->where('status', 'pending')->where('amount', '<', 0)->orderBy('posted_on')->orderBy('row')->get()
            ->filter(fn ($line): bool => BankFees::matches($line->description, $words));

        if ($lines->isEmpty()) {
            return 0;
        }

        $accountId = $treasury->bank_fee_account_id ?? $this->accounts->onDemand(SystemAccounts::BANK_FEES)->id;
        $registered = 0;

        foreach ($lines as $line) {
            try {
                $this->register->handle($line, ['kind' => 'expense', 'account_id' => $accountId], $userId)
                    ->forceFill(['note' => __('Gasto bancario: se cargó solo al importar.')])->save();
                $registered++;
            } catch (ValidationException) {
                // Queda por revisar, para que la administración vea por qué.
            }
        }

        return $registered;
    }
}
