<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\UtilityBillStatus;
use App\Modules\Billing\Models\Account;
use App\Modules\Billing\Models\UtilityBill;
use App\Modules\Billing\Models\UtilityMeter;
use App\Modules\Billing\Models\UtilityProvider;
use App\Modules\Billing\Support\Bills\BillReader;
use App\Modules\Billing\Support\Bills\PdfText;
use App\Modules\Billing\Support\Bills\ProviderDetector;
use App\Modules\Billing\Support\Bills\UnreadableBill;
use App\Modules\Billing\Support\Reading;
use App\Modules\Billing\Support\ReceiptFiles;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * SP6: lee una factura subida y deja los datos sugeridos para verificar.
 *
 * - Capa 1: el texto del PDF y la empresa por NIT o nombre.
 * - Capa 2: la IA (BillReader) lee el texto o, si no hay, la imagen.
 * - El número de suministro busca el medidor de SP5: así sale la vivienda y la cuenta.
 * - Sin IA, o si no la pudo leer, queda "cargar a mano" con lo que se haya detectado. Un error de
 *   red o de la API se lanza, para que la cola reintente.
 */
final class ExtractUtilityBill
{
    public function __construct(private readonly BillReader $reader, private readonly DescribeActiveCondominium $condominium) {}

    public function handle(UtilityBill $bill): UtilityBill
    {
        $absolute = Storage::disk(ReceiptFiles::DISK)->path($bill->path);
        $text = $bill->mime === 'application/pdf' ? PdfText::of($absolute) : '';
        $detected = ProviderDetector::detect($text);
        $fields = ['utility_provider_id' => $detected?->id, 'method' => $text === '' ? null : 'native_pdf', 'error' => null];

        if (! $this->reader->available()) {
            return $this->finish($bill, $fields, UtilityBillStatus::Failed, __('La lectura con IA no está configurada: completá los datos.'));
        }

        // SC1: primero las de la ciudad del condominio y las nacionales, como pista para la lectura.
        $city = $this->condominium->handle()['city'];
        $providers = UtilityProvider::query()->where('is_active', true)->orderBy('name')->get()
            ->sortBy(fn (UtilityProvider $provider): int => $city === null || $provider->servesCity($city) ? 0 : 1)
            ->pluck('name')->all();

        try {
            $data = $this->reader->read($absolute, $bill->mime, $text, array_values($providers), $detected?->name);
        } catch (UnreadableBill) {
            return $this->finish($bill, $fields, UtilityBillStatus::Failed, __('No se pudo leer la factura: completá los datos.'));
        }

        $provider = is_string($data['provider'] ?? null)
            ? UtilityProvider::query()->where('name', $data['provider'])->first() ?? $detected
            : $detected;
        $supply = self::text($data['account_number'] ?? null, 60);
        $meter = self::meter($supply, $provider);

        $fields = [
            ...$fields,
            'method' => 'ai',
            'extracted' => $data,
            'utility_provider_id' => $provider?->id,
            'supply_number' => $supply,
            'unit_id' => $meter?->unit_id,
            'account_id' => $meter->account_id ?? self::account($provider)?->id,
            'period' => self::month($data['billing_period'] ?? null),
            'previous' => self::reading($data['previous_reading'] ?? null),
            'current' => self::reading($data['current_reading'] ?? null),
            'amount' => self::money($data['total_amount_bs'] ?? null),
            'due_date' => self::date($data['due_date'] ?? null),
        ];

        return $this->finish($bill, $fields, UtilityBillStatus::Extracted, null);
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function finish(UtilityBill $bill, array $fields, UtilityBillStatus $status, ?string $error): UtilityBill
    {
        $bill->forceFill([...$fields, 'status' => $status, 'error' => $error])->save();

        return $bill;
    }

    /** El medidor activo con ese número; si hay varios, el de la empresa leída. */
    private static function meter(?string $supply, ?UtilityProvider $provider): ?UtilityMeter
    {
        if ($supply === null || ($key = self::key($supply)) === '') {
            return null;
        }

        $matches = UtilityMeter::query()->where('is_active', true)->whereNotNull('supply_number')->get()
            ->filter(fn (UtilityMeter $meter): bool => self::key((string) $meter->supply_number) === $key);

        return $matches->firstWhere('utility_provider_id', $provider?->id) ?? $matches->first();
    }

    /** Sin medidor: la única cuenta activa de ese servicio, si hay una sola. */
    private static function account(?UtilityProvider $provider): ?Account
    {
        if ($provider === null) {
            return null;
        }

        $accounts = Account::query()->where('type', AccountType::Income)->where('is_active', true)
            ->where('service_type', $provider->service_type->value)->limit(2)->get();

        return $accounts->count() === 1 ? $accounts->first() : null;
    }

    /** "123-456 7" y "1234567" son el mismo suministro. */
    private static function key(string $supply): string
    {
        return mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '', $supply));
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private static function month(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', trim($value), $match) === 1
            ? $match[1].'-'.$match[2].'-01'
            : null;
    }

    private static function date(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value)) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', trim($value));

        return $date instanceof CarbonImmutable && $date->format('Y-m-d') === trim($value) ? $date->toDateString() : null;
    }

    private static function reading(mixed $value): ?string
    {
        if (! is_int($value) && ! is_float($value)) {
            return null;
        }

        $thousandths = Reading::parse(number_format((float) $value, 3, '.', ''));

        return is_int($thousandths) ? Reading::format($thousandths) : null;
    }

    private static function money(mixed $value): ?int
    {
        if (! is_int($value) && ! is_float($value) || $value < 0) {
            return null;
        }

        $amount = number_format((float) $value, 2, '.', '');

        return preg_match(Money::INPUT_PATTERN, $amount) === 1 ? Money::toMinor($amount) : null;
    }
}
