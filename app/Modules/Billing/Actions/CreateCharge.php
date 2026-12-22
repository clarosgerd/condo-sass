<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\LedgerDirection;
use App\Modules\Billing\Enums\LedgerSource;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * F3 (BIL-04): cargo individual a una vivienda, fuera de la generación por período: una multa, un
 * cargo especial. No tiene lote, así que no choca con el cargo periódico de la misma cuenta y mes.
 * Su débito se asienta en el libro en el momento de crearlo.
 */
final class CreateCharge
{
    public function __construct(
        private readonly ListBillableUnits $units,
        private readonly PostLedgerEntry $ledger,
        private readonly ApplyUnitCredit $credit,
    ) {}

    /**
     * @param  array{unit_id: int, concept: string, amount: int, period: CarbonImmutable, due_date: CarbonImmutable}  $data
     */
    public function handle(Account $account, array $data): Charge
    {
        if ($data['amount'] <= 0) {
            throw new InvalidArgumentException('El monto de un cargo tiene que ser positivo.');
        }

        // RP2: también las en custodia (la garantía de una reserva).
        if (! $account->is_active || ! $account->type->chargeable()) {
            throw ValidationException::withMessages(['account_id' => __('Solo se cargan cuentas de ingreso activas.')]);
        }

        $billable = array_column($this->units->handle(), 'id');

        if (! in_array($data['unit_id'], $billable, true)) {
            throw ValidationException::withMessages(['unit_id' => __('La unidad no recibe cargos en este condominio.')]);
        }

        return DB::transaction(function () use ($account, $data): Charge {
            $charge = Charge::query()->create([
                'unit_id' => $data['unit_id'],
                'account_id' => $account->id,
                'period' => $data['period']->startOfMonth()->toDateString(),
                'concept' => $data['concept'],
                'amount' => $data['amount'],
                'due_date' => $data['due_date']->toDateString(),
            ]);

            $this->ledger->handle($data['unit_id'], $account, LedgerDirection::Debit, $data['amount'], LedgerSource::Charge, $charge->id, description: $data['concept']);
            // G1: lo que la vivienda tenía a favor cubre el cargo nuevo.
            $this->credit->handle($data['unit_id']);

            return $charge->refresh();
        });
    }
}
