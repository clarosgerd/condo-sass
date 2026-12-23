<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\FundTransfer;
use App\Modules\Billing\Support\Funds;
use App\Modules\Billing\Support\MonthlyReports;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * FO1 (FON-04): aparta plata del saldo libre a un fondo (`in`) o la devuelve (`out`), con motivo, en
 * un mes abierto y sin fecha futura. Devolver no puede dejar el fondo en negativo; apartar sí puede
 * dejar el saldo libre en negativo: se avisa en la pantalla, no se bloquea.
 */
final class RegisterFundTransfer
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    /**
     * @param  array{fund_id: int, direction: 'in'|'out', amount: int, transferred_on: CarbonImmutable, reason: string}  $data
     */
    public function handle(array $data, ?int $recordedBy = null): FundTransfer
    {
        $today = CarbonImmutable::now($this->condominium->handle()['timezone'])->startOfDay();
        $reason = trim($data['reason']);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('Contá para qué es el movimiento.')]);
        }

        if ($data['amount'] <= 0) {
            throw ValidationException::withMessages(['amount' => __('El monto tiene que ser positivo.')]);
        }

        if ($data['transferred_on']->greaterThan($today)) {
            throw ValidationException::withMessages(['transferred_on' => __('La fecha no puede ser futura.')]);
        }

        MonthlyReports::assertOpen($data['transferred_on'], 'transferred_on');

        return DB::transaction(function () use ($data, $reason, $recordedBy, $today): FundTransfer {
            $fund = Funds::lockForSpending($data['fund_id'], $data['transferred_on'], 'fund_id');

            if ($data['direction'] === 'out') {
                Funds::assertCovers($fund, $data['amount'], $today, 'amount');
            }

            return FundTransfer::query()->create([
                'fund_id' => $fund->id,
                'direction' => $data['direction'],
                'amount' => $data['amount'],
                'transferred_on' => $data['transferred_on']->toDateString(),
                'reason' => mb_substr($reason, 0, 500),
                'recorded_by' => $recordedBy,
            ]);
        });
    }
}
