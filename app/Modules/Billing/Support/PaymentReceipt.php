<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentAllocation;
use App\Modules\Billing\Models\Refund;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Shared\Money\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as Document;

/**
 * @internal G2 (BIL-09): lo que va en el recibo de un abono (la vista billing::receipts.payment).
 *
 * Muestra a qué cargos fue el abono hasta hoy y lo que queda a favor; el total es siempre el monto
 * del abono. Quien paga es el contacto de cobranza de la unidad; si no tiene, se nombra la unidad.
 */
final class PaymentReceipt
{
    public const string VIEW = 'billing::receipts.payment';

    /**
     * El recibo en PDF (A5). Solo con las letras que usa (pesa decenas de KB, no casi un mega), y con
     * los temporales en storage/framework: la carpeta temporal del sistema no siempre se puede
     * escribir desde el servidor web.
     */
    public static function pdf(Payment $payment): Document
    {
        // Las opciones van antes del papel: setPaper arma el lienzo con la carpeta temporal de ese momento.
        return Pdf::setOption(['isFontSubsettingEnabled' => true, 'tempDir' => storage_path('framework')])
            ->loadView(self::VIEW, self::data($payment))
            ->setPaper('a5', 'portrait');
    }

    /**
     * @return array<string, mixed>
     */
    public static function data(Payment $payment): array
    {
        $payment->loadMissing(['allocations.charge.account:id,code', 'recorder:id,name', 'refunds']);
        $place = app(DescribeActiveCondominium::class)->handle();
        $currency = $place['currency'];
        $unit = app(DescribeUnits::class)->handle([$payment->unit_id])[$payment->unit_id] ?? null;
        $left = $payment->amount - (int) $payment->allocations->sum('amount') - (int) $payment->refunds->sum('amount');

        return [
            'number' => $payment->receiptLabel(),
            'condominium' => ['name' => $place['name'], 'address' => $place['address']],
            'payer' => $unit['billing_contact'] ?? null,
            'unit' => $unit['code'] ?? '—',
            'unitType' => $unit['type_label'] ?? null,
            'amount' => Money::format($payment->amount, $currency),
            'paidOn' => $payment->paid_on->format('d/m/Y'),
            'method' => $payment->method->label(),
            'reference' => $payment->reference,
            'lines' => array_values($payment->allocations->sortBy('id')->map(fn (PaymentAllocation $allocation) => [
                'account' => $allocation->charge->account->code,
                'concept' => $allocation->charge->concept,
                'period' => $allocation->charge->period->format('m/Y'),
                'amount' => Money::format($allocation->amount, $currency),
            ])->all()),
            // G4: lo devuelto sale del saldo a favor; el total sigue siendo el monto del abono.
            'refunds' => array_values($payment->refunds->sortBy('id')->map(fn (Refund $refund) => [
                'date' => $refund->refunded_on->format('d/m/Y'),
                'reason' => $refund->reason,
                'amount' => Money::format($refund->amount, $currency),
            ])->all()),
            'credit' => $left > 0 ? Money::format($left, $currency) : null,
            'recordedAt' => $payment->created_at?->setTimezone($place['timezone'])->format('d/m/Y H:i') ?? '—',
            'recordedBy' => $payment->recorder?->name,
        ];
    }
}
