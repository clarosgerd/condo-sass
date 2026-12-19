<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Actions\CreateAccessPoint;
use App\Modules\Access\Actions\EnsureDefaultAccessPoint;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\Visit;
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
use PhpOffice\PhpSpreadsheet\Shared\Date;

/*
 * M1 (ACC-06): bitácora de portería con filtros y exportación.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-18 17:00', 'America/La_Paz'));
    $this->tenant = app(TenantContext::class);
    $this->condominium = Condominium::factory()->create();
    app(EnsureDefaultAccessPoint::class)->handle($this->condominium->id);
    $this->in = fn (Closure $callback) => $this->tenant->run($this->condominium->id, $callback);

    $this->general = ($this->in)(fn () => AccessPoint::query()->sole());
    $this->vehicular = ($this->in)(fn () => app(CreateAccessPoint::class)->handle(['name' => 'Vehicular']));
    $this->unit = ($this->in)(fn () => Unit::factory()->create(['code' => 'A-101']));

    $this->as = function (CondominiumRole $role) {
        $user = User::factory()->create();
        app(AddMember::class)->handle($this->condominium, $user, $role);

        return $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id]);
    };

    // Horas de pared de La Paz; Eloquent guarda los dígitos, así que van en UTC.
    $at = fn (string $time) => CarbonImmutable::parse($time, 'America/La_Paz')->utc();
    $this->visit = fn (string $document, string $in, ?string $out = null, array $data = []) => ($this->in)(fn () => Visit::query()->create([
        'client_uuid' => (string) Str::uuid7(), 'type' => 'person', 'document' => $document,
        'entered_at' => $at($in), 'exited_at' => $out === null ? null : $at($out),
        'access_point_id' => $this->general->id, ...$data,
    ]));

    ($this->visit)('VIEJA', '2026-12-15 23:59', '2026-12-16 00:30');
    ($this->visit)('PRIMERA', '2026-12-16 00:01', '2026-12-16 02:00');
    ($this->visit)('PROVEEDOR', '2026-12-17 09:00', '2026-12-17 10:00', ['type' => 'provider', 'plate' => '2333CKT', 'access_point_id' => $this->vehicular->id, 'unit_id' => $this->unit->id, 'notes' => 'Poda']);
    ($this->visit)('ADENTRO', '2026-12-18 16:00');

    $this->sheet = function (TestResponse $response): array {
        $rows = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false);

        return ['title' => $rows[0][0], 'filters' => $rows[1][0], 'header' => $rows[4], 'rows' => array_values(array_filter(array_slice($rows, 5), fn (array $row) => array_filter($row) !== []))];
    };
});

it('por defecto muestra los últimos 3 días del condominio, lo más nuevo primero', function () {
    ($this->as)(CondominiumRole::Admin)->get('/condominio/porteria/bitacora')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('condominium/access/log')
        ->where('filters.from', '2026-12-16')
        ->where('filters.to', '2026-12-18')
        ->where('visits.data', fn ($rows) => collect($rows)->pluck('document')->all() === ['ADENTRO', 'PROVEEDOR', 'PRIMERA'])
        ->where('visits.data.1.unit', 'A-101')
        ->where('visits.data.1.access_point', 'Vehicular')
        ->has('points', 2));
});

it('filtra por fechas, vivienda, tipo, placa, punto y estado', function (array $query, array $expected) {
    ($this->as)(CondominiumRole::Admin)->get('/condominio/porteria/bitacora?'.http_build_query($query))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('visits.data', fn ($rows) => collect($rows)->pluck('document')->all() === $expected));
})->with([
    'rango' => [['from' => '2026-12-15', 'to' => '2026-12-15'], ['VIEJA']],
    'rango al revés' => [['from' => '2026-12-16', 'to' => '2026-12-15'], ['PRIMERA', 'VIEJA']],
    'tipo' => [['type' => 'provider'], ['PROVEEDOR']],
    'placa parcial' => [['plate' => '2333 ck'], ['PROVEEDOR']],
    'adentro' => [['status' => 'inside'], ['ADENTRO']],
    'salieron' => [['status' => 'exited'], ['PROVEEDOR', 'PRIMERA']],
    'búsqueda en observaciones' => [['q' => 'poda'], ['PROVEEDOR']],
]);

it('filtra por vivienda y punto de acceso', function () {
    $admin = ($this->as)(CondominiumRole::Admin);

    foreach (["unit={$this->unit->id}", "point={$this->vehicular->id}"] as $query) {
        $admin->get('/condominio/porteria/bitacora?'.$query)
            ->assertInertia(fn (Assert $page) => $page->where('visits.data', fn ($rows) => collect($rows)->pluck('document')->all() === ['PROVEEDOR']));
    }
});

it('una fecha inválida vuelve al valor por defecto', function () {
    ($this->as)(CondominiumRole::Admin)->get('/condominio/porteria/bitacora?from=2026-02-30&to=ayer')
        ->assertInertia(fn (Assert $page) => $page->where('filters.from', '2026-12-16')->where('filters.to', '2026-12-18'));
});

it('exporta a Excel con los filtros y las horas de La Paz', function () {
    $sheet = ($this->sheet)(($this->as)(CondominiumRole::Admin)->get('/condominio/exportaciones/nueva/access.visits?format=xlsx&from=2026-12-16&to=2026-12-17&type=provider'));

    expect($sheet['title'])->toEndWith('Bitácora de portería')
        ->and($sheet['filters'])->toContain('Del 16/12/2026 al 17/12/2026')
        ->and($sheet['filters'])->toContain('Tipo: Proveedor')
        ->and($sheet['header'])->toBe(['Entrada', 'Salida', 'CI', 'Nombre', 'Tipo', 'Vivienda', 'Placa', 'Punto', 'Observaciones', 'Restringido', 'Con invitación', 'Registró'])
        ->and($sheet['rows'])->toHaveCount(1)
        ->and($sheet['rows'][0][2])->toBe('PROVEEDOR')
        ->and($sheet['rows'][0][5])->toBe('A-101')
        ->and($sheet['rows'][0][7])->toBe('Vehicular');

    // La hora de la celda es la de La Paz, no la UTC.
    $entered = Date::excelToDateTimeObject((float) $sheet['rows'][0][0]);
    expect($entered->format('d/m/Y H:i'))->toBe('17/12/2026 09:00');
});

it('exporta a PDF', function () {
    $response = ($this->as)(CondominiumRole::Admin)->get('/condominio/exportaciones/nueva/access.visits?format=pdf')->assertOk();

    expect($response->headers->get('content-type'))->toBe('application/pdf');
});

it('la bitácora y su exportación son para quien tiene access.view', function (CondominiumRole $role, int $status) {
    $as = ($this->as)($role);

    $as->get('/condominio/porteria/bitacora')->assertStatus($status);
    $as->get('/condominio/exportaciones/nueva/access.visits?format=xlsx')->assertStatus($status);
})->with([
    'administración' => [CondominiumRole::Admin, 200],
    'directorio' => [CondominiumRole::Board, 200],
    'guardia' => [CondominiumRole::Guard, 403],
    'contador' => [CondominiumRole::Accountant, 403],
    'propietario' => [CondominiumRole::Owner, 403],
]);

it('no muestra visitas de otro condominio', function () {
    $other = Condominium::factory()->create();
    app(EnsureDefaultAccessPoint::class)->handle($other->id);
    $this->tenant->run($other->id, fn () => Visit::query()->create([
        'client_uuid' => (string) Str::uuid7(), 'type' => 'person', 'document' => 'AJENA', 'entered_at' => now(),
        'access_point_id' => AccessPoint::query()->sole()->id,
    ]));

    ($this->as)(CondominiumRole::Admin)->get('/condominio/porteria/bitacora?q=AJENA')
        ->assertInertia(fn (Assert $page) => $page->where('visits.data', []));
});
