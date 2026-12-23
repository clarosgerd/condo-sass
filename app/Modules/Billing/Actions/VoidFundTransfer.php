<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Fund;
use App\Modules\Billing\Models\FundTransfer;
use App\Modules\Billing\Support\Funds;
use App\Modules\Billing\Support\MonthlyReports;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * FO1 (FON-04): se anula un movimiento entre un fondo y el saldo libre, con motivo, mientras su mes
 * esté abierto. Anular lo que se apartó no puede dejar el fondo en negativo.
 */
final class VoidFundTransfer
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    public function handle(FundTransfer $transfer, string $reason, ?int $voidedBy = null): FundTransfer
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('Contá por qué se anula.')]);
        }

        $today = CarbonImmutable::now($this->condominium->handle()['timezone'])->startOfDay();

        return DB::transaction(function () use ($transfer, $reason, $voidedBy, $today): FundTransfer {
            $fund = Fund::query()->whereKey($transfer->fund_id)->lockForUpdate()->firstOrFail();
            $transfer = FundTransfer::query()->lockForUpdate()->findOrFail($transfer->id);

            if ($transfer->voided_at !== null) {
                throw ValidationException::withMessages(['reason' => __('Ese movimiento ya está anulado.')]);
            }

            MonthlyReports::assertOpen($transfer->transferred_on, 'reason');

            if ($transfer->direction === 'in') {
                Funds::assertCovers($fund, $transfer->amount, $today, 'reason');
            }

            $transfer->forceFill(['voided_at' => now(), 'voided_by' => $voidedBy, 'void_reason' => mb_substr($reason, 0, 255)])->save();

            return $transfer;
        });
    }
}
