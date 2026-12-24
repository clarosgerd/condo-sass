<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Supplier;
use App\Modules\Billing\Support\Funds;
use App\Modules\Billing\Support\MonthlyReports;
use App\Modules\Billing\Support\ReceiptFiles;
use App\Modules\Billing\Support\Treasuries;
use App\Modules\Staff\Actions\ListCondominiumStaff;
use App\Modules\Tasks\Actions\DescribeTasks;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Tenancy\Sequences;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use SplFileInfo;
use Throwable;

/**
 * EG1 (EGR-01): registra un gasto del condominio. La cuenta tiene que ser de egreso y estar activa;
 * el proveedor, si va, activo. El número sale del correlativo del condominio dentro de la misma
 * transacción, así no se repite ni salta. El comprobante va al disco privado.
 *
 * EG2: un egreso de un gasto fijo lleva el gasto y el mes; uno de esos por mes (sin contar los
 * anulados). El índice único de la base es la última palabra: si otra carga ganó, es un error.
 *
 * RE5: la tarea (EGR-06) tiene que ser del condominio; la persona (PER-10), del personal del
 * condominio, aunque ya no esté activa (el sueldo de un gasto fijo se carga igual).
 */
final class RegisterExpense
{
    public function __construct(
        private readonly Sequences $sequences,
        private readonly TenantContext $tenant,
        private readonly DescribeTasks $tasks,
        private readonly ListCondominiumStaff $staff,
        private readonly DescribeActiveCondominium $condominium,
    ) {}

    /**
     * @param  array{account_id: int, supplier_id?: int|null, task_id?: int|null, staff_member_id?: int|null, spent_on: CarbonImmutable, description: string, amount: int, method: ExpenseMethod, reference?: string|null, invoice_number?: string|null, invoice_nit?: string|null, invoice_authorization?: string|null, receipt?: SplFileInfo|null, receipt_name?: string|null, template_id?: int|null, period?: CarbonImmutable|null, treasury_id?: int|null, fund_id?: int|null}  $data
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

        $taskId = $data['task_id'] ?? null;

        if ($taskId !== null && $this->tasks->handle([$taskId]) === []) {
            throw ValidationException::withMessages(['task_id' => __('Elegí una tarea del condominio.')]);
        }

        $staffId = $data['staff_member_id'] ?? null;

        if ($staffId !== null && ! array_key_exists($staffId, $this->staff->handle(activeOnly: false))) {
            throw ValidationException::withMessages(['staff_member_id' => __('Elegí una persona del personal del condominio.')]);
        }

        // RE4: con la rendición del mes cerrada, sus números no cambian.
        MonthlyReports::assertOpen($data['spent_on'], 'spent_on');

        $receipt = $data['receipt'] ?? null;
        $name = $receipt === null ? null : ($data['receipt_name'] ?? $receipt->getFilename());
        $path = $receipt === null ? null : ReceiptFiles::store($receipt, (string) $name, 'expenses/'.$this->tenant->idOrFail());

        try {
            return DB::transaction(function () use ($data, $account, $supplierId, $taskId, $staffId, $path, $name, $recordedBy): Expense {
                // FO1: pagado con un fondo, que tiene que alcanzar; bloqueado hasta guardar.
                $fundId = $data['fund_id'] ?? null;

                if ($fundId !== null) {
                    $fund = Funds::lockForSpending($fundId, $data['spent_on'], 'fund_id');
                    Funds::assertCovers($fund, $data['amount'], CarbonImmutable::now($this->condominium->handle()['timezone'])->startOfDay(), 'fund_id');
                }

                return Expense::query()->create([
                    'number' => $this->sequences->next('expenses'),
                    'account_id' => $account->id,
                    'supplier_id' => $supplierId,
                    'template_id' => $data['template_id'] ?? null,
                    'period' => isset($data['period']) ? $data['period']->startOfMonth()->toDateString() : null,
                    'task_id' => $taskId,
                    'staff_member_id' => $staffId,
                    'spent_on' => $data['spent_on']->toDateString(),
                    'description' => $data['description'],
                    'amount' => $data['amount'],
                    'method' => $data['method'],
                    'treasury_id' => Treasuries::resolve($data['treasury_id'] ?? null, $data['method']->value)->id,
                    'fund_id' => $fundId,
                    'reference' => $data['reference'] ?? null,
                    'invoice_number' => $data['invoice_number'] ?? null,
                    'invoice_nit' => $data['invoice_nit'] ?? null,
                    'invoice_authorization' => $data['invoice_authorization'] ?? null,
                    'receipt_path' => $path,
                    'receipt_name' => $name,
                    'recorded_by' => $recordedBy,
                ]);
            });
        } catch (Throwable $e) {
            // Sin egreso no queda comprobante suelto.
            ReceiptFiles::delete($path);

            if ($e instanceof UniqueConstraintViolationException && str_contains($e->getMessage(), 'expenses_template_period_unique')) {
                throw ValidationException::withMessages(['template_id' => __('Ese gasto fijo ya está cargado en el mes.')]);
            }

            throw $e;
        }
    }
}
