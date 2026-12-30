<?php

declare(strict_types=1);

namespace App\Modules\Billing\Jobs;

use App\Modules\Billing\Actions\ExtractUtilityBill;
use App\Modules\Billing\Enums\UtilityBillStatus;
use App\Modules\Billing\Models\UtilityBill;
use App\Shared\Jobs\TenantAwareJob;
use Throwable;

/**
 * SP6: lee una factura subida en la cola, dentro de su condominio. Si la IA no responde (red, 5xx,
 * límite), reintenta; al final queda para cargar a mano.
 */
final class ProcessUtilityBill extends TenantAwareJob
{
    public int $tries = 3;

    public int $timeout = 600;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $billId) {}

    public function handle(ExtractUtilityBill $extract): void
    {
        $bill = UtilityBill::query()->find($this->billId);

        if ($bill !== null && $bill->status === UtilityBillStatus::Pending) {
            $extract->handle($bill);
        }
    }

    public function failed(?Throwable $exception): void
    {
        // Solo el tipo de error: el mensaje puede traer datos del proveedor de la IA.
        UtilityBill::withoutGlobalScopes()->whereKey($this->billId)->where('status', UtilityBillStatus::Pending->value)->update([
            'status' => UtilityBillStatus::Failed->value,
            'error' => __('No se pudo leer la factura: completá los datos.').($exception === null ? '' : ' ('.class_basename($exception).')'),
            'updated_at' => now(),
        ]);
    }
}
