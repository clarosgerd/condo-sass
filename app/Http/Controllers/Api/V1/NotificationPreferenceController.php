<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\NotificationPreferencesRequest;
use App\Models\User;
use App\Notifications\Preferences;
use App\Notifications\PreferencesView;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * J2 (PLT-01): qué avisos recibe la persona, por correo y por push. No necesita `X-Condominium-Id`:
 * las preferencias son de la cuenta y valen en todos sus condominios.
 */
#[Group('Notificaciones', weight: 2)]
final class NotificationPreferenceController extends Controller
{
    /**
     * Ver las preferencias de aviso.
     *
     * Un renglón por tipo de aviso. `push_enabled` dice si el servidor manda push (FCM configurado);
     * `has_devices`, si la cuenta tiene algún dispositivo registrado.
     */
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => PreferencesView::of($this->user($request))]);
    }

    /**
     * Cambiar las preferencias de aviso.
     *
     * Se mandan solo los tipos que cambian, por ejemplo `{"preferences": {"charges": {"mail": false,
     * "push": true}}}`. Responde las preferencias completas.
     */
    public function update(NotificationPreferencesRequest $request): JsonResponse
    {
        $user = $this->user($request);
        Preferences::save($user, $request->preferences());

        return response()->json(['data' => PreferencesView::of($user)]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
