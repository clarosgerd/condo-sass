<?php

declare(strict_types=1);

namespace App\Notifications\Push;

use App\Models\User;

/**
 * J2: un aviso que también sale por push.
 */
interface HasPush
{
    public function toPush(User $notifiable): PushMessage;
}
