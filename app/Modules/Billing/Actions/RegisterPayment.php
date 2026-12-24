<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Support\ReceiptFiles;
use App\Modules\Billing\Support\ReceiptNumber;
use App\Modules\Billing\Support\Treasuries;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use SplFileInfo;
use Throwable;

/**
 * G1 (BIL-07): registra el abono de una vivienda (efectivo, transferencia o depósito), con su
 * comprobante si lo hay, y lo asigna a los cargos abiertos más antiguos. Lo que sobra queda a favor.
 * Cada abono lleva su número de recibo (G2).
 *
 * El comprobante va al disco privado: se baja solo con permiso. Llega como archivo común (no como
 * subida HTTP), así la acción sirve igual para la web y la API.
 */
final class RegisterPayment
{
    public const string RECEIPTS_DISK = ReceiptFiles::DISK;

    public function __construct(
        private readonly ListBillableUnits $units,
        private readonly ApplyUnitCredit $credit,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * @param  array{unit_id: int, method: PaymentMethod, amount: int, paid_on: CarbonImmutable, reference?: string|null, notes?: string|null, receipt?: SplFileInfo|null, receipt_name?: string|null, payment_intent_id?: int|null, treasury_id?: int|null}  $data
     */
    public function handle(array $data, ?int $recordedBy = null): Payment
    {
        if ($data['amount'] <= 0) {
            throw new InvalidArgumentException('El monto de un abono tiene que ser positivo.');
        }

        if (! in_array($data['unit_id'], array_column($this->units->handle(), 'id'), true)) {
            throw ValidationException::withMessages(['unit_id' => __('La unidad no recibe cargos en este condominio.')]);
        }

        $receipt = $data['receipt'] ?? null;
        $name = $receipt === null ? null : ($data['receipt_name'] ?? $receipt->getFilename());
        $path = $receipt === null ? null : ReceiptFiles::store($receipt, (string) $name, 'payments/'.$this->tenant->idOrFail());

        try {
            return DB::transaction(function () use ($data, $recordedBy, $name, $path): Payment {
                $payment = Payment::query()->create([
                    // G2: correlativo por condominio, sin repetir ni saltar.
                    'receipt_number' => ReceiptNumber::next($this->tenant->idOrFail()),
                    'unit_id' => $data['unit_id'],
                    'method' => $data['method'],
                    'treasury_id' => Treasuries::resolve($data['treasury_id'] ?? null, $data['method']->value)->id,
                    'amount' => $data['amount'],
                    'paid_on' => $data['paid_on']->toDateString(),
                    'reference' => $data['reference'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'receipt_path' => $path,
                    'receipt_name' => $name,
                    'recorded_by' => $recordedBy,
                    'payment_intent_id' => $data['payment_intent_id'] ?? null,
                ]);

                $this->credit->handle($data['unit_id'], $payment);

                return $payment;
            });
        } catch (Throwable $e) {
            // Sin abono no queda comprobante suelto.
            ReceiptFiles::delete($path);

            throw $e;
        }
    }
}
