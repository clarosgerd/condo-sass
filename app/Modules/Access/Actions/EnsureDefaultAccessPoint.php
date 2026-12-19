<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\AccessPoint;
use App\Shared\Tenancy\TenantContext;

/**
 * Deja en el condominio su punto de acceso "General" si todavía no tiene ninguno (ACC-01).
 * Idempotente.
 */
final class EnsureDefaultAccessPoint
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(int $condominiumId): void
    {
        $this->tenant->run($condominiumId, function (): void {
            if (! AccessPoint::query()->exists()) {
                AccessPoint::query()->create(['name' => __(AccessPoint::DEFAULT_NAME)]);
            }
        });
    }
}
