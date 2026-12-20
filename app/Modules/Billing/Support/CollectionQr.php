<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\BankAccount;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @internal Bloque U: el QR propio del condominio activo. Los residentes lo ven solo si no venció
 * (vale hasta el final de `qr_expires_on`, en la hora del condominio); la administración, siempre.
 */
final class CollectionQr
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->condominium->handle()['timezone'])->startOfDay();
    }

    public function isExpired(BankAccount $account): bool
    {
        return $account->qr_expires_on !== null && $account->qr_expires_on->toDateString() < $this->today()->toDateString();
    }

    /** La cuenta con un QR que los residentes pueden usar hoy, o null. */
    public function usable(): ?BankAccount
    {
        $account = BankAccount::query()->whereNotNull('qr_path')->first();

        return $account === null || $this->isExpired($account) ? null : $account;
    }

    public static function stream(?BankAccount $account): StreamedResponse
    {
        abort_if($account?->qr_path === null || ! Storage::disk(ReceiptFiles::DISK)->exists($account->qr_path), 404);

        return Storage::disk(ReceiptFiles::DISK)->response(
            $account->qr_path,
            'qr-de-cobro.'.pathinfo($account->qr_path, PATHINFO_EXTENSION),
            ['X-Content-Type-Options' => 'nosniff'],
        );
    }
}
