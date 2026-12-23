<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\RestrictedPerson;
use App\Modules\Access\Models\Visit;
use App\Modules\Billing\Actions\EnsureSystemAccounts;
use App\Modules\Billing\Actions\RegisterExpense;
use App\Modules\Billing\Actions\VoidExpense;
use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Modules\Billing\Models\Account;
use App\Modules\Reservations\Enums\DepositOutcome;
use App\Modules\Reservations\Enums\ReservationStatus;
use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Tasks\Actions\EnsureDefaultCatalogs;
use App\Modules\Tasks\Actions\SaveTask;
use App\Modules\Tasks\Enums\TaskPriority;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Location;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
 * RE5 (REP-10): los reportes de reservas, mantenimiento y portería de un rango, con su Excel.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00', 'America/La_Paz'));
    [$this->condominium, $this->other] = Condominium::factory()->count(2)->create(['timezone' => 'America/La_Paz']);
    $this->in = fn (Closure $callback, ?Condominium $condominium = null) => app(TenantContext::class)->run(($condominium ?? $this->condominium)->id, $callback);
    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };
    $this->props = fn (string $uri, string $component) => ($this->as)(CondominiumRole::Admin)->get($uri)
        ->assertInertia(fn (Assert $page) => $page->component($component))
        ->viewData('page')['props'];
    $this->sheet = function (TestResponse $response): array {
        $rows = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false);

        return ['header' => $rows[4], 'rows' => array_values(array_filter(array_slice($rows, 5), fn (array $row) => array_filter($row, fn ($cell) => $cell !== null) !== []))];
    };
    $this->at = fn (string $local) => CarbonImmutable::parse($local, 'America/La_Paz')->utc();
});

describe('portería', function () {
    beforeEach(function () {
        [$this->a101, $this->a102, $this->blocked] = ($this->in)(fn () => [
            Unit::factory()->create(['code' => 'A-101']),
            Unit::factory()->create(['code' => 'A-102']),
            RestrictedPerson::query()->create(['document' => '999', 'name' => 'Con prohibición', 'reason' => 'Orden judicial']),
        ]);
        $this->visit = fn (string $local, array $data = [], ?Condominium $condominium = null) => ($this->in)(fn () => Visit::query()->create([
            'client_uuid' => (string) Str::uuid7(), 'document' => '111', 'name' => 'Visita',
            'entered_at' => ($this->at)($local), 'access_point_id' => AccessPoint::query()->firstOrCreate(['name' => 'Principal'])->id, ...$data,
        ]), $condominium);
    });

    it('cuenta los ingresos por día y hora del condominio, por tipo, por vivienda y los restringidos', function () {
        ($this->visit)('2026-12-01 23:30', ['unit_id' => $this->a101->id]);
        ($this->visit)('2026-12-02 08:10', ['unit_id' => $this->a101->id, 'type' => 'delivery']);
        ($this->visit)('2026-12-02 08:50', ['unit_id' => $this->a102->id, 'restricted_person_id' => $this->blocked->id]);
        ($this->visit)('2026-12-02 09:00', ['type' => 'provider']);
        // Fuera del rango y de otro condominio: no cuentan.
        ($this->visit)('2026-11-30 23:59');
        ($this->visit)('2026-12-02 10:00', [], $this->other);

        $props = ($this->props)('/condominio/porteria/reporte?from=2026-12-01&to=2026-12-02', 'condominium/access/report');
        $hours = collect($props['hours'])->pluck('count', 'hour');

        expect($props['totals'])->toBe(['visits' => 4, 'restricted' => 1, 'invited' => 0, 'frequent' => 0, 'off_schedule' => 0])
            // 23:30 en La Paz es el 2 en UTC: va al 1 y a las 23.
            ->and($props['days'])->toBe([['date' => '2026-12-01', 'count' => 1], ['date' => '2026-12-02', 'count' => 3]])
            ->and($hours[23])->toBe(1)->and($hours[8])->toBe(2)->and($hours[9])->toBe(1)->and($hours->sum())->toBe(4)
            ->and(collect($props['types'])->pluck('count', 'type')->all())->toBe(['person' => 2, 'delivery' => 1, 'provider' => 1])
            ->and($props['units'])->toBe([
                ['id' => $this->a101->id, 'label' => 'A-101', 'count' => 2],
                ['id' => $this->a102->id, 'label' => 'A-102', 'count' => 1],
                ['id' => null, 'label' => 'Sin vivienda', 'count' => 1],
            ]);

        $byHour = ($this->sheet)(($this->as)(CondominiumRole::Board)->get('/condominio/exportaciones/nueva/access.report?format=xlsx&by=hour&from=2026-12-01&to=2026-12-02'));
        expect($byHour['header'])->toBe(['Hora', 'Ingresos'])
            ->and($byHour['rows'][8])->toBe(['08:00', 2])
            ->and(count($byHour['rows']))->toBe(25)
            ->and(end($byHour['rows'])[0])->toBe('Total');
    });
});

describe('reservas', function () {
    it('suma el uso, los ingresos y las garantías de las aprobadas, por área', function () {
        [$salon, $parrilla] = ($this->in)(fn () => [
            Amenity::query()->create(['name' => 'Salón', 'days' => [1, 2, 3, 4, 5, 6, 7], 'min_minutes' => 60, 'max_minutes' => 480]),
            Amenity::query()->create(['name' => 'Parrilla', 'days' => [1, 2, 3, 4, 5, 6, 7], 'min_minutes' => 60, 'max_minutes' => 480]),
        ]);
        $unit = ($this->in)(fn () => Unit::factory()->create(['code' => 'B-201']));
        $book = fn (Amenity $amenity, string $from, string $to, array $data = []) => ($this->in)(fn () => Reservation::query()->create([
            'amenity_id' => $amenity->id, 'unit_id' => $unit->id, 'status' => ReservationStatus::Approved,
            'starts_at' => ($this->at)($from), 'ends_at' => ($this->at)($to), ...$data,
        ]));
        // Salón: una cobrada con garantía devuelta, otra cobrada con garantía en custodia, una sin cargo.
        $book($salon, '2026-12-05 18:00', '2026-12-05 23:00', ['price' => 30_000, 'deposit' => 20_000, 'refunded_amount' => 20_000, 'deposit_outcome' => DepositOutcome::Returned]);
        $book($salon, '2026-12-12 18:00', '2026-12-12 22:00', ['price' => 30_000, 'deposit' => 20_000]);
        $book($salon, '2026-12-14 10:00', '2026-12-14 12:00', ['price' => 30_000, 'no_charge' => true]);
        // Parrilla: retenida la mitad.
        $book($parrilla, '2026-12-06 12:00', '2026-12-06 16:00', ['price' => 10_000, 'deposit' => 10_000, 'refunded_amount' => 5_000, 'kept_amount' => 5_000, 'deposit_outcome' => DepositOutcome::Kept, 'deposit_note' => 'Quemaduras en la mesa']);
        // No cuentan: pendiente, cancelada y de otro mes.
        $book($parrilla, '2026-12-20 12:00', '2026-12-20 14:00', ['status' => ReservationStatus::Pending, 'price' => 10_000]);
        $book($parrilla, '2026-12-21 12:00', '2026-12-21 14:00', ['status' => ReservationStatus::Cancelled, 'price' => 10_000]);
        $book($salon, '2026-11-28 18:00', '2026-11-28 23:00', ['price' => 30_000]);

        $props = ($this->props)('/condominio/reservas/reporte', 'condominium/reservations/report');
        $rows = collect($props['amenities'])->keyBy('name');

        expect($props['filters'])->toBe(['from' => '2026-12-01', 'to' => '2026-12-31'])
            ->and($rows['Salón'])->toMatchArray(['reservations' => 3, 'minutes' => 660, 'revenue' => 60_000, 'deposits_held' => 20_000, 'deposits_returned' => 20_000, 'deposits_kept' => 0])
            ->and($rows['Parrilla'])->toMatchArray(['reservations' => 1, 'minutes' => 240, 'revenue' => 10_000, 'deposits_held' => 0, 'deposits_returned' => 5_000, 'deposits_kept' => 5_000])
            ->and($props['totals'])->toMatchArray(['reservations' => 4, 'revenue' => 70_000])
            ->and($props['others'])->toBe(['pending' => 1, 'awaiting_payment' => 0, 'rejected' => 0, 'cancelled' => 1]);

        $sheet = ($this->sheet)(($this->as)(CondominiumRole::Admin)->get('/condominio/exportaciones/nueva/reservations.report?format=xlsx'));
        expect($sheet['header'][0])->toBe('Área')
            ->and(array_column($sheet['rows'], 0))->toBe(['Parrilla', 'Salón', 'Total'])
            ->and($sheet['rows'][1][2])->toBe(11);
    });
});

describe('mantenimiento', function () {
    beforeEach(function () {
        app(EnsureSystemAccounts::class)->handle($this->condominium->id);
        app(EnsureDefaultCatalogs::class)->handle($this->condominium->id);
        [$this->account, $this->plumbing, $this->elevators, $this->pool] = ($this->in)(fn () => [
            Account::factory()->create(['code' => 'MANT', 'name' => 'Mantenimiento', 'type' => AccountType::Expense]),
            TaskCategory::query()->where('name', 'Agua y cañerías')->sole(),
            TaskCategory::query()->where('name', 'Ascensores')->sole(),
            Location::query()->orderBy('id')->firstOrFail(),
        ]);
        $this->task = fn (string $title, TaskCategory $category, string $created, array $state = []) => ($this->in)(function () use ($title, $category, $created, $state): Task {
            $task = app(SaveTask::class)->handle(null, [
                'title' => $title, 'description' => null, 'priority' => TaskPriority::Medium, 'category_id' => $category->id,
                'location_id' => $state['location_id'] ?? null, 'assignee_id' => null, 'due_date' => $state['due_date'] ?? null, 'notes' => null,
            ]);
            unset($state['location_id'], $state['due_date']);
            $task->forceFill(['created_at' => ($this->at)($created), ...$state])->save();

            return $task;
        });
        $this->spend = fn (Task $task, int $amount) => ($this->in)(fn () => app(RegisterExpense::class)->handle([
            'account_id' => $this->account->id, 'task_id' => $task->id, 'spent_on' => CarbonImmutable::parse('2026-12-10'),
            'description' => 'Repuestos de '.$task->title, 'amount' => $amount, 'method' => ExpenseMethod::Cash,
        ]));
    });

    it('cuenta las tareas creadas en el rango por categoría y ubicación, con el tiempo y lo gastado', function () {
        $pump = ($this->task)('Bomba de agua', $this->plumbing, '2026-12-02 09:00', [
            'status' => TaskStatus::Done, 'completed_at' => ($this->at)('2026-12-03 15:00'), 'location_id' => $this->pool->id,
        ]);
        $leak = ($this->task)('Pérdida en el baño', $this->plumbing, '2026-12-05 10:00', [
            'status' => TaskStatus::Done, 'completed_at' => ($this->at)('2026-12-05 16:00'),
        ]);
        ($this->task)('Ruido en el ascensor', $this->elevators, '2026-12-08 08:00', ['due_date' => CarbonImmutable::parse('2026-12-10'), 'location_id' => $this->pool->id]);
        ($this->task)('Del mes pasado', $this->elevators, '2026-11-20 08:00');
        ($this->spend)($pump, 85_000);
        ($this->spend)($pump, 15_000);
        ($this->spend)($leak, 12_000);
        // Un egreso anulado no suma.
        $voided = ($this->spend)($leak, 99_000);
        ($this->in)(fn () => app(VoidExpense::class)->handle($voided, 'Cargado dos veces'));

        $props = ($this->props)('/condominio/tareas/reporte?from=2026-12-01&to=2026-12-31', 'condominium/tasks/report');
        $categories = collect($props['categories'])->keyBy('name');

        expect($props['totals'])->toMatchArray(['created' => 3, 'done' => 2, 'open' => 1, 'overdue' => 1, 'cost' => 112_000])
            // Bomba: 30 h; pérdida: 6 h.
            ->and($categories['Agua y cañerías'])->toMatchArray(['created' => 2, 'done' => 2, 'open' => 0, 'resolution_hours' => 18.0, 'cost' => 112_000])
            ->and($categories['Ascensores'])->toMatchArray(['created' => 1, 'done' => 0, 'open' => 1, 'overdue' => 1, 'resolution_hours' => null, 'cost' => 0])
            ->and(collect($props['locations'])->pluck('created', 'name')->all())->toBe([$this->pool->name => 2, 'Sin ubicación' => 1]);

        $sheet = ($this->sheet)(($this->as)(CondominiumRole::Admin)->get('/condominio/exportaciones/nueva/tasks.report?format=xlsx&by=location&from=2026-12-01&to=2026-12-31'));
        expect($sheet['header'][0])->toBe('Ubicación')
            ->and(array_column($sheet['rows'], 0))->toBe([$this->pool->name, 'Sin ubicación', 'Total']);
    });
});

it('los reportes son para quien ve cada módulo', function (CondominiumRole $role, array $statuses) {
    $as = ($this->as)($role);

    foreach (['/condominio/reservas/reporte', '/condominio/tareas/reporte', '/condominio/porteria/reporte'] as $i => $uri) {
        $as->get($uri)->assertStatus($statuses[$i]);
    }

    foreach (['reservations.report', 'tasks.report', 'access.report'] as $i => $type) {
        $as->get("/condominio/exportaciones/nueva/{$type}?format=xlsx")->assertStatus($statuses[$i]);
    }
})->with([
    'administración' => [CondominiumRole::Admin, [200, 200, 200]],
    'directorio' => [CondominiumRole::Board, [200, 200, 200]],
    'propietario' => [CondominiumRole::Owner, [403, 403, 403]],
]);
