<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\TreasuryKind;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Support\MonthlyReports;
use App\Modules\Billing\Support\TreasuryBalances;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * CJ1 (CAJ-01, CAJ-02): la administración agrega una cuenta bancaria como caja (las que no ven los
 * residentes) o cambia una: nombre, si está activa y el saldo inicial con su fecha (D-07).
 *
 * - La caja de efectivo y la cuenta de cobro no se desactivan; la de cobro toma el nombre del banco.
 * - Se desactiva con saldo cero hoy; desactivada no recibe movimientos nuevos.
 * - El saldo inicial vale desde su fecha, que no puede ser futura ni de un mes con la rendición
 *   cerrada: cambiaría números que ya quedaron fijos.
 */
final class SaveTreasury
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    /**
     * @param  array{name?: string|null, is_active?: bool, opening_balance?: int, opening_on?: CarbonImmutable|null}  $data
     */
    public function handle(?Treasury $treasury, array $data): Treasury
    {
        $today = CarbonImmutable::now($this->condominium->handle()['timezone'])->startOfDay();

        return DB::transaction(function () use ($treasury, $data, $today): Treasury {
            $treasury ??= new Treasury(['kind' => TreasuryKind::Bank, 'is_active' => true]);
            $name = trim((string) ($data['name'] ?? ''));

            if (! $treasury->isCollection() && array_key_exists('name', $data)) {
                if ($name === '') {
                    throw ValidationException::withMessages(['name' => __('Poné un nombre a la caja.')]);
                }

                $treasury->name = mb_substr($name, 0, 100);
            }

            if (array_key_exists('is_active', $data) && $data['is_active'] !== $treasury->is_active) {
                if (! $data['is_active'] && ($treasury->kind === TreasuryKind::Cash || $treasury->isCollection())) {
                    throw ValidationException::withMessages(['is_active' => __('La caja de efectivo y la cuenta de cobro no se desactivan.')]);
                }

                if (! $data['is_active'] && $treasury->exists && (TreasuryBalances::current($today)[$treasury->id] ?? 0) !== 0) {
                    throw ValidationException::withMessages(['is_active' => __('Para desactivarla tiene que quedar en cero: traspasá el saldo a otra caja.')]);
                }

                $treasury->is_active = $data['is_active'];
            }

            $on = $data['opening_on'] ?? null;
            $balance = $on === null ? 0 : ($data['opening_balance'] ?? 0);
            $changed = $on?->toDateString() !== $treasury->opening_on?->toDateString() || $balance !== $treasury->opening_balance;

            if (array_key_exists('opening_on', $data) && $changed) {

                foreach (array_filter([$on, $treasury->opening_on]) as $date) {
                    if (MonthlyReports::for($date)?->status->isLocked() === true) {
                        throw ValidationException::withMessages(['opening_on' => __('La rendición de :month ya está cerrada: el saldo inicial va en un mes abierto.', ['month' => $date->translatedFormat('F \d\e Y')])]);
                    }
                }

                if ($on !== null && $on->greaterThan($today)) {
                    throw ValidationException::withMessages(['opening_on' => __('La fecha del saldo inicial no puede ser futura.')]);
                }

                $treasury->opening_on = $on;
                $treasury->opening_balance = $balance;
            }

            $treasury->save();

            return $treasury;
        });
    }
}
