<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Enums\UnitType;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;

/**
 * C3: cada condominio tiene una unidad "Administración" (código ADM), para los cargos y movimientos
 * que no son de una vivienda. Idempotente.
 */
final class EnsureAdministrationUnit
{
    public const string CODE = 'ADM';

    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(Condominium $condominium): Unit
    {
        return $this->tenant->run($condominium->id, fn (): Unit => Unit::query()->firstOrCreate(
            ['type' => UnitType::Administration],
            ['code' => self::CODE, 'is_active' => true],
        ));
    }
}
