<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\TreasuryTransfer;
use App\Modules\Billing\Support\MonthlyReports;
use App\Modules\Billing\Support\ReceiptFiles;
use App\Modules\Billing\Support\Treasuries;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SplFileInfo;
use Throwable;

/**
 * CJ1 (CAJ-03): un traspaso entre dos cajas activas (depositar el efectivo en el banco, retirar para
 * la caja chica), con su comprobante si lo hay. En un mes abierto y sin fecha futura. Si la caja de
 * origen queda en negativo no se bloquea: la pantalla lo avisa.
 */
final class RegisterTreasuryTransfer
{
    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * @param  array{from_treasury_id: int, to_treasury_id: int, amount: int, transferred_on: CarbonImmutable, reference?: string|null, notes?: string|null, receipt?: SplFileInfo|null, receipt_name?: string|null}  $data
     */
    public function handle(array $data, ?int $recordedBy = null): TreasuryTransfer
    {
        $from = Treasuries::resolve($data['from_treasury_id'], 'cash', 'from_treasury_id');
        $to = Treasuries::resolve($data['to_treasury_id'], 'cash', 'to_treasury_id');

        if ($from->id === $to->id) {
            throw ValidationException::withMessages(['to_treasury_id' => __('Elegí otra caja: el traspaso va de una a otra.')]);
        }

        if ($data['amount'] <= 0) {
            throw ValidationException::withMessages(['amount' => __('El monto tiene que ser positivo.')]);
        }

        if ($data['transferred_on']->greaterThan(CarbonImmutable::now($this->condominium->handle()['timezone'])->startOfDay())) {
            throw ValidationException::withMessages(['transferred_on' => __('La fecha no puede ser futura.')]);
        }

        MonthlyReports::assertOpen($data['transferred_on'], 'transferred_on');

        $receipt = $data['receipt'] ?? null;
        $name = $receipt === null ? null : ($data['receipt_name'] ?? $receipt->getFilename());
        $path = $receipt === null ? null : ReceiptFiles::store($receipt, (string) $name, 'transfers/'.$this->tenant->idOrFail());

        try {
            return DB::transaction(fn (): TreasuryTransfer => TreasuryTransfer::query()->create([
                'from_treasury_id' => $from->id,
                'to_treasury_id' => $to->id,
                'amount' => $data['amount'],
                'transferred_on' => $data['transferred_on']->toDateString(),
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'receipt_path' => $path,
                'receipt_name' => $name,
                'recorded_by' => $recordedBy,
            ]));
        } catch (Throwable $e) {
            ReceiptFiles::delete($path);

            throw $e;
        }
    }
}
