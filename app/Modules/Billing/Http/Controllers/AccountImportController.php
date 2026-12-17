<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\ImportAccounts;
use App\Modules\Billing\Exports\AccountImportErrors;
use App\Modules\Billing\Exports\AccountImportTemplate;
use App\Modules\Billing\Support\AccountImportColumns;
use App\Shared\Http\ImportFileRequest;
use App\Shared\Import\ImportErrorReport;
use App\Shared\Import\SpreadsheetReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * E2 (BIL-01): carga de cuentas por plantilla, con el mismo flujo que la de viviendas (C5).
 */
final class AccountImportController extends Controller
{
    private const string REPORT = 'account-import-errors';

    /** Errores que se muestran en la página; el resto, en el Excel. */
    private const int ERRORS_SHOWN = 50;

    public function show(): Response
    {
        return Inertia::render('condominium/billing/accounts/import', [
            'maxRows' => AccountImportColumns::MAX_ROWS,
        ]);
    }

    public function template(): BinaryFileResponse
    {
        return Excel::download(new AccountImportTemplate, 'plantilla-cuentas.xlsx');
    }

    public function store(ImportFileRequest $request, SpreadsheetReader $reader, ImportAccounts $import, ImportErrorReport $reports): RedirectResponse
    {
        $rows = $reader->read(
            $request->importFile(),
            AccountImportColumns::keyFor(...),
            'code',
            AccountImportColumns::COLUMNS['code'],
            AccountImportColumns::MAX_ROWS,
        );
        $result = $import->handle($rows);

        Inertia::flash('accountImportResult', [
            ...$result->summary(),
            'report' => $reports->store(self::REPORT, $request->user()?->id, $result->errors),
            'errors' => array_map(
                fn (array $error) => ['row' => $error['row'], 'code' => $error['values']['code'] ?? null, 'messages' => $error['messages']],
                array_slice($result->errors, 0, self::ERRORS_SHOWN),
            ),
        ]);

        return to_route('condominium.billing.accounts.import');
    }

    public function errors(Request $request, string $report, ImportErrorReport $reports): BinaryFileResponse
    {
        $errors = $reports->find(self::REPORT, $report, $request->user()?->id);

        abort_if($errors === null, 404);

        return Excel::download(new AccountImportErrors($errors), 'errores-cuentas.xlsx');
    }
}
