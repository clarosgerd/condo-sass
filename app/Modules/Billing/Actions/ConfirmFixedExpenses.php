<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\ExpenseTemplate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * EG2 (EGR-04): carga como egresos los gastos fijos elegidos de un mes, con el monto y la fecha que
 * revisó la administración. Todo o nada: si uno falla (ya cargado, gasto inactivo), no se carga
 * ninguno y vuelve el motivo.
 */
final class ConfirmFixedExpenses
{
    public function __construct(private readonly RegisterExpense $register) {}

    /**
     * @param  list<array{template_id: int, amount: int, spent_on: CarbonImmutable}>  $items
     * @return list<Expense>
     */
    public function handle(CarbonImmutable $month, array $items, ?int $recordedBy = null): array
    {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => __('Elegí al menos un gasto fijo para cargar.')]);
        }

        $templates = ExpenseTemplate::query()->whereKey(array_column($items, 'template_id'))->get()->keyBy('id');

        return DB::transaction(function () use ($month, $items, $templates, $recordedBy): array {
            $expenses = [];

            foreach ($items as $i => $item) {
                $template = $templates->get($item['template_id']);

                if ($template === null || ! $template->is_active) {
                    throw ValidationException::withMessages(["items.{$i}.template_id" => __('Ese gasto fijo ya no está activo.')]);
                }

                try {
                    $expenses[] = $this->register->handle([
                        'account_id' => $template->account_id,
                        'supplier_id' => $template->supplier_id,
                        'staff_member_id' => $template->staff_member_id,
                        'template_id' => $template->id,
                        'period' => $month,
                        'spent_on' => $item['spent_on'],
                        'description' => $template->description,
                        'amount' => $item['amount'],
                        'method' => $template->method,
                    ], $recordedBy);
                } catch (ValidationException $e) {
                    // El motivo va con la fila: «Sueldo de portería: ese gasto fijo ya está cargado en el mes».
                    throw ValidationException::withMessages(["items.{$i}.template_id" => $template->description.': '.mb_lcfirst((string) collect($e->errors())->flatten()->first())]);
                }
            }

            return $expenses;
        });
    }
}
