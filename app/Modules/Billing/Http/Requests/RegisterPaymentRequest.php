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

/**
 * G1: registro de un abono. Que la unidad reciba cargos lo controla RegisterPayment. La fecha no
 * puede ser futura (en la hora del condominio). El comprobante es opcional: una foto o un PDF.
 */
final class RegisterPaymentRequest extends FormRequest
{
    public const int RECEIPT_MAX_KB = 5_120;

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
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'treasury_id' => ['nullable', 'integer'],
            'amount' => ['required', 'regex:'.Money::INPUT_PATTERN, 'not_regex:/^0+(\.0+)?$/'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->today()->toDateString()],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
            'receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.self::RECEIPT_MAX_KB],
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
            'treasury_id' => __('caja'),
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
        ];
    }

    /**
     * @return array{unit_id: int, method: PaymentMethod, treasury_id: int|null, amount: int, paid_on: CarbonImmutable, reference: string|null, notes: string|null, receipt: UploadedFile|null, receipt_name: string|null}
     */
    public function paymentData(): array
    {
        $receipt = $this->file('receipt');

        return [
            'unit_id' => $this->integer('unit_id'),
            'method' => PaymentMethod::from($this->string('method')->toString()),
            'treasury_id' => $this->filled('treasury_id') ? $this->integer('treasury_id') : null,
            'amount' => Money::toMinor($this->string('amount')->toString()),
            'paid_on' => CarbonImmutable::createFromFormat('!Y-m-d', $this->string('paid_on')->toString()) ?: $this->today(),
            'reference' => $this->input('reference'),
            'notes' => $this->input('notes'),
            'receipt' => $receipt instanceof UploadedFile ? $receipt : null,
            'receipt_name' => $receipt instanceof UploadedFile ? $receipt->getClientOriginalName() : null,
        ];
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now(app(DescribeActiveCondominium::class)->handle()['timezone'])->startOfDay();
    }
}
