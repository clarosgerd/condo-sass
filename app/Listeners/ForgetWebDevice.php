<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Http\Controllers\Settings\WebDeviceController;
use App\Models\User;
use Illuminate\Auth\Events\Logout;

/**
 * Push web: al cerrar sesión, ese navegador deja de recibir avisos. Si la sesión solo venció, sigue
 * recibiéndolos: para eso los activó.
 */
final class ForgetWebDevice
{
    public function handle(Logout $event): void
    {
        $request = request();

        if (! $event->user instanceof User || ! $request->hasSession()) {
            return;
        }

        $event->user->deviceTokens()->whereKey($request->session()->pull(WebDeviceController::SESSION_KEY))->delete();
    }
}
