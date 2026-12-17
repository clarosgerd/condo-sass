<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\LedgerDirection;
use App\Modules\Billing\Enums\LedgerSource;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\LedgerEntry;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * F1: inserta un asiento en el libro. Lo llaman los cargos (F2, F3), los abonos (G1) y los
 * reintegros (G4), dentro de su propia transacción, para que la operación y su asiento queden
 * juntos o no quede ninguno.
 *
 * La vivienda llega como id: Billing no lee la tabla de Tenancy. Que sea del mismo condominio lo
 * garantiza la clave foránea compuesta (condominium_id, unit_id).
 */
final class PostLedgerEntry
{
    public function handle(
        int $unitId,
        Account $account,
        LedgerDirection $direction,
        int $amount,
        LedgerSource $source,
        int $sourceId,
        ?CarbonImmutable $occurredAt = null,
        ?string $description = null,
    ): LedgerEntry {
        if ($amount <= 0) {
            throw new InvalidArgumentException('El monto de un asiento tiene que ser positivo; el sentido lo da direction.');
        }

        return LedgerEntry::query()->create([
            'unit_id' => $unitId,
            'account_id' => $account->id,
            'direction' => $direction,
            'amount' => $amount,
            'source_type' => $source,
            'source_id' => $sourceId,
            'description' => $description,
            'occurred_at' => $occurredAt ?? CarbonImmutable::now(),
        ]);
    }
}
