<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\LateFee;
use App\Modules\Billing\Models\LateFeeRule;
use App\Modules\Billing\Notifications\LateFeeReminder;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListBillingContacts;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * H2 (BIL-12): el proceso diario de mora del condominio activo.
 *
 * 1. Para cada regla activa, cada cargo impago de su cuenta que venció hace más de los días de gracia
 *    genera su multa: un cargo aparte en la cuenta de multas, del mes en curso y que vence hoy.
 *    Las multas no generan multas.
 * 2. A cada unidad con multas nuevas se le manda un recordatorio a su responsable de pago.
 *
 * Idempotente: un cargo genera a lo sumo una multa (late_fees.charge_id es único y el cargo se
 * bloquea mientras se decide) y cada multa se avisa una sola vez (notified_at). Correrlo dos veces
 * el mismo día no duplica nada.
 */
final class ApplyLateFees
{
    public function __construct(
        private readonly CreateCharge $create,
        private readonly ListBillingContacts $contacts,
        private readonly DescribeUnits $units,
        private readonly DescribeActiveCondominium $condominium,
    ) {}

    /**
     * @return array{fees: int, reminders: int}
     */
    public function handle(?CarbonImmutable $today = null): array
    {
        $place = $this->condominium->handle();
        $today = ($today ?? CarbonImmutable::now($place['timezone']))->startOfDay();
        $fees = 0;

        $rules = LateFeeRule::query()->where('is_active', true)->with(['account', 'feeAccount'])->get();

        foreach ($rules as $rule) {
            if (! $rule->feeAccount->is_active) {
                continue;
            }

            $overdue = Charge::query()
                ->where('account_id', $rule->account_id)
                ->whereIn('status', [ChargeStatus::Pending, ChargeStatus::Partial])
                ->where('due_date', '<', $today->subDays($rule->grace_days)->toDateString())
                ->whereNotIn('id', LateFee::query()->select('charge_id'))
                ->whereNotIn('id', LateFee::query()->select('fee_charge_id'))
                ->orderBy('due_date')->orderBy('id')
                ->pluck('id');

            foreach ($overdue as $chargeId) {
                $fees += $this->applyOne($rule, (int) $chargeId, $today) ? 1 : 0;
            }
        }

        return ['fees' => $fees, 'reminders' => $this->remind($place['name'], $place['currency'])];
    }

    private function applyOne(LateFeeRule $rule, int $chargeId, CarbonImmutable $today): bool
    {
        try {
            return DB::transaction(function () use ($rule, $chargeId, $today): bool {
                // Bloqueado: dos corridas a la vez no deciden sobre el mismo cargo.
                $charge = Charge::query()->lockForUpdate()->find($chargeId);

                if ($charge === null || ! in_array($charge->status, [ChargeStatus::Pending, ChargeStatus::Partial], true)
                    || LateFee::query()->where('charge_id', $chargeId)->exists()) {
                    return false;
                }

                $amount = $rule->feeFor($charge->balance());

                if ($amount <= 0) {
                    return false;
                }

                $fee = $this->create->handle($rule->feeAccount, [
                    'unit_id' => $charge->unit_id,
                    'concept' => __('Mora: :concept', ['concept' => $charge->concept]),
                    'amount' => $amount,
                    'period' => $today->startOfMonth(),
                    'due_date' => $today,
                ]);

                LateFee::query()->create([
                    'charge_id' => $charge->id,
                    'fee_charge_id' => $fee->id,
                    'rule_id' => $rule->id,
                    'applied_on' => $today->toDateString(),
                ]);

                return true;
            });
        } catch (ValidationException) {
            // La unidad dejó de recibir cargos (inactiva, de otro tipo): sin multa.
            return false;
        }
    }

    /** Un correo por unidad con sus multas sin avisar. */
    private function remind(string $condominium, string $currency): int
    {
        $pending = LateFee::query()->whereNull('notified_at')->with(['charge', 'feeCharge'])->orderBy('id')->get()
            ->groupBy(fn (LateFee $fee) => $fee->charge->unit_id);

        if ($pending->isEmpty()) {
            return 0;
        }

        $unitIds = array_values(array_map('intval', $pending->keys()->all()));
        $contacts = $this->contacts->handle($unitIds);
        $described = $this->units->handle($unitIds);
        $sent = 0;

        foreach ($pending as $unitId => $fees) {
            $user = $contacts[$unitId] ?? null;

            if ($user !== null) {
                $debt = (int) Charge::query()->where('unit_id', $unitId)
                    ->whereIn('status', [ChargeStatus::Pending, ChargeStatus::Partial])
                    ->sum(DB::raw('amount - paid_amount'));

                $user->notify(new LateFeeReminder(
                    condominium: $condominium,
                    unit: $described[$unitId]['code'] ?? '—',
                    fees: array_values($fees->map(fn (LateFee $fee) => [
                        'concept' => $fee->charge->concept,
                        'due_date' => $fee->charge->due_date->format('d/m/Y'),
                        'amount' => Money::format($fee->feeCharge->amount, $currency),
                    ])->all()),
                    debt: Money::format($debt, $currency),
                    url: route('condominium.billing.my-payments.index'),
                ));
                $sent++;
            }

            // Sin responsable de pago no hay a quién avisar: igual queda marcado, así no se reintenta.
            LateFee::query()->whereKey($fees->modelKeys())->update(['notified_at' => now()]);
        }

        return $sent;
    }
}
