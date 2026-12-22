<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Supplier;
use App\Modules\Billing\Support\ReceiptFiles;
use App\Shared\Tenancy\Sequences;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use SplFileInfo;
use Throwable;

/**
 * EG1 (EGR-01): registra un gasto del condominio. La cuenta tiene que ser de egreso y estar activa;
 * el proveedor, si va, activo. El número sale del correlativo del condominio dentro de la misma
 * transacción, así no se repite ni salta. El comprobante va al disco privado.
 */
final class RegisterExpense
{
    public function __construct(
        private readonly Sequences $sequences,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * @param  array{account_id: int, supplier_id?: int|null, spent_on: CarbonImmutable, description: string, amount: int, method: ExpenseMethod, reference?: string|null, invoice_number?: string|null, invoice_nit?: string|null, invoice_authorization?: string|null, receipt?: SplFileInfo|null, receipt_name?: string|null}  $data
     */
    public function handle(array $data, ?int $recordedBy = null): Expense
    {
        if ($data['amount'] <= 0) {
            throw new InvalidArgumentException('El monto de un egreso tiene que ser positivo.');
        }

        $account = Account::query()->find($data['account_id']);

        if ($account === null || $account->type !== AccountType::Expense || ! $account->is_active) {
            throw ValidationException::withMessages(['account_id' => __('Elegí una cuenta de egreso activa.')]);
        }

        $supplierId = $data['supplier_id'] ?? null;

        if ($supplierId !== null && ! Supplier::query()->whereKey($supplierId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['supplier_id' => __('Elegí un proveedor activo.')]);
        }

        $receipt = $data['receipt'] ?? null;
        $name = $receipt === null ? null : ($data['receipt_name'] ?? $receipt->getFilename());
        $path = $receipt === null ? null : ReceiptFiles::store($receipt, (string) $name, 'expenses/'.$this->tenant->idOrFail());

        try {
            return DB::transaction(fn (): Expense => Expense::query()->create([
                'number' => $this->sequences->next('expenses'),
                'account_id' => $account->id,
                'supplier_id' => $supplierId,
                'spent_on' => $data['spent_on']->toDateString(),
                'description' => $data['description'],
                'amount' => $data['amount'],
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'invoice_number' => $data['invoice_number'] ?? null,
                'invoice_nit' => $data['invoice_nit'] ?? null,
                'invoice_authorization' => $data['invoice_authorization'] ?? null,
                'receipt_path' => $path,
                'receipt_name' => $name,
                'recorded_by' => $recordedBy,
            ]));
        } catch (Throwable $e) {
            // Sin egreso no queda comprobante suelto.
            ReceiptFiles::delete($path);

            throw $e;
        }
    }
}
