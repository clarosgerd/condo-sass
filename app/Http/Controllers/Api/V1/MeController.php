<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\MeResource;
use App\Models\User;
use App\Modules\Tenancy\Actions\DescribeMemberships;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;

/**
 * D3: quién soy y en qué condominios puedo entrar.
 */
#[Group('Sesión', weight: 0)]
final class MeController extends Controller
{
    /**
     * Mi usuario y mis condominios.
     *
     * Lista las membresías activas (condominio, roles y viviendas). El `id` del condominio elegido
     * va en `X-Condominium-Id` en las rutas de los módulos.
     */
    public function show(Request $request, DescribeMemberships $memberships): MeResource
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return new MeResource($user, $memberships->handle($user));
    }
}
