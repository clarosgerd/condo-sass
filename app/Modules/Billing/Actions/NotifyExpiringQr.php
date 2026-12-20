<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\BankAccount;
use App\Modules\Billing\Support\BillingNotices;
use App\Modules\Billing\Support\CollectionQr;
use Carbon\CarbonImmutable;

/**
 * Bloque U: avisa a quienes cobran que el QR del condominio activo está por vencer, una vez por
 * vencimiento. Si ya venció sin aviso, avisa igual: los residentes dejaron de verlo.
 */
final class NotifyExpiringQr
{
    public const int DAYS_BEFORE = 7;

    public function __construct(
        private readonly CollectionQr $qr,
        private readonly BillingNotices $notices,
    ) {}

    /** @return bool si mandó el aviso */
    public function handle(): bool
    {
        $account = BankAccount::query()
            ->whereNotNull('qr_path')
            ->whereNull('qr_expiry_notified_at')
            ->where('qr_expires_on', '<=', $this->qr->today()->addDays(self::DAYS_BEFORE)->toDateString())
            ->first();

        if ($account?->qr_expires_on === null) {
            return false;
        }

        $account->forceFill(['qr_expiry_notified_at' => CarbonImmutable::now()])->save();
        $this->notices->collectionQrExpiring($account->qr_expires_on, $this->qr->isExpired($account));

        return true;
    }
}
