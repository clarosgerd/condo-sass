<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tasks\Support\TaskReport;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Reports\ReportRange;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RE5 (REP-10): el mantenimiento de un rango por categoría y ubicación, con lo gastado, para quien ve
 * todas las tareas.
 */
final class TaskReportController extends Controller
{
    public function index(Request $request, TaskReport $report, DescribeActiveCondominium $condominium): Response
    {
        $range = ReportRange::fromRequest($request, $condominium->handle()['current_month']);

        return Inertia::render('condominium/tasks/report', [
            'filters' => $range->filters(),
            ...$report->build($range),
        ]);
    }
}
