<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Enums\VisitType;
use App\Modules\Access\Http\Resources\GuardInvitationResource;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\AuthorizedVisitor;
use App\Modules\Access\Models\RestrictedPerson;
use App\Modules\Access\Models\Visit;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListActiveUnits;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use Carbon\CarbonImmutable;

/**
 * Z2 (ACC-14, ACC-15): todo lo que portería guarda en el teléfono para trabajar sin conexión, del
 * condominio activo y en un solo pedido. El servidor vuelve a verificar todo al sincronizar.
 *
 * - Puntos, viviendas y tipos: lo que acepta un ingreso.
 * - Restringidos activos, para avisar.
 * - Visitas frecuentes vigentes (unidad activa y quien la cargó sigue residiendo, o es de la
 *   administración), con sus días y horario para saber si la esperan. Las pausadas también, para
 *   decir que están pausadas.
 * - Invitaciones del día, con `token_hash` para reconocer el QR sin guardar el token.
 * - Quienes están adentro (hasta INSIDE_LIMIT, las más recientes), con su `client_uuid`, para
 *   registrarles la salida sin red.
 * - `expires_at`: el fin del día del condominio. Después, las invitaciones ya no son las de hoy y el
 *   teléfono tiene que bajar el paquete otra vez antes de confiar en ellas.
 */
final class BuildOfflinePackage
{
    public const int INSIDE_LIMIT = 500;

    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly ListActiveUnits $activeUnits,
        private readonly ListResidentUnits $residentUnits,
        private readonly ListGateInvitations $invitations,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(): array
    {
        $place = $this->condominium->handle();
        $now = CarbonImmutable::now($place['timezone']);
        $units = $this->activeUnits->handle();

        return [
            'condominium' => ['id' => $place['id'], 'name' => $place['name'], 'timezone' => $place['timezone']],
            'generated_at' => $now->utc()->toIso8601String(),
            'expires_at' => $now->endOfDay()->utc()->toIso8601String(),
            'access_points' => AccessPoint::query()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (AccessPoint $point) => ['id' => $point->id, 'name' => $point->name])->values()->all(),
            'units' => $units,
            'visit_types' => VisitType::options(),
            'restricted' => RestrictedPerson::query()->where('is_active', true)->orderBy('document')->orderBy('id')->get()
                ->map(fn (RestrictedPerson $person) => [
                    'id' => $person->id, 'document' => $person->document, 'name' => $person->name,
                    'reason' => $person->reason, 'unit_id' => $person->unit_id,
                ])->values()->all(),
            'frequent' => $this->frequent(array_column($units, 'id')),
            'invitations' => GuardInvitationResource::collection($this->invitations->handle())->resolve(),
            'inside' => Visit::query()->inside()->latest('entered_at')->latest('id')->limit(self::INSIDE_LIMIT)->get()
                ->map(fn (Visit $visit) => [
                    'id' => $visit->id, 'client_uuid' => $visit->client_uuid, 'type' => $visit->type->value,
                    'name' => $visit->name, 'document' => $visit->document, 'plate' => $visit->plate,
                    'unit_id' => $visit->unit_id, 'access_point_id' => $visit->access_point_id,
                    'entered_at' => $visit->entered_at->toIso8601String(),
                ])->values()->all(),
        ];
    }

    /**
     * @param  list<int>  $activeUnitIds
     * @return list<array<string, mixed>>
     */
    private function frequent(array $activeUnitIds): array
    {
        $visitors = AuthorizedVisitor::query()->whereIn('unit_id', $activeUnitIds)->orderBy('document')->orderBy('id')->get();
        $hostUnits = $visitors->where('by_administration', false)->pluck('host_id')->unique()
            ->mapWithKeys(fn (int $hostId) => [$hostId => array_column($this->residentUnits->handle($hostId), 'id')]);

        return array_values($visitors
            ->filter(fn (AuthorizedVisitor $visitor) => $visitor->by_administration
                || in_array($visitor->unit_id, $hostUnits[$visitor->host_id] ?? [], true))
            ->map(fn (AuthorizedVisitor $visitor) => [
                'id' => $visitor->id, 'unit_id' => $visitor->unit_id, 'type' => $visitor->type->value,
                'type_label' => $visitor->type->label(), 'schedule' => $visitor->scheduleLabel(),
                'name' => $visitor->name, 'document' => $visitor->document, 'plate' => $visitor->plate,
                // Días ISO (1 = lunes) y horario en la hora del condominio; sin horario, todo el día.
                // Un turno que cruza la medianoche pertenece al día en que empieza.
                'days' => $visitor->days, 'starts_at' => $visitor->startTime(), 'ends_at' => $visitor->endTime(),
                'is_active' => $visitor->is_active,
            ])->all());
    }
}
