<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * CJ1 (CAJ-03): un traspaso entre cajas. Que sean distintas y activas, el mes abierto y la fecha no
 * futura los controla RegisterTreasuryTransfer.
 */
final class TreasuryTransferRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'amount' => str_replace(',', '.', trim((string) $this->input('amount'))),
            'reference' => trim((string) $this->input('reference')) ?: null,
            'notes' => trim((string) $this->input('notes')) ?: null,
        ]);
    }

    /**
     * @return array<string, list<string|ValidationRule|object>>
     */
    public function rules(): array
    {
        return [
            'from_treasury_id' => ['required', 'integer'],
            'to_treasury_id' => ['required', 'integer', 'different:from_treasury_id'],
            'amount' => ['required', 'regex:'.Money::INPUT_PATTERN, 'not_regex:/^0+(\.0+)?$/'],
            'transferred_on' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
            'receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.ExpenseRequest::RECEIPT_MAX_KB],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'from_treasury_id' => __('caja de origen'),
            'to_treasury_id' => __('caja de destino'),
            'amount' => __('monto'),
            'transferred_on' => __('fecha'),
            'reference' => __('referencia'),
            'notes' => __('notas'),
            'receipt' => __('comprobante'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.regex' => __('Un monto como 150 o 150.50.'),
            'amount.not_regex' => __('El monto tiene que ser mayor que cero.'),
            'to_treasury_id.different' => __('Elegí otra caja: el traspaso va de una a otra.'),
        ];
    }

    /**
     * @return array{from_treasury_id: int, to_treasury_id: int, amount: int, transferred_on: CarbonImmutable, reference: string|null, notes: string|null, receipt: UploadedFile|null, receipt_name: string|null}
     */
    public function transferData(): array
    {
        $receipt = $this->file('receipt');

        return [
            'from_treasury_id' => $this->integer('from_treasury_id'),
            'to_treasury_id' => $this->integer('to_treasury_id'),
            'amount' => Money::toMinor($this->string('amount')->toString()),
            'transferred_on' => CarbonImmutable::createFromFormat('!Y-m-d', $this->string('transferred_on')->toString()) ?: CarbonImmutable::today(),
            'reference' => $this->input('reference'),
            'notes' => $this->input('notes'),
            'receipt' => $receipt instanceof UploadedFile ? $receipt : null,
            'receipt_name' => $receipt instanceof UploadedFile ? $receipt->getClientOriginalName() : null,
        ];
    }
}
