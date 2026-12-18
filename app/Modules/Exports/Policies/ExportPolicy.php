<?php

declare(strict_types=1);

namespace App\Modules\Exports\Policies;

use App\Models\User;
use App\Modules\Exports\Enums\ExportStatus;
use App\Modules\Exports\Models\Export;
use App\Shared\Export\ExportRegistry;
use App\Shared\Tenancy\TenantContext;

/**
 * J1: cada uno ve y baja solo sus exportaciones. Puede pedir una quien puede ver ese listado (lo
 * resuelve el registro con la habilidad de cada tipo).
 */
final class ExportPolicy
{
    public function __construct(private readonly ExportRegistry $registry, private readonly TenantContext $tenant) {}

    public function viewAny(User $user): bool
    {
        return $this->tenant->has() && $this->registry->allowsAny($user);
    }

    public function download(User $user, Export $export): bool
    {
        return $this->tenant->has()
            && $export->condominium_id === $this->tenant->id()
            && $export->user_id === $user->id
            && $export->status === ExportStatus::Done;
    }
}
