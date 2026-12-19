<?php

declare(strict_types=1);

namespace App\Modules\Access\Listings;

use App\Modules\Access\Models\AuthorizedVisitor;
use App\Modules\Access\Models\Visit;
use App\Modules\Access\Models\VisitInvitation;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListOccupiedUnits;
use Illuminate\Database\Eloquent\Builder;

/**
 * Q2 (ACC-12): las visitas que ve un residente, con el mismo criterio que los avisos (VisitNotices):
 *
 * - las que entraron con una invitación suya o son una visita frecuente suya;
 * - las demás de la unidad donde vive, desde que vive ahí. Las que invitó o cargó otro residente no:
 *   cada uno ve solo las suyas (N1, P1).
 */
final class ResidentVisits
{
    public function __construct(
        private readonly ListOccupiedUnits $occupied,
        private readonly DescribeUnits $units,
    ) {}

    /**
     * @return Builder<Visit>
     */
    public function query(int $userId): Builder
    {
        $units = $this->occupied->handle($userId);

        return Visit::query()->with('accessPoint:id,name')
            ->where(function ($visible) use ($userId, $units): void {
                $visible
                    ->whereIn('visit_invitation_id', VisitInvitation::query()->hostedBy($userId)->select('id'))
                    ->orWhereIn('authorized_visitor_id', AuthorizedVisitor::query()->hostedBy($userId)->select('id'));

                foreach ($units as $unit) {
                    $visible->orWhere(fn ($shared) => $shared
                        ->where('unit_id', $unit['id'])
                        ->where('entered_at', '>=', $unit['since'])
                        ->where(fn ($invited) => $invited->whereNull('visit_invitation_id')
                            ->orWhereIn('visit_invitation_id', VisitInvitation::query()->where('by_administration', true)->select('id')))
                        ->where(fn ($frequent) => $frequent->whereNull('authorized_visitor_id')
                            ->orWhereIn('authorized_visitor_id', AuthorizedVisitor::query()->where('by_administration', true)->select('id'))));
                }
            })
            ->orderByDesc('entered_at')->orderByDesc('id');
    }

    /**
     * Para la pantalla. Sin CI, placa ni observaciones: son de portería.
     *
     * @param  iterable<Visit>  $visits
     * @return list<array{id: int, name: string|null, type_label: string, unit: string|null, point: string, entered_at: string, exited_at: string|null, off_schedule: bool}>
     */
    public function rows(iterable $visits): array
    {
        $visits = collect($visits)->values();
        $units = $this->units->handle(array_values($visits->pluck('unit_id')->filter()->unique()->all()));

        return array_values($visits->map(fn (Visit $visit): array => [
            'id' => $visit->id,
            'name' => $visit->name,
            'type_label' => $visit->type->label(),
            'unit' => $visit->unit_id === null ? null : ($units[$visit->unit_id]['code'] ?? null),
            'point' => $visit->accessPoint->name,
            'entered_at' => $visit->entered_at->toIso8601String(),
            'exited_at' => $visit->exited_at?->toIso8601String(),
            'off_schedule' => $visit->off_schedule,
        ])->all());
    }
}
