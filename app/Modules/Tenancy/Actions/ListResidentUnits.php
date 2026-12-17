<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\UnitResident;
use App\Modules\Tenancy\Support\OrganizationUsage;
use Carbon\CarbonImmutable;

/**
 * G3: unidades del condominio activo donde el usuario es residente vigente (sin fecha de salida, o
 * con una que todavía no llegó) y que reciben cargos. Para que otros módulos sepan qué puede hacer un
 * residente sin leer las tablas de Tenancy.
 */
final class ListResidentUnits
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    /**
     * @return list<array{id: int, code: string, type_label: string, relation_label: string}>
     */
    public function handle(int $userId): array
    {
        // "Hoy" en el condominio: alguien que se va hoy todavía puede avisar un pago.
        $today = CarbonImmutable::now($this->condominium->handle()['timezone'])->toDateString();

        return array_values(UnitResident::query()
            ->where('user_id', $userId)
            ->where(fn ($current) => $current->whereNull('until')->orWhere('until', '>=', $today))
            ->whereHas('unit', fn ($unit) => $unit->where('is_active', true)->whereIn('type', OrganizationUsage::BILLABLE_TYPES))
            ->with('unit')
            ->get()
            ->sortBy(fn (UnitResident $resident) => $resident->unit->code, SORT_NATURAL)
            ->map(fn (UnitResident $resident) => [
                'id' => $resident->unit->id,
                'code' => $resident->unit->code,
                'type_label' => $resident->unit->type->label(),
                'relation_label' => $resident->relation->label(),
            ])
            ->all());
    }

    /** Si el usuario es residente vigente de esa unidad. */
    public function includes(int $userId, int $unitId): bool
    {
        return in_array($unitId, array_column($this->handle($userId), 'id'), true);
    }
}
