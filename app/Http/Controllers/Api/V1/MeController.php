<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\DeleteAccountRequest;
use App\Http\Resources\Api\V1\MeResource;
use App\Models\User;
use App\Modules\Tenancy\Actions\DeleteAccount;
use App\Modules\Tenancy\Actions\DescribeMemberships;
use App\Modules\Tenancy\Exceptions\CannotDeleteAccount;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as DocResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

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

    /**
     * Eliminar mi cuenta.
     *
     * Pide la contraseña. Deja los condominios y viviendas, cierra todas las sesiones (app y web)
     * y anonimiza nombre y correo. No se puede deshacer.
     */
    #[DocResponse(409, 'Una cuenta de superadmin no se puede eliminar (`conflict`)')]
    public function destroy(DeleteAccountRequest $request, DeleteAccount $delete): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        try {
            $delete->handle($user);
        } catch (CannotDeleteAccount $exception) {
            throw new ApiException(409, 'conflict', $exception->getMessage());
        }

        return response()->noContent();
    }
}
