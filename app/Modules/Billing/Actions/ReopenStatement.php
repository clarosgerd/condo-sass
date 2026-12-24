<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\BankStatement;
use App\Modules\Billing\Models\Treasury;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * CO2b (CON-05): reabre la conciliación de un extracto cerrado, con el motivo. Si hay un extracto
 * posterior de la misma cuenta cerrado, primero se reabre ese: sus números dependen de este.
 */
final class ReopenStatement
{
    public function handle(BankStatement $statement, string $reason, ?int $userId = null): BankStatement
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('Contá por qué se reabre.')]);
        }

        return DB::transaction(function () use ($statement, $reason, $userId): BankStatement {
            Treasury::query()->lockForUpdate()->findOrFail($statement->treasury_id);
            $statement = BankStatement::query()->lockForUpdate()->findOrFail($statement->id);

            if (! $statement->isClosed()) {
                throw ValidationException::withMessages(['reason' => __('Este extracto no está cerrado.')]);
            }

            $later = BankStatement::query()->where('treasury_id', $statement->treasury_id)->whereKeyNot($statement->id)
                ->whereNotNull('closed_at')->where('period_to', '>', $statement->period_to->toDateString())->orderByDesc('period_to')->first();

            if ($later !== null) {
                throw ValidationException::withMessages(['reason' => __('Primero reabrí el extracto del :from al :to.', ['from' => $later->period_from->format('d/m/Y'), 'to' => $later->period_to->format('d/m/Y')])]);
            }

            $statement->forceFill([
                'closed_at' => null, 'closed_by' => null, 'reconciliation' => null,
                'reopened_at' => now(), 'reopened_by' => $userId, 'reopen_reason' => mb_substr(trim($reason), 0, 255),
            ])->save();

            return $statement;
        });
    }
}
