<?php

declare(strict_types=1);

namespace App\Modules\Staff\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Exports\Support\ExportFiles;
use App\Modules\Exports\Support\ExportWriter;
use App\Modules\Staff\Listings\OrganizationAttendanceList;
use App\Modules\Staff\Support\AttendanceReport;
use App\Modules\Staff\Support\StaffCalendar;
use App\Modules\Staff\Support\StaffCoverage;
use App\Modules\Tenancy\Actions\ListOrganizationCondominiums;
use App\Modules\Tenancy\Models\Organization;
use App\Shared\Export\ExportFormat;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * PE4 (PER-08): la vista de la administradora sobre todos sus condominios: la cobertura de hoy, con
 * los turnos sin cubrir, y la asistencia y las horas del período por condominio y por persona, también
 * en Excel y PDF.
 */
final class StaffReportController extends Controller
{
    public function show(Request $request, Organization $organization, ListOrganizationCondominiums $condominiums, TenantContext $tenant): Response
    {
        $today = StaffCalendar::today();
        [$from, $to, $rows, $people] = $this->collect($request, $organization, $condominiums, $tenant);

        return Inertia::render('organization/staff/report', [
            'organization' => ['id' => $organization->id, 'name' => $organization->name],
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'today' => $today->toDateString(),
            'max_days' => AttendanceReport::MAX_DAYS,
            'condominiums' => $rows,
            'people' => $people,
        ]);
    }

    /** El mismo reporte en Excel o PDF (`format`), con el período de la pantalla. */
    public function export(Request $request, Organization $organization, ListOrganizationCondominiums $condominiums, TenantContext $tenant, ExportWriter $writer): RedirectResponse|BinaryFileResponse
    {
        [$from, $to, $rows, $people] = $this->collect($request, $organization, $condominiums, $tenant);
        $format = ExportFormat::tryFrom((string) $request->query('format')) ?? ExportFormat::Xlsx;
        $export = new OrganizationAttendanceList($organization->name, $from, $to, array_map(fn (array $row): array => ['name' => (string) $row['name'], 'totals' => $row['totals']], $rows), $people);

        if ($format === ExportFormat::Pdf && $export->exportCount() > ExportWriter::pdfMaxRows()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Son :count filas: demasiadas para un PDF (hasta :max). Filtrá el listado o exportalo a Excel.', [
                'count' => number_format($export->exportCount(), 0, ',', '.'), 'max' => number_format(ExportWriter::pdfMaxRows(), 0, ',', '.'),
            ])]);

            return back();
        }

        $path = tempnam(sys_get_temp_dir(), 'export');
        abort_if($path === false, 500);
        $writer->write($export, $format, $path, ['name' => $organization->name, 'currency' => 'BOB', 'timezone' => StaffCalendar::TIMEZONE]);

        return response()->download($path, ExportFiles::name($export->exportTitle(), $format), ['Content-Type' => $format->mimeType()])->deleteFileAfterSend();
    }

    /**
     * La cobertura de hoy y la asistencia del período de cada condominio con personal, y cada persona
     * en cada condominio.
     *
     * @return array{CarbonImmutable, CarbonImmutable, list<array<string, mixed>>, list<array<string, mixed>>}
     */
    private function collect(Request $request, Organization $organization, ListOrganizationCondominiums $condominiums, TenantContext $tenant): array
    {
        $today = StaffCalendar::today();
        [$from, $to] = AttendanceReport::period($request->query('desde'), $request->query('hasta'), $today);
        $rows = [];
        $people = [];

        foreach ($condominiums->handle($organization->id) as $condominium) {
            [$coverage, $report] = $tenant->run($condominium['id'], fn (): array => [StaffCoverage::today(), AttendanceReport::build($from, $to)]);

            if ($coverage['shifts'] === 0 && $report['totals']['shifts'] === 0) {
                continue;
            }

            $rows[] = [
                'id' => $condominium['id'],
                'name' => $condominium['name'],
                'today' => [
                    'shifts' => $coverage['shifts'],
                    'covered' => $coverage['covered'],
                    'pending' => $coverage['pending'],
                    'uncovered' => array_map(fn (array $row): array => [
                        'key' => $row['key'],
                        'name' => $row['name'],
                        'position_label' => $row['position_label'],
                        'starts_at' => $row['starts_at'],
                        'ends_at' => $row['ends_at'],
                        'status' => $row['status'],
                        'absence' => $row['absence'],
                    ], $coverage['uncovered']),
                ],
                'totals' => $report['totals'],
            ];

            foreach ($report['people'] as $person) {
                $people[] = ['condominium' => $condominium['name'], ...$person];
            }
        }

        usort($people, fn (array $one, array $other): int => [(string) $one['name'], (string) $one['condominium']] <=> [(string) $other['name'], (string) $other['condominium']]);

        return [$from, $to, $rows, $people];
    }
}
