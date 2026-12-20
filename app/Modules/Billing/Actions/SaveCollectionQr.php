<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Support\ReceiptFiles;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use SplFileInfo;
use Throwable;

/**
 * Bloque U: guarda el QR propio del condominio y su vencimiento. Sin imagen nueva, cambia solo el
 * vencimiento. La imagen anterior se borra; el cambio queda en la auditoría.
 */
final class SaveCollectionQr
{
    public function handle(BankAccount $account, ?SplFileInfo $image, string $extension, ?CarbonImmutable $expiresOn): BankAccount
    {
        if ($image === null && $account->qr_path === null) {
            throw ValidationException::withMessages(['image' => __('Subí la imagen del QR.')]);
        }

        $previous = $account->qr_path;
        $path = $image === null ? $previous : ReceiptFiles::store($image, 'qr.'.$extension, 'collection-qr/'.$account->condominium_id);

        try {
            $account->fill(['qr_path' => $path, 'qr_expires_on' => $expiresOn?->toDateString()]);
            $account->forceFill(['qr_expiry_notified_at' => null])->save();
        } catch (Throwable $e) {
            if ($path !== $previous) {
                ReceiptFiles::delete($path);
            }

            throw $e;
        }

        if ($path !== $previous) {
            ReceiptFiles::delete($previous);
        }

        return $account;
    }
}
