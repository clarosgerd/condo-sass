<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Fund;
use App\Modules\Billing\Models\FundAccount;
use App\Modules\Billing\Support\FundBalances;
use App\Modules\Billing\Support\MonthlyReports;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * FO1 (FON-01, FON-02): la administración crea o cambia un fondo: nombre, descripción, meta, saldo
 * inicial a la fecha en que arranca, las cuentas de ingreso que lo alimentan y si está activo.
 *
 * - La fecha de arranque no puede ser futura ni de un mes con la rendición cerrada (tampoco la que
 *   tenía, si se cambia): cambiaría números que ya quedaron fijos.
 * - Las cuentas son de ingreso (no de custodia) y alimentan a un solo fondo a la vez. Una cuenta que
 *   se agrega alimenta desde hoy (al crear el fondo, desde que arranca); una que se saca, hasta hoy:
 *   lo que ya entró se queda.
 * - Se desactiva con saldo cero hoy, y deja de recibir de sus cuentas.
 */
final class SaveFund
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    /**
     * @param  array{name: string, description?: string|null, target?: int|null, opening_balance: int, starts_on: CarbonImmutable, is_active?: bool, account_ids?: list<int>}  $data
     */
    public function handle(?Fund $fund, array $data): Fund
    {
        $today = CarbonImmutable::now($this->condominium->handle()['timezone'])->startOfDay();

        return DB::transaction(function () use ($fund, $data, $today): Fund {
            $creating = $fund === null;
            $fund ??= new Fund(['is_active' => true]);
            $name = mb_substr(trim($data['name']), 0, 100);

            if ($name === '') {
                throw ValidationException::withMessages(['name' => __('Poné un nombre al fondo.')]);
            }

            if (Fund::query()->where('name', $name)->when($fund->exists, fn ($query) => $query->whereKeyNot($fund->id))->exists()) {
                throw ValidationException::withMessages(['name' => __('Ya hay un fondo con ese nombre.')]);
            }

            $target = $data['target'] ?? null;

            if ($target !== null && $target <= 0) {
                throw ValidationException::withMessages(['target' => __('La meta tiene que ser positiva, o dejala vacía.')]);
            }

            if ($data['opening_balance'] < 0) {
                throw ValidationException::withMessages(['opening_balance' => __('El saldo inicial no puede ser negativo.')]);
            }

            $startsOn = $data['starts_on'];
            $previousStart = $fund->exists ? $fund->starts_on : null;
            $changed = $previousStart?->toDateString() !== $startsOn->toDateString() || $data['opening_balance'] !== $fund->opening_balance;

            if ($changed) {
                if ($startsOn->greaterThan($today)) {
                    throw ValidationException::withMessages(['starts_on' => __('El fondo no puede arrancar en una fecha futura.')]);
                }

                foreach (array_filter([$startsOn, $previousStart]) as $date) {
                    if (MonthlyReports::for($date)?->status->isLocked() === true) {
                        throw ValidationException::withMessages(['starts_on' => __('La rendición de :month ya está cerrada: el fondo arranca en un mes abierto.', ['month' => $date->translatedFormat('F \d\e Y')])]);
                    }
                }
            }

            $active = $data['is_active'] ?? $fund->is_active;

            if (! $active && $fund->exists && $fund->is_active && (FundBalances::current($today)[$fund->id] ?? 0) !== 0) {
                throw ValidationException::withMessages(['is_active' => __('Para desactivarlo tiene que quedar en cero: gastalo o devolvelo al saldo libre.')]);
            }

            $fund->fill([
                'name' => $name,
                'description' => isset($data['description']) && trim($data['description']) !== '' ? mb_substr(trim($data['description']), 0, 500) : null,
                'target' => $target,
                'opening_balance' => $data['opening_balance'],
                'starts_on' => $startsOn,
                'is_active' => $active,
            ])->save();

            // Las cuentas que arrancaban con el fondo siguen arrancando con él.
            if ($previousStart !== null && ! $previousStart->equalTo($startsOn)) {
                FundAccount::query()->where('fund_id', $fund->id)->whereDate('since', $previousStart)
                    ->where(fn ($query) => $query->whereNull('until')->orWhere('until', '>', $startsOn->toDateString()))
                    ->update(['since' => $startsOn->toDateString()]);
            }

            $this->syncAccounts($fund, $active ? ($data['account_ids'] ?? null) : [], $creating ? $startsOn : $today, $today);

            return $fund;
        });
    }

    /**
     * @param  list<int>|null  $accountIds  null: no cambian
     */
    private function syncAccounts(Fund $fund, ?array $accountIds, CarbonImmutable $since, CarbonImmutable $today): void
    {
        if ($accountIds === null) {
            return;
        }

        $accountIds = array_values(array_unique($accountIds));
        $accounts = Account::query()->whereKey($accountIds)->get()->keyBy('id');

        foreach ($accountIds as $id) {
            $account = $accounts->get($id);

            if ($account === null || $account->type !== AccountType::Income) {
                throw ValidationException::withMessages(['account_ids' => __('Elegí cuentas de ingreso: las de custodia no son del condominio.')]);
            }

            $other = FundAccount::query()->with('fund:id,name')->where('account_id', $id)->whereNull('until')->where('fund_id', '<>', $fund->id)->first();

            if ($other !== null) {
                throw ValidationException::withMessages(['account_ids' => __('«:account» ya alimenta el fondo «:fund».', ['account' => $account->name, 'fund' => $other->fund->name])]);
            }
        }

        $open = FundAccount::query()->where('fund_id', $fund->id)->whereNull('until')->get();

        foreach ($open as $link) {
            if (in_array($link->account_id, $accountIds, true)) {
                continue;
            }

            // Si todavía no alimentó nada, se borra; si no, se cierra hoy.
            if ($link->since->greaterThanOrEqualTo($today)) {
                $link->delete();
            } else {
                $link->update(['until' => $today]);
            }
        }

        foreach (array_diff($accountIds, $open->pluck('account_id')->all()) as $id) {
            FundAccount::query()->create(['fund_id' => $fund->id, 'account_id' => $id, 'since' => $since]);
        }
    }
}
