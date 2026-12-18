<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Resources;

use App\Modules\Tenancy\Actions\DescribeActiveCondominium;

/**
 * @internal I1: un monto en la API, como pide 04-api-movil: `{"amount": centavos, "currency": "BOB"}`.
 */
final class Amount
{
    /**
     * @return array{amount: int, currency: string}
     */
    public static function of(int $amount): array
    {
        return ['amount' => $amount, 'currency' => app(DescribeActiveCondominium::class)->handle()['currency']];
    }
}
