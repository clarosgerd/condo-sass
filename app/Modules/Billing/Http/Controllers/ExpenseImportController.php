<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\ImportExpenses;
use App\Modules\Billing\Exports\ExpenseImportErrors;
use App\Modules\Billing\Exports\ExpenseImportTemplate;
use App\Modules\Billing\Support\ExpenseImportColumns;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Http\ImportFileRequest;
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
 * EG2 (EGR-05): carga de egresos por plantilla, con el mismo flujo que la de cuentas: las filas
 * válidas se registran y las otras vuelven en un Excel para corregir y subir de nuevo.
 */
final class ExpenseImportController extends Controller
{
    private const string REPORT = 'expense-import-errors';

    /** Errores que se muestran en la página; el resto, en el Excel. */
    private const int ERRORS_SHOWN = 50;

    public function show(): Response
    {
        return Inertia::render('condominium/billing/expenses/import', [
            'maxRows' => ExpenseImportColumns::MAX_ROWS,
        ]);
    }

    public function template(): BinaryFileResponse
    {
        return Excel::download(new ExpenseImportTemplate, 'plantilla-egresos.xlsx');
    }

    public function store(ImportFileRequest $request, SpreadsheetReader $reader, ImportExpenses $import, ImportErrorReport $reports, DescribeActiveCondominium $condominium): RedirectResponse
    {
        $rows = $reader->read(
            $request->importFile(),
            ExpenseImportColumns::keyFor(...),
            'spent_on',
            ExpenseImportColumns::COLUMNS['spent_on'],
            ExpenseImportColumns::MAX_ROWS,
        );
        $today = CarbonImmutable::now($condominium->handle()['timezone'])->startOfDay();
        $result = $import->handle($rows, $today, $request->user()?->id);

        Inertia::flash('expenseImportResult', [
            ...$result->summary(),
            'report' => $reports->store(self::REPORT, $request->user()?->id, $result->errors),
            'errors' => array_map(
                fn (array $error) => ['row' => $error['row'], 'code' => $error['values']['description'] ?? null, 'messages' => $error['messages']],
                array_slice($result->errors, 0, self::ERRORS_SHOWN),
            ),
        ]);

        return to_route('condominium.billing.expenses.import');
    }

    public function errors(Request $request, string $report, ImportErrorReport $reports): BinaryFileResponse
    {
        $errors = $reports->find(self::REPORT, $report, $request->user()?->id);

        abort_if($errors === null, 404);

        return Excel::download(new ExpenseImportErrors($errors), 'errores-egresos.xlsx');
    }
}
