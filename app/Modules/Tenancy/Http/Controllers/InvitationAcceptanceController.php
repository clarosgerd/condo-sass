<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Tenancy\Actions\AcceptInvitation;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Http\Requests\RegisterFromInvitationRequest;
use App\Modules\Tenancy\Models\UserInvitation;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * C7: la persona invitada abre el enlace. Página pública: el token es la autorización para verla;
 * aceptar exige ser la persona invitada (UserInvitationPolicy::accept).
 *
 * - Sin sesión y sin cuenta: crea la cuenta ahí mismo y acepta.
 * - Sin sesión y con cuenta: inicia sesión y vuelve aquí.
 * - Con sesión: acepta si el correo coincide.
 */
final class InvitationAcceptanceController extends Controller
{
    public function show(Request $request, UserInvitation $invitationToken): Response
    {
        $invitation = $invitationToken;
        $user = $request->user();
        $hasAccount = User::query()->where('email', $invitation->email)->exists();

        if ($user === null && $hasAccount && $invitation->isPending()) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        $mode = match (true) {
            $user === null => $hasAccount ? 'login' : 'register',
            $invitation->isFor($user) => 'accept',
            default => 'mismatch',
        };

        return Inertia::render('auth/invitation', [
            'invitation' => [
                'token' => (string) $request->route()?->originalParameter('invitationToken'),
                'email' => $invitation->email,
                'condominium' => $invitation->condominium->name,
                'role' => $invitation->role->label(),
                'unit' => app(TenantContext::class)->run($invitation->condominium_id, fn () => $invitation->unit?->code),
                'status' => $invitation->status(),
                'expires_at' => $invitation->expires_at->toIso8601String(),
            ],
            'mode' => $mode,
            'currentEmail' => $user?->email,
        ]);
    }

    public function register(RegisterFromInvitationRequest $request, UserInvitation $invitationToken, AcceptInvitation $accept): RedirectResponse
    {
        $invitation = $invitationToken;

        if (User::query()->where('email', $invitation->email)->exists()) {
            throw ValidationException::withMessages(['email' => __('Ya tenés una cuenta con ese correo: iniciá sesión para aceptar.')]);
        }

        $user = DB::transaction(function () use ($request, $invitation, $accept): User {
            $user = User::query()->create([
                'name' => trim((string) $request->validated('name')),
                'email' => $invitation->email,
                'password' => (string) $request->validated('password'),
            ]);

            $accept->handle($invitation, $user);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        return $this->enter($request, $invitation);
    }

    public function accept(Request $request, UserInvitation $invitationToken, AcceptInvitation $accept): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $accept->handle($invitationToken, $user);

        return $this->enter($request, $invitationToken);
    }

    private function enter(Request $request, UserInvitation $invitation): RedirectResponse
    {
        $request->session()->put(ResolveCondominium::SESSION_KEY, $invitation->condominium_id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('¡Listo! Ya estás en :name.', ['name' => $invitation->condominium->name])]);

        return to_route('dashboard');
    }
}
