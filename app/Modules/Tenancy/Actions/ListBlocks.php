<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Unit;

/**
 * I2: los bloques (torres, edificios) de las unidades activas del condominio activo, para elegir
 * la audiencia de un comunicado.
 */
final class ListBlocks
{
    /**
     * @return list<string> en orden natural
     */
    public function handle(): array
    {
        $blocks = Unit::query()
            ->where('is_active', true)
            ->whereNotNull('block')
            ->where('block', '!=', '')
            ->distinct()
            ->pluck('block')
            ->map(fn (mixed $block): string => (string) $block)
            ->all();

        natcasesort($blocks);

        return array_values($blocks);
    }
}
