<?php

declare(strict_types=1);

namespace App\Modules\Community\Support;

use App\Modules\Billing\Actions\DescribeBankAccount;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;

/**
 * Los datos entre corchetes que el sistema completa solo. Los que faltan (por ejemplo, sin cuenta
 * bancaria cargada) no salen y los escribe la administración. Nunca lleva datos de una persona: el
 * mensaje va a un grupo.
 */
final class MessageData
{
    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly DescribeBankAccount $bank,
    ) {}

    /**
     * @return array<string, string> en minúsculas, sin los corchetes
     */
    public function known(): array
    {
        $place = $this->condominium->handle();
        $today = CarbonImmutable::now($place['timezone']);
        $bank = $this->bank->handle();

        return array_filter([
            'condominio' => $place['name'],
            'mes' => $today->isoFormat('MMMM [de] YYYY'),
            'fecha de hoy' => $today->isoFormat('dddd D [de] MMMM'),
            'banco' => $bank['bank_name'] ?? null,
            'cuenta' => $bank['account_number'] ?? null,
            'titular' => $bank['holder_name'] ?? null,
            'nit' => $bank['holder_document'] ?? null,
            'enlace de pagos' => route('condominium.billing.my-payments.index'),
        ], fn (?string $value): bool => $value !== null && $value !== '');
    }
}
