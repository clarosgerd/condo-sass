<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\TreasuryKind;
use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Models\Treasury;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * @internal CJ1 (CAJ-01): las cajas del condominio activo y la que se propone para un movimiento.
 *
 * - La caja de efectivo existe siempre: si falta, se crea.
 * - La cuenta de cobro sigue a la cuenta bancaria que ven los residentes.
 * - Propuesta: efectivo → caja de efectivo; transferencia, depósito, cheque o QR → la cuenta de cobro,
 *   si no la primera cuenta bancaria activa y, sin ninguna, una «Cuenta bancaria» genérica (como la
 *   que crea la migración 100080): lo que entró al banco no se cuenta como efectivo.
 * - Al cargar la cuenta de cobro, esa caja genérica pasa a ser la de cobro, con sus movimientos.
 */
final class Treasuries
{
    /** La cuenta bancaria sin datos todavía; la migración 100080 usa el mismo nombre. */
    private const string GENERIC = 'Cuenta bancaria';

    public static function cash(): Treasury
    {
        return Treasury::query()->firstOrCreate(['kind' => TreasuryKind::Cash], ['name' => __('Caja de efectivo')]);
    }

    public static function collection(): ?Treasury
    {
        $account = BankAccount::query()->first();

        return $account === null ? null : self::syncCollection($account);
    }

    /** La caja de la cuenta de cobro, con el nombre del banco. */
    public static function syncCollection(BankAccount $account): Treasury
    {
        $treasury = Treasury::query()->where('bank_account_id', $account->id)->first()
            ?? Treasury::query()->whereNull('bank_account_id')->where('kind', TreasuryKind::Bank)->where('name', self::GENERIC)->first()
            ?? new Treasury;
        $treasury->bank_account_id = $account->id;
        $treasury->fill([
            'kind' => TreasuryKind::Bank,
            'name' => mb_substr(__(':bank · cuenta de cobro', ['bank' => $account->bank_name]), 0, 100),
        ]);

        if (! $treasury->exists) {
            $treasury->is_active = true;
        }

        $treasury->save();

        return $treasury;
    }

    public static function propose(string $method): Treasury
    {
        if ($method === 'cash') {
            return self::cash();
        }

        $collection = self::collection();

        if ($collection !== null && $collection->is_active) {
            return $collection;
        }

        $bank = Treasury::query()->where('kind', TreasuryKind::Bank)->where('is_active', true)->orderBy('id')->first()
            ?? Treasury::query()->firstOrCreate(['kind' => TreasuryKind::Bank, 'bank_account_id' => null, 'name' => self::GENERIC], ['is_active' => true]);

        // Solo si la genérica quedó desactivada: no hay otra adonde ir.
        return $bank->is_active ? $bank : self::cash();
    }

    /**
     * La caja elegida para un movimiento nuevo o, sin elegir, la propuesta.
     */
    public static function resolve(?int $treasuryId, string $method, string $field = 'treasury_id'): Treasury
    {
        if ($treasuryId === null) {
            return self::propose($method);
        }

        $treasury = Treasury::query()->find($treasuryId);

        if ($treasury === null || ! $treasury->is_active) {
            throw ValidationException::withMessages([$field => __('Elegí una caja activa del condominio.')]);
        }

        return $treasury;
    }

    /**
     * Las cajas, primero efectivo y después las cuentas, con la de cobro adelante.
     *
     * @return Collection<int, Treasury>
     */
    public static function all(bool $activeOnly = false): Collection
    {
        self::cash();
        self::collection();

        return Treasury::query()
            ->when($activeOnly, fn ($query) => $query->where('is_active', true))
            ->orderByRaw("kind = 'cash' desc")->orderByRaw('bank_account_id is null')->orderBy('name')
            ->get();
    }

    /**
     * Para los formularios: las activas y cuál se propone según la forma de pago.
     *
     * @return array{options: list<array{id: int, name: string, kind: string}>, proposed: array{cash: int, other: int}}
     */
    public static function forForms(): array
    {
        return [
            'options' => array_values(self::all(activeOnly: true)->map(fn (Treasury $treasury): array => [
                'id' => $treasury->id, 'name' => $treasury->name, 'kind' => $treasury->kind->value,
            ])->all()),
            'proposed' => ['cash' => self::propose('cash')->id, 'other' => self::propose('transfer')->id],
        ];
    }
}
