<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Enums\LedgerDirection;
use App\Modules\Billing\Enums\LedgerSource;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\LedgerEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * F3 (BIL-04): anula un cargo. El cargo no se borra: queda visible como anulado, con fecha, quién y
 * motivo, y su débito se revierte con un contra-asiento (el saldo de la vivienda baja en lo mismo).
 *
 * Solo se anulan cargos pendientes: uno con abonos (parcial o pagado) necesita primero el reintegro
 * (G4). Un cargo periódico anulado se puede volver a generar (el índice único ignora los anulados).
 */
final class VoidCharge
{
    public function __construct(private readonly ReverseLedgerEntry $reverse) {}

    public function handle(Charge $charge, string $reason, ?int $voidedBy = null): Charge
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('Indicá por qué se anula el cargo.')]);
        }

        return DB::transaction(function () use ($charge, $reason, $voidedBy): Charge {
            // Bloquea el cargo: dos anulaciones a la vez no revierten dos veces.
            $charge = Charge::query()->lockForUpdate()->findOrFail($charge->id);

            if ($charge->status !== ChargeStatus::Pending) {
                throw ValidationException::withMessages(['reason' => $charge->status === ChargeStatus::Void
                    ? __('El cargo ya está anulado.')
                    : __('El cargo tiene abonos: reintegrá lo abonado antes de anularlo.')]);
            }

            $debit = LedgerEntry::query()
                ->where('source_type', LedgerSource::Charge)
                ->where('source_id', $charge->id)
                ->where('direction', LedgerDirection::Debit)
                ->whereNull('reversal_of')
                ->first() ?? throw new LogicException("El cargo {$charge->id} no tiene su débito en el libro.");

            $this->reverse->handle($debit, __('Anulación: :reason', ['reason' => $reason]));

            $charge->update([
                'status' => ChargeStatus::Void,
                'voided_at' => CarbonImmutable::now(),
                'voided_by' => $voidedBy,
                'void_reason' => $reason,
            ]);

            return $charge;
        });
    }
}
