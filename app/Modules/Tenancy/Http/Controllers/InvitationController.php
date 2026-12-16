<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Tenancy\Actions\InviteMember;
use App\Modules\Tenancy\Actions\ResendInvitation;
use App\Modules\Tenancy\Actions\RevokeInvitation;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Http\Requests\InvitationRequest;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UserInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * C7: invitaciones del condominio activo (administración). El enlace se muestra una sola vez,
 * después de invitar o reenviar, para compartirlo por otro medio.
 */
final class InvitationController extends Controller
{
    public function index(): Response
    {
        $invitations = UserInvitation::query()
            ->with(['unit', 'inviter'])
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (UserInvitation $invitation) => [
                'id' => $invitation->id,
                'email' => $invitation->email,
                'role' => $invitation->role->value,
                'role_label' => $invitation->role->label(),
                'unit' => $invitation->unit?->code,
                'status' => $invitation->status(),
                'expires_at' => $invitation->expires_at->toIso8601String(),
                'accepted_at' => $invitation->accepted_at?->toIso8601String(),
                'invited_by' => $invitation->inviter?->name,
            ]);

        return Inertia::render('condominium/invitations/index', [
            'invitations' => $invitations,
            'roles' => array_map(fn (CondominiumRole $role) => [
                'value' => $role->value,
                'label' => $role->label(),
                'resident' => $role->isResident(),
            ], CondominiumRole::cases()),
            'units' => Unit::query()
                ->where('is_active', true)
                ->whereNot('type', UnitType::Administration)
                ->orderBy('code')
                ->get(['id', 'code'])
                ->map(fn (Unit $unit) => ['value' => (string) $unit->id, 'label' => $unit->code]),
        ]);
    }

    public function store(InvitationRequest $request, InviteMember $invite): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        [$invitation, $link] = $invite->handle($request->invitationData(), $user);

        return $this->withLink($link, __('Invitación enviada a :email.', ['email' => $invitation->email]));
    }

    public function resend(UserInvitation $invitation, ResendInvitation $resend): RedirectResponse
    {
        $link = $resend->handle($invitation);

        return $this->withLink($link, __('Invitación reenviada a :email. El enlace anterior ya no sirve.', ['email' => $invitation->email]));
    }

    public function destroy(Request $request, UserInvitation $invitation, RevokeInvitation $revoke): RedirectResponse
    {
        $revoke->handle($invitation);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitación revocada.')]);

        return to_route('condominium.invitations.index');
    }

    private function withLink(string $link, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
        Inertia::flash('invitationLink', $link);

        return to_route('condominium.invitations.index');
    }
}
