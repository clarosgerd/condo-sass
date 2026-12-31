<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\ImportConsumption;
use App\Modules\Billing\Actions\SaveUtilityMeters;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Http\Requests\UtilityMetersRequest;
use App\Modules\Billing\Http\Requests\UtilityReadingsRequest;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\MeterReading;
use App\Modules\Billing\Models\UtilityMeter;
use App\Modules\Billing\Models\UtilityProvider;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SP5 (doc 22): servicios del plan Profesional. Por cuenta de servicio (luz, agua, gas u otro):
 * los medidores de cada vivienda y las lecturas del mes cargadas a mano. Las lecturas pasan por
 * ImportConsumption, igual que la planilla de F4: el mismo cargo, el mismo libro y los mismos
 * avisos. La autorización va en cada ruta (`plan.utilities` y `can:`).
 */
final class UtilityController extends Controller
{
    /** Errores que se muestran en la página. */
    private const int ERRORS_SHOWN = 50;

    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly ListBillableUnits $units,
    ) {}

    public function readings(Request $request): Response
    {
        $currentMonth = $this->condominium->handle()['current_month'];
        $accounts = self::serviceAccounts();
        $account = self::accountFrom($request, $accounts);
        $month = self::monthFrom($request) ?? $currentMonth;

        return Inertia::render('condominium/billing/utilities/readings', [
            'accounts' => array_map(fn (Account $item): array => self::presentAccount($item), $accounts),
            'account_id' => $account?->id,
            'month' => $month->format('Y-m'),
            'max_month' => $currentMonth->addMonth()->format('Y-m'),
            'rows' => $account === null ? [] : $this->readingRows($account, $month),
        ]);
    }

    public function storeReadings(UtilityReadingsRequest $request, ImportConsumption $import): RedirectResponse
    {
        $codes = array_column($this->units->handle(), 'code', 'id');
        $rows = [];

        foreach ($request->readings() as $index => $reading) {
            $rows[] = ['row' => $index + 1, 'values' => [
                'unit' => $codes[$reading['unit_id']] ?? (string) $reading['unit_id'],
                'previous' => $reading['previous'],
                'current' => $reading['current'],
                'amount' => $reading['amount'],
            ]];
        }

        $result = $import->handle($request->account(), $request->period(), $request->unitPrice(), $rows, $request->user()?->id);

        Inertia::flash('utilityReadingsResult', [
            ...$result->summary(),
            'errors' => array_map(
                fn (array $error) => ['code' => $error['values']['unit'] ?? null, 'messages' => $error['messages']],
                array_slice($result->errors, 0, self::ERRORS_SHOWN),
            ),
        ]);

        return to_route('condominium.billing.utilities.readings', ['cuenta' => $request->integer('account_id'), 'mes' => $request->string('period')->toString()]);
    }

    public function meters(Request $request): Response
    {
        $accounts = self::serviceAccounts();
        $account = self::accountFrom($request, $accounts);
        $meters = $account === null ? collect() : UtilityMeter::query()->where('account_id', $account->id)->get()->keyBy('unit_id');
        $city = $this->condominium->handle()['city'];

        return Inertia::render('condominium/billing/utilities/meters', [
            'accounts' => array_map(fn (Account $item): array => self::presentAccount($item), $accounts),
            'account_id' => $account?->id,
            // SC1: con la ciudad del condominio, sus empresas van primero; sin ella, la pantalla pide elegirla.
            'city' => $city === null ? null : UtilityProvider::cityLabel($city),
            'providers' => $account === null ? [] : UtilityProvider::options(
                $account->service_type, $city, array_values(array_filter($meters->pluck('utility_provider_id')->map(fn (mixed $id): int => (int) $id)->all())),
            ),
            'rows' => $account === null ? [] : array_map(function (array $unit) use ($meters): array {
                $meter = $meters->get($unit['id']);
                $active = $meter instanceof UtilityMeter && $meter->is_active;

                return [
                    'unit_id' => $unit['id'],
                    'code' => $unit['code'],
                    'utility_provider_id' => $active ? $meter->utility_provider_id : null,
                    'supply_number' => $active ? $meter->supply_number : null,
                ];
            }, $this->units->handle()),
        ]);
    }

    public function saveMeters(UtilityMetersRequest $request, SaveUtilityMeters $save): RedirectResponse
    {
        $count = $save->handle($request->account(), $request->meters());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('{0} Sin medidores.|{1} 1 medidor guardado.|[2,*] :count medidores guardados.', $count, ['count' => $count])]);

        return to_route('condominium.billing.utilities.meters', ['cuenta' => $request->integer('account_id')]);
    }

    /**
     * Una fila por vivienda: su medidor, la lectura anterior (la actual del último mes cargado) y,
     * si ya se cargó este mes, lo cargado; con cargo, la fila ya no se edita.
     *
     * @return list<array{unit_id: int, code: string, supply_number: string|null, provider: string|null, previous: string|null, current: string|null, amount: int|null, charged: bool}>
     */
    private function readingRows(Account $account, CarbonImmutable $month): array
    {
        $meters = UtilityMeter::query()->with('provider')->where('account_id', $account->id)->where('is_active', true)->get()->keyBy('unit_id');
        $readings = MeterReading::query()->where('account_id', $account->id)->where('period', $month->toDateString())->get()->keyBy('unit_id');
        $last = [];

        foreach (MeterReading::query()->where('account_id', $account->id)->where('period', '<', $month->toDateString())->orderBy('period')->get(['unit_id', 'current']) as $reading) {
            $last[$reading->unit_id] = $reading->current;
        }

        $charges = Charge::query()
            ->where('account_id', $account->id)
            ->where('period', $month->toDateString())
            ->whereNotNull('charge_batch_id')
            ->where('extraordinary', false)
            ->where('status', '!=', ChargeStatus::Void)
            ->pluck('amount', 'unit_id');

        return array_map(function (array $unit) use ($meters, $readings, $last, $charges): array {
            $meter = $meters->get($unit['id']);
            $reading = $readings->get($unit['id']);
            $amount = $charges->get($unit['id']);

            return [
                'unit_id' => $unit['id'],
                'code' => $unit['code'],
                'supply_number' => $meter?->supply_number,
                'provider' => $meter?->provider?->name,
                'previous' => self::trim($reading->previous ?? $last[$unit['id']] ?? null),
                'current' => self::trim($reading?->current),
                'amount' => $amount === null ? null : (int) $amount,
                'charged' => $amount !== null,
            ];
        }, $this->units->handle());
    }

    /** "1250.500" → "1250.5": como se escribe. */
    private static function trim(?string $reading): ?string
    {
        return $reading === null ? null : rtrim(rtrim($reading, '0'), '.');
    }

    /**
     * @return list<Account>
     */
    private static function serviceAccounts(): array
    {
        return array_values(Account::query()
            ->where('type', AccountType::Income)->where('is_active', true)->whereNotNull('service_type')
            ->orderBy('code')->get()->all());
    }

    /**
     * @param  list<Account>  $accounts
     */
    private static function accountFrom(Request $request, array $accounts): ?Account
    {
        $id = $request->integer('cuenta');

        foreach ($accounts as $account) {
            if ($id === 0 || $account->id === $id) {
                return $account;
            }
        }

        return null;
    }

    private static function monthFrom(Request $request): ?CarbonImmutable
    {
        $month = $request->query('mes');

        if (! is_string($month) || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            return null;
        }

        return CarbonImmutable::parse($month.'-01');
    }

    /**
     * @return array{value: int, label: string, service_label: string|null, unit: string|null}
     */
    private static function presentAccount(Account $account): array
    {
        return [
            'value' => $account->id,
            'label' => $account->code.' · '.$account->name,
            'service_label' => $account->service_type?->label(),
            'unit' => $account->service_type?->unit(),
        ];
    }
}
