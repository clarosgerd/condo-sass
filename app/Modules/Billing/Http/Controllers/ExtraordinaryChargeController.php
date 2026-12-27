<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\IssueExtraordinaryCharges;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\RateMethod;
use App\Modules\Billing\Http\Requests\ExtraordinaryChargeRequest;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Support\ExtraordinaryPlan;
use App\Modules\Billing\Support\IncomeAccountOptions;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * PL1 (doc 21): emitir una cuota extraordinaria con vista previa. Los datos del formulario viajan en
 * la consulta: con todos completos, la página muestra qué le toca a cada vivienda sin crear nada.
 * La autorización va en cada ruta (`can:`), con el mismo permiso que generar cargos.
 */
final class ExtraordinaryChargeController extends Controller
{
    public function create(Request $request, ListBillableUnits $units, DescribeActiveCondominium $condominium): Response
    {
        $place = $condominium->handle();
        $currentMonth = $place['current_month'];
        $today = CarbonImmutable::now($place['timezone'])->startOfDay();

        $account = $request->integer('cuenta')
            ? Account::query()->where('type', AccountType::Income)->where('is_active', true)->find($request->integer('cuenta'))
            : Account::query()->where('type', AccountType::Income)->where('is_active', true)->where('code', 'EXTRA')->first();
        $concept = preg_replace('/\s+/u', ' ', trim($request->string('concepto')->toString())) ?? '';
        $month = $this->monthFrom($request->query('mes')) ?? $currentMonth;
        $method = RateMethod::tryFrom($request->string('metodo')->toString());
        $method = $method === RateMethod::ByType ? null : ($method ?? RateMethod::Fixed);
        $amountText = str_replace(',', '.', trim($request->string('monto')->toString()));
        $amount = preg_match(Money::INPUT_PATTERN, $amountText) === 1 ? Money::toMinor($amountText) : 0;
        $due = $request->string('vence')->toString();

        $ready = $account !== null && mb_strlen($concept) >= 3 && mb_strlen($concept) <= 120 && $method !== null && $amount > 0;
        $plan = $ready ? ExtraordinaryPlan::for($account, $concept, $month, $method, $amount, $units->handle()) : null;

        return Inertia::render('condominium/billing/charges/extraordinary', [
            'accounts' => IncomeAccountOptions::get(onlyActive: true),
            'form' => [
                'account_id' => $account?->id,
                'concept' => $concept,
                'month' => $month->format('Y-m'),
                'due_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) === 1 ? $due : '',
                'method' => ($method ?? RateMethod::Fixed)->value,
                'amount' => $amountText,
            ],
            'max_month' => $currentMonth->addMonth()->format('Y-m'),
            'min_due_date' => $today->toDateString(),
            'methods' => [
                ['value' => RateMethod::Fixed->value, 'label' => __('Monto fijo por vivienda')],
                ['value' => RateMethod::Aliquot->value, 'label' => __('Total repartido por alícuota')],
            ],
            'preview' => $plan === null ? null : [
                'rows' => array_map(fn (array $row) => [
                    'id' => $row['id'],
                    'code' => $row['code'],
                    'type_label' => $row['type_label'],
                    'aliquot' => $row['aliquot'],
                    'amount' => $row['amount'],
                    'status' => $row['status'],
                ], $plan->rows),
                'totals' => $plan->totals(),
            ],
        ]);
    }

    public function store(ExtraordinaryChargeRequest $request, IssueExtraordinaryCharges $issue): RedirectResponse
    {
        $batch = $issue->handle($request->account(), $request->issueData(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(
            '{1} Se emitió 1 cargo de :concept.|[2,*] Se emitieron :count cargos de :concept.',
            $batch->charges_count,
            ['count' => $batch->charges_count, 'concept' => $batch->concept],
        )]);

        return to_route('condominium.billing.charges.batches.show', $batch);
    }

    private function monthFrom(mixed $month): ?CarbonImmutable
    {
        if (! is_string($month) || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            return null;
        }

        return CarbonImmutable::parse($month.'-01');
    }
}
