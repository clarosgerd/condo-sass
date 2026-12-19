<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * D5: plataforma del dispositivo que recibe notificaciones push (FCM cubre las tres).
 */
enum DevicePlatform: string
{
    case Android = 'android';
    case Ios = 'ios';
    case Web = 'web';
}
