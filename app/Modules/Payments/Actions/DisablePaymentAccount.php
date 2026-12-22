<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Models\PaymentAccount;
use Illuminate\Support\Facades\DB;

/**
 * Y2: deja de cobrar por QR automático. La cuenta no se borra: los QR que generó se siguen
 * consultando con ella hasta cerrarse.
 */
final class DisablePaymentAccount
{
    public function handle(bool $platform = false): int
    {
        return DB::transaction(fn (): int => ($platform ? PaymentAccount::platform() : PaymentAccount::query())
            ->where('is_active', true)->lockForUpdate()->get()
            ->each(fn (PaymentAccount $account) => $account->update(['is_active' => false]))
            ->count());
    }
}
