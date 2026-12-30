<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Models\Account;
use App\Shared\Money\Money;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * SP5: las lecturas de un mes cargadas a mano (una fila por vivienda), con el precio por unidad de
 * consumo. Cada fila se valida como una de la planilla de F4 (ImportConsumption).
 */
final class UtilityReadingsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $price = trim((string) $this->input('unit_price'));
        $this->merge(['unit_price' => $price === '' ? null : str_replace(',', '.', $price)]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('condominium_id', app(TenantContext::class)->idOrFail())->whereNotNull('service_type')],
            'period' => ['required', 'date_format:Y-m'],
            'unit_price' => ['nullable', 'regex:'.Money::INPUT_PATTERN],
            'readings' => ['required', 'array', 'max:2000'],
            'readings.*.unit_id' => ['required', 'integer', 'distinct'],
            'readings.*.previous' => ['nullable', 'string', 'max:20'],
            'readings.*.current' => ['nullable', 'string', 'max:20'],
            'readings.*.amount' => ['nullable', 'string', 'max:20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['unit_price.regex' => __('Un precio como 8 o 8.50.')];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['account_id' => __('cuenta'), 'period' => __('mes'), 'unit_price' => __('precio por unidad')];
    }

    public function account(): Account
    {
        return Account::query()->findOrFail($this->integer('account_id'));
    }

    public function period(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('period')->toString().'-01');
    }

    public function unitPrice(): ?int
    {
        return $this->filled('unit_price') ? Money::toMinor($this->string('unit_price')->toString()) : null;
    }

    /**
     * Las filas con algo cargado (lectura actual o monto); las vacías no se cobran.
     *
     * @return list<array{unit_id: int, previous: string|null, current: string|null, amount: string|null}>
     */
    public function readings(): array
    {
        /** @var list<array{unit_id: int|string, previous?: string|null, current?: string|null, amount?: string|null}> $rows */
        $rows = $this->validated('readings');
        $filled = [];

        foreach ($rows as $row) {
            $value = fn (string $key): ?string => isset($row[$key]) && trim((string) $row[$key]) !== '' ? trim((string) $row[$key]) : null;

            if ($value('current') === null && $value('amount') === null) {
                continue;
            }

            $filled[] = ['unit_id' => (int) $row['unit_id'], 'previous' => $value('previous'), 'current' => $value('current'), 'amount' => $value('amount')];
        }

        return $filled;
    }
}
