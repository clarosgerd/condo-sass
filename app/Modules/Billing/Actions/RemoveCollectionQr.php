<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Support\ReceiptFiles;

/**
 * Bloque U: saca el QR propio del condominio. Los residentes siguen viendo la cuenta bancaria.
 */
final class RemoveCollectionQr
{
    public function handle(BankAccount $account): void
    {
        $path = $account->qr_path;

        $account->fill(['qr_path' => null, 'qr_expires_on' => null]);
        $account->forceFill(['qr_expiry_notified_at' => null])->save();

        ReceiptFiles::delete($path);
    }
}
