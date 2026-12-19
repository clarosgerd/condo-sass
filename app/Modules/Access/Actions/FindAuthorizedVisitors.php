<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Models\AuthorizedVisitor;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListActiveUnits;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use Carbon\CarbonImmutable;

/**
 * P2 (ACC-11): las visitas frecuentes con ese CI (exacto) en el condominio activo, una por unidad.
 *
 * - `expected`: hoy y a esta hora la esperan. `off_schedule`: no es su día u horario. `paused`: quien
 *   la cargó la pausó.
 * - Las de un residente que ya no vive en la unidad, o de una unidad desactivada, no cuentan.
 * - Si dos personas cargaron a la misma para una unidad, vale la más favorable.
 */
final class FindAuthorizedVisitors
{
    private const array ORDER = ['expected' => 0, 'off_schedule' => 1, 'paused' => 2];

    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly ListActiveUnits $activeUnits,
        private readonly ListResidentUnits $residentUnits,
    ) {}

    /**
     * @return list<array{visitor: AuthorizedVisitor, status: 'expected'|'off_schedule'|'paused'}>
     */
    public function handle(string $document): array
    {
        $visitors = AuthorizedVisitor::query()->where('document', $document)->orderBy('id')->get();

        if ($visitors->isEmpty()) {
            return [];
        }

        $now = CarbonImmutable::now($this->condominium->handle()['timezone']);
        $active = array_column($this->activeUnits->handle(), 'id');
        $found = [];

        foreach ($visitors as $visitor) {
            $valid = in_array($visitor->unit_id, $active, true)
                && ($visitor->by_administration || $this->residentUnits->includes($visitor->host_id, $visitor->unit_id));

            if (! $valid) {
                continue;
            }

            $status = match (true) {
                ! $visitor->is_active => 'paused',
                $visitor->isExpectedAt($now) => 'expected',
                default => 'off_schedule',
            };
            $current = $found[$visitor->unit_id] ?? null;

            if ($current === null || self::ORDER[$status] < self::ORDER[$current['status']]) {
                $found[$visitor->unit_id] = ['visitor' => $visitor, 'status' => $status];
            }
        }

        usort($found, fn (array $a, array $b): int => self::ORDER[$a['status']] <=> self::ORDER[$b['status']]);

        return $found;
    }
}
