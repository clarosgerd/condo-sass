<?php

declare(strict_types=1);

namespace App\Modules\Staff\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Staff\Support\AttendanceReport;
use App\Modules\Staff\Support\StaffCalendar;
use App\Modules\Staff\Support\StaffCoverage;
use App\Modules\Tenancy\Actions\ListOrganizationCondominiums;
use App\Modules\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * PE4 (PER-08): la vista de la administradora sobre todos sus condominios: la cobertura de hoy, con
 * los turnos sin cubrir, y la asistencia y las horas del período por condominio y por persona.
 */
final class StaffReportController extends Controller
{
    public function show(Request $request, Organization $organization, ListOrganizationCondominiums $condominiums, TenantContext $tenant): Response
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
}
