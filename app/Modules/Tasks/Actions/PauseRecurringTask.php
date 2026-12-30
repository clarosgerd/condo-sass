<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Actions;

use App\Modules\Tasks\Models\RecurringTask;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;

/**
 * RC1 (TAR-12): pausa o reactiva una tarea recurrente. Pausada no genera tareas; las que ya salieron
 * siguen como están. Al reactivarla, lo que tocaba mientras estuvo pausada no se crea (RC2).
 */
final class PauseRecurringTask
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    public function handle(RecurringTask $recurring, bool $pause = true): RecurringTask
    {
        if ($pause) {
            $recurring->forceFill(['is_active' => false])->save();
        } elseif (! $recurring->is_active) {
            $recurring->forceFill([
                'is_active' => true,
                'active_since' => CarbonImmutable::now($this->condominium->handle()['timezone'])->toDateString(),
            ])->save();
        }

        return $recurring;
    }
}
