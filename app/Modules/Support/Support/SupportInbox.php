<?php

declare(strict_types=1);

namespace App\Modules\Support\Support;

use App\Modules\Support\Notifications\SupportInboxNotice;
use Illuminate\Support\Facades\Notification;

/**
 * @internal SP1 (PLT-08): el buzón de soporte de la plataforma (SUPPORT_EMAIL). Sin dirección no se manda
 * nada: el pedido igual queda en el panel del superadmin.
 */
final class SupportInbox
{
    public static function address(): ?string
    {
        $address = trim((string) config('support.email'));

        return filter_var($address, FILTER_VALIDATE_EMAIL) === false ? null : $address;
    }

    public static function send(SupportInboxNotice $notice): void
    {
        $address = self::address();

        if ($address !== null) {
            Notification::route('mail', $address)->notify($notice);
        }
    }
}
