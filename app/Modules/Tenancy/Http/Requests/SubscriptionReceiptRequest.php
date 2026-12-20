<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use App\Modules\Tenancy\Support\SubscriptionAccount;
use App\Modules\Tenancy\Support\SubscriptionReceiptFiles;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * X3: una transferencia del plan, con el comprobante.
 */
final class SubscriptionReceiptRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'amount' => str_replace(',', '.', trim((string) $this->input('amount'))),
            'reference' => trim((string) $this->input('reference')) ?: null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'regex:'.Money::INPUT_PATTERN, 'not_regex:/^0+(\.0+)?$/'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.SubscriptionAccount::today()->toDateString()],
            'reference' => ['nullable', 'string', 'max:100'],
            'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.SubscriptionReceiptFiles::MAX_KB],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['amount' => __('monto'), 'paid_on' => __('fecha de pago'), 'reference' => __('referencia'), 'receipt' => __('comprobante')];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.regex' => __('Un monto como 150 o 150.50.'),
            'amount.not_regex' => __('El monto tiene que ser mayor que cero.'),
            'paid_on.before_or_equal' => __('La fecha de pago no puede ser futura.'),
            'receipt.required' => __('Subí el comprobante: una foto o el PDF del banco.'),
        ];
    }

    /**
     * @return array{amount: int, paid_on: CarbonImmutable, reference: string|null, receipt: UploadedFile, receipt_name: string}
     */
    public function receiptData(): array
    {
        /** @var UploadedFile $file */
        $file = $this->file('receipt');
        $reference = $this->input('reference');

        return [
            'amount' => Money::toMinor($this->string('amount')->toString()),
            'paid_on' => CarbonImmutable::parse($this->string('paid_on')->toString()),
            'reference' => is_string($reference) ? $reference : null,
            'receipt' => $file,
            'receipt_name' => $file->getClientOriginalName(),
        ];
    }
}
