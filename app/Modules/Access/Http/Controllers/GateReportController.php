<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Support\GateReport;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Reports\ReportRange;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RE5 (REP-10): el reporte de portería de un rango, para quien ve la bitácora: ingresos por día, por
 * hora, por tipo y por vivienda, y los restringidos detectados.
 */
final class GateReportController extends Controller
{
    public function index(Request $request, GateReport $report, DescribeActiveCondominium $condominium): Response
    {
        $range = ReportRange::fromRequest($request, $condominium->handle()['current_month']);

        return Inertia::render('condominium/access/report', [
            'filters' => $range->filters(),
            ...$report->build($range),
        ]);
    }
}
