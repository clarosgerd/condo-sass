<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Models\Location;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tasks\Support\DefaultCatalogs;
use App\Shared\Tenancy\TenantContext;

/**
 * R1: deja en el condominio las categorías y ubicaciones de arranque si no tiene ninguna. Idempotente.
 */
final class EnsureDefaultCatalogs
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(int $condominiumId): void
    {
        $this->tenant->run($condominiumId, function (): void {
            if (! TaskCategory::query()->exists()) {
                foreach (DefaultCatalogs::categories() as $name => $kind) {
                    TaskCategory::query()->create(['name' => $name, 'kind' => $kind]);
                }
            }

            if (! Location::query()->exists()) {
                foreach (DefaultCatalogs::locations() as $name) {
                    Location::query()->create(['name' => $name]);
                }
            }
        });
    }
}
