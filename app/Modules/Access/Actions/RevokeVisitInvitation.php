<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\VisitInvitation;
use Illuminate\Support\Facades\DB;

/**
 * N1 (ACC-09): anula una invitación que todavía sirve. Si ya se usó, venció o se anuló, no cambia
 * nada. Bloquea la fila para no cruzarse con un ingreso en portería.
 */
final class RevokeVisitInvitation
{
    /** Si quedó anulada ahora. */
    public function handle(VisitInvitation $invitation): bool
    {
        return DB::transaction(function () use ($invitation): bool {
            $locked = VisitInvitation::query()->lockForUpdate()->findOrFail($invitation->id);

            if (! $locked->status()->isOpen()) {
                return false;
            }

            return $locked->update(['revoked_at' => now()]);
        });
    }
}
