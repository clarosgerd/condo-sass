<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Enums\PaymentMethod;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * G3: el residente avisa que pagó. El comprobante es obligatorio y la forma de pago es transferencia,
 * depósito o QR. Que la unidad sea suya lo controla SubmitPaymentRequest.
 */
final class PaymentRequestSubmission extends FormRequest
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
            'unit_id' => ['required', 'integer'],
            'method' => ['required', Rule::in(array_map(fn (PaymentMethod $method) => $method->value, PaymentMethod::remote()))],
            'amount' => ['required', 'regex:'.Money::INPUT_PATTERN, 'not_regex:/^0+(\.0+)?$/'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->today()->toDateString()],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
            'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.RegisterPaymentRequest::RECEIPT_MAX_KB],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'unit_id' => __('unidad'),
            'method' => __('forma de pago'),
            'amount' => __('monto'),
            'paid_on' => __('fecha de pago'),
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
            'paid_on.before_or_equal' => __('La fecha de pago no puede ser futura.'),
            'receipt.required' => __('Subí el comprobante: una foto o el PDF del banco.'),
        ];
    }

    /**
     * @return array{unit_id: int, method: PaymentMethod, amount: int, paid_on: CarbonImmutable, reference: string|null, notes: string|null, receipt: UploadedFile, receipt_name: string}
     */
    public function submissionData(): array
    {
        $receipt = $this->file('receipt');

        if (! $receipt instanceof UploadedFile) {
            throw ValidationException::withMessages(['receipt' => __('Subí el comprobante: una foto o el PDF del banco.')]);
        }

        return [
            'unit_id' => $this->integer('unit_id'),
            'method' => PaymentMethod::from($this->string('method')->toString()),
            'amount' => Money::toMinor($this->string('amount')->toString()),
            'paid_on' => CarbonImmutable::createFromFormat('!Y-m-d', $this->string('paid_on')->toString()) ?: $this->today(),
            'reference' => $this->input('reference'),
            'notes' => $this->input('notes'),
            'receipt' => $receipt,
            'receipt_name' => $receipt->getClientOriginalName(),
        ];
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now(app(DescribeActiveCondominium::class)->handle()['timezone'])->startOfDay();
    }
}
