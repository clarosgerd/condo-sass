<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Actions\ImportUnitsAndResidents;
use App\Modules\Tenancy\Exports\UnitImportErrors;
use App\Modules\Tenancy\Exports\UnitImportTemplate;
use App\Modules\Tenancy\Http\Requests\UnitImportRequest;
use App\Modules\Tenancy\Support\UnitImportReader;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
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
    private const int REPORT_TTL_MINUTES = 60;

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

    public function store(UnitImportRequest $request, UnitImportReader $reader, ImportUnitsAndResidents $import, TenantContext $tenant): RedirectResponse
    {
        $result = $import->handle($reader->read($request->importFile()));

        $report = null;

        if ($result->errors !== []) {
            $report = (string) Str::uuid();
            Cache::put($this->cacheKey($report), [
                'condominium_id' => $tenant->idOrFail(),
                'user_id' => $request->user()?->id,
                'errors' => $result->errors,
            ], now()->addMinutes(self::REPORT_TTL_MINUTES));
        }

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

    public function errors(Request $request, string $report, TenantContext $tenant): BinaryFileResponse
    {
        /** @var array{condominium_id: int, user_id: int|null, errors: list<array{row: int, values: array<string, string|null>, messages: list<string>}>}|null $data */
        $data = Cache::get($this->cacheKey($report));

        abort_if(
            $data === null || $data['condominium_id'] !== $tenant->idOrFail() || $data['user_id'] !== $request->user()?->id,
            404,
        );

        return Excel::download(new UnitImportErrors($data['errors']), 'errores-importacion.xlsx');
    }

    private function cacheKey(string $report): string
    {
        return 'unit-import-errors:'.$report;
    }
}
