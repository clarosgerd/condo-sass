<?php

declare(strict_types=1);

namespace App\Modules\Support\Policies;

use App\Models\User;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Tenancy\Actions\ListAdministeredOrganizations;
use App\Modules\Tenancy\Support\PublicDemo;

/**
 * SP1 (PLT-08): a la plataforma le escriben quienes responden por una administradora y los
 * administradores de sus condominios; ven todos los pedidos de esa administradora. Los residentes hablan
 * con su administración. El superadmin los ve y responde todos.
 */
final class SupportTicketPolicy
{
    public function __construct(private readonly ListAdministeredOrganizations $organizations) {}

    public function viewAny(User $user): bool
    {
        return $this->organizations->handle($user)->exists();
    }

    public function create(User $user): bool
    {
        // LP2: la Demo no le escribe al soporte: la prueba cualquiera.
        return $this->viewAny($user) && ! PublicDemo::isDemoUser($user);
    }

    public function view(User $user, SupportTicket $ticket): bool
    {
        return $this->organizations->includes($user, $ticket->organization_id);
    }

    public function reply(User $user, SupportTicket $ticket): bool
    {
        // LP2: responder también le escribe al buzón de soporte.
        return $this->view($user, $ticket) && ! PublicDemo::isDemoUser($user);
    }

    /** El panel de soporte de la plataforma. */
    public function platform(User $user): bool
    {
        return $user->is_superadmin;
    }
}
