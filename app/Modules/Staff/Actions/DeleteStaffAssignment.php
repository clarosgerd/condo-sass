<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Models\StaffAssignment;
use App\Shared\Tenancy\TenantContext;

/**
 * PE1: borra una asignación cargada por error. Para que alguien deje un condominio se le pone fecha
 * de fin. (Con la asistencia de PE3, una asignación con marcas no se va a poder borrar.)
 */
final class DeleteStaffAssignment
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(StaffAssignment $assignment): void
    {
        $this->tenant->run($assignment->condominium_id, fn () => $assignment->delete());
    }
}
