<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Audit\Activity;
use App\Shared\Http\Listing;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * C9: quién cambió qué en el condominio activo. Solo lectura; las horas van en la zona del
 * condominio.
 */
final class AuditController extends Controller
{
    private const array EVENTS = ['created', 'updated', 'deleted', 'role_assigned', 'role_removed'];

    public function index(Request $request, TenantContext $tenant): Response
    {
        $condominium = Condominium::query()->findOrFail($tenant->idOrFail());
        $listing = Listing::fromRequest($request, [
            'date' => 'activity_log.id',
            'causer' => 'users.name',
        ], defaultSort: 'date', defaultDirection: 'desc');
        $event = in_array($request->query('event'), self::EVENTS, true) ? (string) $request->query('event') : null;

        $query = Activity::query()
            ->inActiveCondominium()
            ->select('activity_log.*')
            ->leftJoin('users', function (JoinClause $join): void {
                $join->on('users.id', '=', 'activity_log.causer_id')
                    ->where('activity_log.causer_type', (new User)->getMorphClass());
            })
            ->with('causer')
            ->when($event !== null, fn ($query) => $query->where('activity_log.event', $event));

        $listing->search($query, ['activity_log.properties->label', 'activity_log.properties->type', 'users.name']);
        $listing->sort($query)->orderByDesc('activity_log.id');

        $activities = $listing->paginate($query)->through(fn (Activity $activity) => [
            'id' => $activity->id,
            'event' => $activity->event,
            'event_label' => $this->eventLabel($activity->event),
            'type' => $activity->getProperty('type'),
            'label' => $activity->getProperty('label'),
            'causer' => $activity->causer instanceof User ? $activity->causer->name : null,
            'date' => $activity->created_at?->setTimezone($condominium->timezone)->format('d/m/Y H:i'),
            'changes' => $this->changes($activity),
        ]);

        return Inertia::render('condominium/audit/index', [
            'activities' => $activities,
            'filters' => [...$listing->filters(), 'event' => $event],
            'events' => array_map(fn (string $event) => ['value' => $event, 'label' => $this->eventLabel($event)], self::EVENTS),
        ]);
    }

    private function eventLabel(?string $event): string
    {
        return match ($event) {
            'created' => __('Creado'),
            'updated' => __('Modificado'),
            'deleted' => __('Borrado'),
            'role_assigned' => __('Rol asignado'),
            'role_removed' => __('Rol quitado'),
            default => (string) $event,
        };
    }

    /**
     * @return list<array{field: string, old: string|null, new: string|null}>
     */
    private function changes(Activity $activity): array
    {
        /** @var Collection<string, mixed> $changes */
        $changes = $activity->attribute_changes ?? collect();
        $new = (array) ($changes->get('attributes') ?? []);
        $old = (array) ($changes->get('old') ?? []);

        $result = [];

        foreach (array_unique([...array_keys($new), ...array_keys($old)]) as $field) {
            $result[] = [
                'field' => (string) $field,
                'old' => $this->format($old[$field] ?? null),
                'new' => $this->format($new[$field] ?? null),
            ];
        }

        return $result;
    }

    private function format(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? __('Sí') : __('No');
        }

        return is_scalar($value) ? (string) $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE);
    }
}
