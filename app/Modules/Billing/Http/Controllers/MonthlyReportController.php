<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\ApproveMonthlyReport;
use App\Modules\Billing\Actions\CloseMonthlyReport;
use App\Modules\Billing\Actions\ObserveMonthlyReport;
use App\Modules\Billing\Actions\SaveMonthlyReport;
use App\Modules\Billing\Enums\MonthlyReportStatus;
use App\Modules\Billing\Http\Requests\MonthlyReportRequest;
use App\Modules\Billing\Http\Requests\VoidChargeRequest;
use App\Modules\Billing\Models\MonthlyReport;
use App\Modules\Billing\Support\MonthlyReportBuilder;
use App\Modules\Billing\Support\MonthlyReportPdf;
use App\Modules\Billing\Support\MonthlyReports;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RE4 (REP-06, REP-07): las rendiciones de cuentas mensuales. La administración arma y cierra; el
 * directorio aprueba (y se publica a residentes) u observa. La ruta pide ver la cobranza; cada
 * acción revisa su habilidad acá, porque la rendición de un mes puede no existir todavía.
 */
final class MonthlyReportController extends Controller
{
    public function index(DescribeActiveCondominium $condominium): Response
    {
        $today = $this->today($condominium);
        $reports = MonthlyReport::query()->orderByDesc('period')->get()->keyBy(fn (MonthlyReport $report) => $report->key());
        $first = $reports->last()?->period;
        $last = $today->startOfMonth()->subMonth();
        $months = [];

        // Desde la primera rendición hasta el mes pasado; sin ninguna, el mes pasado para empezar.
        for ($month = $last; $first === null ? $month->equalTo($last) : $month->greaterThanOrEqualTo($first); $month = $month->subMonth()) {
            $report = $reports->get($month->format('Y-m'));
            $months[] = [
                'period' => $month->format('Y-m'),
                'status' => $report?->status->value,
                'status_label' => $report?->status->label() ?? __('Sin armar'),
                'closing_balance' => $report?->snapshot === null ? null : (int) data_get($report->snapshot, 'closing_balance'),
            ];
        }

        return Inertia::render('condominium/billing/monthly-reports/index', [
            'months' => $months,
            'started' => $first !== null,
            'last_period' => $last->format('Y-m'),
            'can' => ['manage' => Gate::allows('create', MonthlyReport::class)],
        ]);
    }

    public function show(string $period, MonthlyReportBuilder $builder, DescribeActiveCondominium $condominium): Response
    {
        $month = $this->month($period);
        $today = $this->today($condominium);
        abort_if($month->format('Y-m') > $today->format('Y-m'), 404);

        $report = MonthlyReports::for($month) ?? new MonthlyReport(['period' => $month->toDateString(), 'status' => MonthlyReportStatus::Draft]);
        $report->loadMissing(['closer:id,name', 'observer:id,name', 'approver:id,name']);
        $editable = $report->status->isEditable();
        $manage = Gate::allows('create', MonthlyReport::class);

        return Inertia::render('condominium/billing/monthly-reports/show', [
            'period' => $month->format('Y-m'),
            'status' => $report->status->value,
            'status_label' => $report->status->label(),
            'is_first' => MonthlyReports::isFirst($month),
            'opening_balance' => $report->opening_balance,
            'notes' => $report->notes,
            'data' => $report->snapshot ?? $builder->build($report),
            'live' => $report->snapshot === null,
            'blockers' => $editable ? MonthlyReports::closingBlockers($month, $today) : [],
            'closed' => $report->closed_at === null ? null : ['at' => $report->closed_at->toIso8601String(), 'by' => $report->closer?->name],
            'observed' => $report->observation === null ? null : ['reason' => $report->observation, 'at' => $report->observed_at?->toIso8601String(), 'by' => $report->observer?->name],
            'approved' => $report->approved_at === null ? null : ['at' => $report->approved_at->toIso8601String(), 'by' => $report->approver?->name, 'document_id' => $report->document_id],
            'can' => [
                'edit' => $manage && $editable,
                'review' => $report->exists && Gate::allows('review', $report),
            ],
        ]);
    }

    public function update(MonthlyReportRequest $request, string $period, SaveMonthlyReport $save): RedirectResponse
    {
        Gate::authorize('create', MonthlyReport::class);
        $save->handle($this->month($period), $request->reportData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Rendición guardada.')]);

        return to_route('condominium.billing.monthly-reports.show', $period);
    }

    public function close(Request $request, string $period, CloseMonthlyReport $close): RedirectResponse
    {
        Gate::authorize('create', MonthlyReport::class);
        $close->handle($this->month($period), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Rendición cerrada: queda esperando la aprobación del directorio.')]);

        return to_route('condominium.billing.monthly-reports.show', $period);
    }

    public function observe(VoidChargeRequest $request, string $period, ObserveMonthlyReport $observe): RedirectResponse
    {
        $report = $this->report($period);
        Gate::authorize('review', $report);
        $observe->handle($report, $request->string('reason')->toString(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Rendición observada: vuelve a la administración.')]);

        return to_route('condominium.billing.monthly-reports.show', $period);
    }

    public function approve(Request $request, string $period, ApproveMonthlyReport $approve): RedirectResponse
    {
        $report = $this->report($period);
        Gate::authorize('review', $report);
        $approve->handle($report, $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Rendición aprobada y publicada para los residentes.')]);

        return to_route('condominium.billing.monthly-reports.show', $period);
    }

    public function pdf(string $period, DescribeActiveCondominium $condominium): HttpResponse
    {
        $month = $this->month($period);
        abort_if($month->format('Y-m') > $this->today($condominium)->format('Y-m'), 404);
        $report = MonthlyReports::for($month) ?? new MonthlyReport(['period' => $month->toDateString(), 'status' => MonthlyReportStatus::Draft]);

        return MonthlyReportPdf::render($report)->download('rendicion-'.$month->format('Y-m').'.pdf');
    }

    private function month(string $period): CarbonImmutable
    {
        $month = CarbonImmutable::createFromFormat('!Y-m', $period);
        abort_unless($month instanceof CarbonImmutable && $month->format('Y-m') === $period, 404);

        return $month;
    }

    private function report(string $period): MonthlyReport
    {
        return MonthlyReports::for($this->month($period)) ?? abort(404);
    }

    private function today(DescribeActiveCondominium $condominium): CarbonImmutable
    {
        // La fecha de pared del condominio, sin zona: así se compara con los meses de las rendiciones.
        return CarbonImmutable::parse(CarbonImmutable::now($condominium->handle()['timezone'])->toDateString());
    }
}
