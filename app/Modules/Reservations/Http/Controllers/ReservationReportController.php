<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reservations\Support\ReservationReport;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Reports\ReportRange;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RE5 (REP-10): el uso de las áreas comunes de un rango, los ingresos y las garantías, para quien ve
 * las reservas.
 */
final class ReservationReportController extends Controller
{
    public function index(Request $request, ReservationReport $report, DescribeActiveCondominium $condominium): Response
    {
        $range = ReportRange::fromRequest($request, $condominium->handle()['current_month']);

        return Inertia::render('condominium/reservations/report', [
            'filters' => $range->filters(),
            ...$report->build($range),
        ]);
    }
}
