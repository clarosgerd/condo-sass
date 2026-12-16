<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Middleware;

use App\Modules\Tenancy\Models\Membership;
use App\Shared\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * D4: condominio activo en la API. No hay sesión: la app manda `X-Condominium-Id` en cada
 * petición (04-api-movil.md §3). Si falta, no es un id o el usuario no tiene una membresía
 * utilizable ahí (activa, de una administradora activa), responde 403.
 *
 * El contexto vale solo para esta petición: al terminar vuelve el que había.
 *
 * Va DESPUÉS de `auth:sanctum` y antes de resolver los modelos de la ruta.
 */
final class ResolveApiCondominium
{
    public const HEADER = 'X-Condominium-Id';

    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_if($user === null, 401);

        $header = trim((string) $request->header(self::HEADER, ''));
        abort_if($header === '', 403, __('Falta el encabezado :header con el condominio.', ['header' => self::HEADER]));
        abort_unless(ctype_digit($header) && (int) $header > 0, 403, __('El condominio indicado no es válido.'));

        $condominiumId = (int) $header;
        $allowed = Membership::query()->usable()
            ->where('memberships.user_id', $user->getKey())
            ->where('memberships.condominium_id', $condominiumId)
            ->exists();

        abort_unless($allowed, 403, __('No tenés acceso a ese condominio.'));

        /** @var Response */
        return $this->tenant->run($condominiumId, function () use ($request, $next, $user): Response {
            // Los roles de spatie quedan cargados en el modelo; se leen para este condominio.
            $user->unsetRelation('roles')->unsetRelation('permissions');

            return $next($request);
        });
    }
}
