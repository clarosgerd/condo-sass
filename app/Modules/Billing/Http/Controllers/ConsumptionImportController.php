<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\ImportConsumption;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Exports\ConsumptionImportErrors;
use App\Modules\Billing\Exports\ConsumptionImportTemplate;
use App\Modules\Billing\Http\Requests\ConsumptionImportRequest;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\MeterReading;
use App\Modules\Billing\Support\ConsumptionImportColumns;
use App\Modules\Billing\Support\IncomeAccountOptions;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use App\Shared\Import\ImportErrorReport;
use App\Shared\Import\SpreadsheetReader;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * F4 (BIL-05): carga de consumos (agua) por plantilla, con el mismo flujo que las otras
 * importaciones: plantilla, subir, resultado y reporte de errores por fila.
 */
final class ConsumptionImportController extends Controller
{
    private const string REPORT = 'consumption-import-errors';

    /** Errores que se muestran en la página; el resto, en el Excel. */
    private const int ERRORS_SHOWN = 50;

    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    public function show(Request $request): Response
    {
        $currentMonth = $this->condominium->handle()['current_month'];
        $account = $this->accountFrom($request);

        return Inertia::render('condominium/billing/charges/consumption', [
            'accounts' => IncomeAccountOptions::get(onlyActive: true),
            'account_id' => $account?->id,
            'month' => ($this->monthFrom($request) ?? $currentMonth)->format('Y-m'),
            'max_month' => $currentMonth->addMonth()->format('Y-m'),
            'maxRows' => ConsumptionImportColumns::MAX_ROWS,
        ]);
    }

    public function template(Request $request, ListBillableUnits $units): BinaryFileResponse
    {
        $account = $this->accountFrom($request);
        abort_if($account === null, 404);
        $month = $this->monthFrom($request) ?? $this->condominium->handle()['current_month'];

        $previous = $this->lastReadings($account, $month);
        $rows = array_map(fn (array $unit) => [$unit['code'], $previous[$unit['id']] ?? null, null, null], $units->handle());

        return Excel::download(
            new ConsumptionImportTemplate($rows, $account->code.' '.$account->name, $month->format('m/Y')),
            'consumos-'.mb_strtolower($account->code).'-'.$month->format('Y-m').'.xlsx',
        );
    }

    public function store(ConsumptionImportRequest $request, SpreadsheetReader $reader, ImportConsumption $import, ImportErrorReport $reports): RedirectResponse
    {
        $rows = $reader->read(
            $request->importFile(),
            ConsumptionImportColumns::keyFor(...),
            'unit',
            ConsumptionImportColumns::COLUMNS['unit'],
            ConsumptionImportColumns::MAX_ROWS,
        );
        $result = $import->handle($request->account(), $request->period(), $request->unitPrice(), $rows, $request->user()?->id);

        Inertia::flash('consumptionImportResult', [
            ...$result->summary(),
            'report' => $reports->store(self::REPORT, $request->user()?->id, $result->errors),
            'errors' => array_map(
                fn (array $error) => ['row' => $error['row'], 'code' => $error['values']['unit'] ?? null, 'messages' => $error['messages']],
                array_slice($result->errors, 0, self::ERRORS_SHOWN),
            ),
        ]);

        return to_route('condominium.billing.charges.consumption', ['cuenta' => $request->integer('account_id'), 'mes' => $request->string('period')->toString()]);
    }

    public function errors(Request $request, string $report, ImportErrorReport $reports): BinaryFileResponse
    {
        $errors = $reports->find(self::REPORT, $report, $request->user()?->id);

        abort_if($errors === null, 404);

        return Excel::download(new ConsumptionImportErrors($errors), 'errores-consumos.xlsx');
    }

    /**
     * Lectura actual de la última carga anterior al mes, por unidad: es la anterior de este mes.
     *
     * @return array<int, float>
     */
    private function lastReadings(Account $account, CarbonImmutable $month): array
    {
        $last = [];

        $readings = MeterReading::query()
            ->where('account_id', $account->id)
            ->where('period', '<', $month->toDateString())
            ->orderBy('period')
            ->get(['unit_id', 'current']);

        foreach ($readings as $reading) {
            // Como número, para que Excel la muestre y la reste; vuelve a 3 decimales al importar.
            $last[$reading->unit_id] = (float) $reading->current;
        }

        return $last;
    }

    private function accountFrom(Request $request): ?Account
    {
        $id = $request->integer('cuenta');

        return $id === 0 ? null : Account::query()->where('type', AccountType::Income)->where('is_active', true)->find($id);
    }

    private function monthFrom(Request $request): ?CarbonImmutable
    {
        $month = $request->query('mes');

        if (! is_string($month) || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            return null;
        }

        return CarbonImmutable::parse($month.'-01');
    }
}
