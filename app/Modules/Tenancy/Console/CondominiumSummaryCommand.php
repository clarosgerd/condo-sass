<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Console;

use App\Modules\Tenancy\Actions\RunForEachCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use Illuminate\Console\Command;

/**
 * Comando de ejemplo de B7: recorre los condominios activos y, dentro de cada uno, cuenta sus
 * viviendas con consultas normales (el scope filtra por el condominio activo). Solo lee.
 */
final class CondominiumSummaryCommand extends Command
{
    protected $signature = 'condominios:resumen';

    protected $description = 'Muestra las viviendas de cada condominio activo';

    public function handle(RunForEachCondominium $forEach): int
    {
        /** @var list<array{int, string, int, int}> $rows */
        $rows = [];

        $total = $forEach->handle(function (Condominium $condominium) use (&$rows): void {
            $rows[] = [
                $condominium->id,
                $condominium->name,
                Unit::query()->count(),
                Unit::query()->where('is_active', true)->count(),
            ];
        });

        if ($total === 0) {
            $this->components->info(__('No hay condominios activos.'));

            return self::SUCCESS;
        }

        $this->table([__('Id'), __('Condominio'), __('Viviendas'), __('Activas')], $rows);

        return self::SUCCESS;
    }
}
