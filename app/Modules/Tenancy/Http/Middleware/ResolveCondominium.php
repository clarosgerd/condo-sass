<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Middleware;

use App\Modules\Tenancy\Models\Membership;
use App\Shared\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fija el condominio activo para la web (sesión). Alias de ruta: `condominium`.
 *
 * 1. Toma el condominio de la sesión, si el usuario todavía puede entrar a él: membresía activa y
 *    administradora activa.
 * 2. Si no (sesión vacía, lo sacaron de ese condominio o suspendieron su administradora), pasa al
 *    primer condominio al que sí puede entrar.
 * 3. Si no le queda ninguno, 403. Con `condominium:optional` (pantallas comunes, como el inicio)
 *    sigue sin condominio activo en vez de cortar.
 * 4. Fija el contexto y lo guarda en la sesión; al terminar la petición lo limpia.
 *
 * Va DESPUÉS de los middleware de sesión y autenticación.
 */
final class ResolveCondominium
{
    public const SESSION_KEY = 'condominium_id';

    public const OPTIONAL = 'optional';

    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $user = $request->user();
        abort_if($user === null, 401);

        $usable = Membership::query()->usable()->where('memberships.user_id', $user->getKey());
        $fromSession = (int) $request->session()->get(self::SESSION_KEY, 0);

        $condominiumId = $fromSession !== 0 && (clone $usable)->where('memberships.condominium_id', $fromSession)->exists()
            ? $fromSession
            : (int) $usable->value('memberships.condominium_id');

        if ($condominiumId === 0) {
            abort_if($mode !== self::OPTIONAL, 403, __('No tienes acceso a ningún condominio activo.'));
            $request->session()->forget(self::SESSION_KEY);

            return $next($request);
        }

        $request->session()->put(self::SESSION_KEY, $condominiumId);
        $this->tenant->set($condominiumId);

        // Los roles de spatie quedan cargados en el modelo; si este usuario ya se usó en otro
        // condominio (mismo proceso), se vuelven a leer para el condominio activo.
        $user->unsetRelation('roles')->unsetRelation('permissions');

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->tenant->forget();
    }
}
