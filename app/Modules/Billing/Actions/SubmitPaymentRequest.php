<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\PaymentRequest;
use App\Modules\Billing\Support\BillingNotices;
use App\Modules\Billing\Support\ReceiptFiles;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use SplFileInfo;
use Throwable;

/**
 * G3 (BIL-08): un residente avisa que pagó una de sus unidades, con el comprobante. Queda pendiente
 * hasta que la administración la apruebe o la rechace.
 */
final class SubmitPaymentRequest
{
    public function __construct(
        private readonly ListResidentUnits $units,
        private readonly TenantContext $tenant,
        private readonly BillingNotices $notices,
    ) {}

    /**
     * @param  array{unit_id: int, method: PaymentMethod, amount: int, paid_on: CarbonImmutable, reference?: string|null, notes?: string|null, receipt: SplFileInfo, receipt_name: string}  $data
     */
    public function handle(int $userId, array $data): PaymentRequest
    {
        if ($data['amount'] <= 0) {
            throw new InvalidArgumentException('El monto tiene que ser positivo.');
        }

        if (! in_array($data['method'], PaymentMethod::remote(), true)) {
            throw ValidationException::withMessages(['method' => __('Avisá un pago por transferencia, depósito o QR.')]);
        }

        if (! $this->units->includes($userId, $data['unit_id'])) {
            throw ValidationException::withMessages(['unit_id' => __('Solo podés avisar pagos de tus unidades.')]);
        }

        $path = ReceiptFiles::store($data['receipt'], $data['receipt_name'], 'payment-requests/'.$this->tenant->idOrFail());

        try {
            $request = PaymentRequest::query()->create([
                'unit_id' => $data['unit_id'],
                'submitted_by' => $userId,
                'method' => $data['method'],
                'amount' => $data['amount'],
                'paid_on' => $data['paid_on']->toDateString(),
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'receipt_path' => $path,
                'receipt_name' => $data['receipt_name'],
            ]);
        } catch (Throwable $e) {
            ReceiptFiles::delete($path);

            throw $e;
        }

        // J2: aviso a quienes cobran.
        $this->notices->paymentRequestSubmitted($request);

        return $request;
    }
}
