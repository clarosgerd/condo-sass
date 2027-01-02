<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Modules\Tenancy\Support\PublicDemo;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * LP2: las cuentas de la Demo las comparte todo el que la prueba. No cambian el nombre, el correo ni
 * la contraseña, no se borran, no activan la verificación en dos pasos ni passkeys (dejarían afuera a
 * los demás) y no registran el celular para los avisos (le llegarían los de otros visitantes).
 */
final class BlockDemoAccountChanges
{
    /** Rutas que cambian la cuenta, incluidas las de Fortify. */
    public const array ROUTES = [
        'profile.update',
        'profile.destroy',
        'user-password.update',
        'two-factor.enable',
        'two-factor.confirm',
        'two-factor.disable',
        'two-factor.regenerate-recovery-codes',
        'passkey.store',
        'passkey.destroy',
        'notifications.device.store',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (PublicDemo::isDemoUser($request->user()) && in_array($request->route()?->getName(), self::ROUTES, true)) {
            $message = __('En la demo no se cambia la cuenta: la usa todo el que la prueba.');

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], Response::HTTP_FORBIDDEN);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

            return back(Response::HTTP_SEE_OTHER);
        }

        return $next($request);
    }
}
