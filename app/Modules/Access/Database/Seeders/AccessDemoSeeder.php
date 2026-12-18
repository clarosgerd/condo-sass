<?php

declare(strict_types=1);

namespace App\Modules\Access\Database\Seeders;

use App\Modules\Access\Actions\CreateAccessPoint;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use App\Modules\Tenancy\Models\Condominium;
use Illuminate\Database\Seeder;

/**
 * Datos de ejemplo de portería (12-fase-2a1-backlog.md). Corre después de TenancyDemoSeeder.
 *
 * - K1: cada condominio tiene "General" (lo crea el alta) y suma "Vehicular".
 *
 * Idempotente: lo que ya existe no se repite.
 */
final class AccessDemoSeeder extends Seeder
{
    public function run(RunForEachCondominium $condominiums, EnsureDefaultAccessPoint $default, CreateAccessPoint $create): void
    {
        $condominiums->handle(function (Condominium $condominium) use ($default, $create): void {
            $default->handle($condominium->id);

            if (! AccessPoint::query()->whereRaw('lower(name) = ?', ['vehicular'])->exists()) {
                $create->handle(['name' => 'Vehicular']);
            }
        });
    }
}
