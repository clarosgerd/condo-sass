<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Models\StaffShift;
use App\Shared\Tenancy\TenantContext;

/** PE2: quita un turno de una asignación. */
final class DeleteStaffShift
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(StaffShift $shift): void
    {
        $this->tenant->run($shift->condominium_id, fn () => $shift->delete());
    }
}
