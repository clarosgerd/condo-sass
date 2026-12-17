<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Actions\ImportUnitsAndResidents;
use App\Modules\Tenancy\Exports\UnitImportErrors;
use App\Modules\Tenancy\Exports\UnitImportTemplate;
use App\Modules\Tenancy\Http\Requests\UnitImportRequest;
use App\Modules\Tenancy\Support\UnitImportReader;
use App\Shared\Import\ImportErrorReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * C5/C6: importar viviendas y residentes desde Excel y bajar la plantilla. Las filas con error se
 * guardan una hora en caché, atadas al condominio y a quien importó, para bajarlas como Excel.
 */
final class UnitImportController extends Controller
{
    private const string REPORT = 'unit-import-errors';

    /** Errores que se muestran en la página; el resto, en el Excel. */
    private const int ERRORS_SHOWN = 50;

    public function show(): Response
    {
        return Inertia::render('condominium/units/import', [
            'maxRows' => UnitImportReader::MAX_ROWS,
        ]);
    }

    public function template(): BinaryFileResponse
    {
        return Excel::download(new UnitImportTemplate, 'plantilla-viviendas.xlsx');
    }

    public function store(UnitImportRequest $request, UnitImportReader $reader, ImportUnitsAndResidents $import, ImportErrorReport $reports): RedirectResponse
    {
        $result = $import->handle($reader->read($request->importFile()));
        $report = $reports->store(self::REPORT, $request->user()?->id, $result->errors);

        Inertia::flash('importResult', [
            ...$result->summary(),
            'report' => $report,
            'errors' => array_map(
                fn (array $error) => ['row' => $error['row'], 'code' => $error['values']['code'] ?? null, 'messages' => $error['messages']],
                array_slice($result->errors, 0, self::ERRORS_SHOWN),
            ),
        ]);

        return to_route('condominium.units.import');
    }

    public function errors(Request $request, string $report, ImportErrorReport $reports): BinaryFileResponse
    {
        $errors = $reports->find(self::REPORT, $report, $request->user()?->id);

        abort_if($errors === null, 404);

        return Excel::download(new UnitImportErrors($errors), 'errores-importacion.xlsx');
    }
}
