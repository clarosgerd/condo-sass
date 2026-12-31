<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddResident;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * D1: el menú depende del rol en el condominio activo, y todo lo que ofrece se puede abrir.
 */

/** @return array<string, list<string>> sección → hrefs */
function menuOf(User $user, string $url = '/dashboard'): array
{
    $menu = [];

    test()->actingAs($user)->get($url)->assertOk()->assertInertia(function (Assert $page) use (&$menu) {
        foreach ($page->toArray()['props']['navigation'] as $section) {
            $menu[$section['key']] = array_column($section['items'], 'href');
        }
    });

    return $menu;
}

beforeEach(function () {
    $this->condominium = Condominium::factory()->create(['name' => 'Torres del Sur', 'unit_label' => 'departamento']);
});

dataset('roles', [
    'administración' => [CondominiumRole::Admin, [
        'general' => ['/dashboard', '/condominio/exportaciones'],
        'condominium' => ['/condominio/viviendas', '/condominio/residentes'],
        'billing' => ['/condominio/cobranza/cuentas', '/condominio/cobranza/tarifas', '/condominio/cobranza/cargos/resumen', '/condominio/cobranza/abonos/estado-de-deudas', '/condominio/cobranza/egresos', '/condominio/cobranza/proveedores', '/condominio/cobranza/cajas', '/condominio/cobranza/fondos', '/condominio/cobranza/rendiciones', '/condominio/cobranza/presupuestos'],
        'access' => ['/condominio/porteria', '/condominio/porteria/alarmas', '/condominio/porteria/rondas/hacer', '/condominio/porteria/bitacora', '/condominio/porteria/reporte', '/condominio/porteria/rondas', '/condominio/perdidos-y-encontrados', '/condominio/mascotas-y-vehiculos', '/condominio/porteria/invitaciones', '/condominio/porteria/frecuentes', '/condominio/porteria/restringidos', '/condominio/porteria/puntos-de-acceso'],
        'tasks' => ['/condominio/tareas/tablero', '/condominio/tareas/reporte', '/condominio/tareas/catalogos'],
        'reservations' => ['/condominio/reservas/calendario', '/condominio/reservas/reporte', '/condominio/reservas/areas'],
        'community' => ['/condominio/comunicados', '/condominio/documentos', '/condominio/votaciones', '/condominio/reuniones', '/condominio/proveedores-recomendados', '/condominio/mensajes'],
        'administration' => ['/condominio/personal', '/condominio/personal/reporte', '/condominio/invitaciones', '/condominio/auditoria', '/condominio/ajustes'],
        // SP1: el administrador le escribe al soporte de la plataforma.
        'organization' => ['/soporte'],
    ]],
    'directorio' => [CondominiumRole::Board, [
        'general' => ['/dashboard', '/condominio/exportaciones'],
        'condominium' => ['/condominio/viviendas', '/condominio/residentes'],
        'billing' => ['/condominio/cobranza/cuentas', '/condominio/cobranza/tarifas', '/condominio/cobranza/cargos/resumen', '/condominio/cobranza/abonos/estado-de-deudas', '/condominio/cobranza/egresos', '/condominio/cobranza/proveedores', '/condominio/cobranza/cajas', '/condominio/cobranza/fondos', '/condominio/cobranza/rendiciones', '/condominio/cobranza/presupuestos'],
        'access' => ['/condominio/porteria/alarmas', '/condominio/porteria/bitacora', '/condominio/porteria/reporte', '/condominio/porteria/rondas'],
        'tasks' => ['/condominio/tareas/tablero', '/condominio/tareas/reporte'],
        'reservations' => ['/condominio/reservas/calendario', '/condominio/reservas/reporte', '/condominio/reservas/areas'],
        'community' => ['/condominio/comunicados', '/condominio/documentos', '/condominio/votaciones', '/condominio/reuniones'],
        'administration' => ['/condominio/personal/reporte', '/condominio/auditoria'],
    ]],
    'contador' => [CondominiumRole::Accountant, [
        'general' => ['/dashboard', '/condominio/exportaciones'],
        'condominium' => ['/condominio/viviendas', '/condominio/residentes'],
        'billing' => ['/condominio/cobranza/cuentas', '/condominio/cobranza/tarifas', '/condominio/cobranza/cargos/resumen', '/condominio/cobranza/abonos/estado-de-deudas', '/condominio/cobranza/egresos', '/condominio/cobranza/proveedores', '/condominio/cobranza/cajas', '/condominio/cobranza/fondos', '/condominio/cobranza/rendiciones', '/condominio/cobranza/presupuestos'],
        'community' => ['/condominio/comunicados', '/condominio/documentos'],
    ]],
    'mantenimiento' => [CondominiumRole::Maintenance, ['general' => ['/dashboard'], 'tasks' => ['/condominio/tareas/tablero']]],
    'guardia' => [CondominiumRole::Guard, ['general' => ['/dashboard'], 'access' => ['/condominio/porteria', '/condominio/porteria/alarmas', '/condominio/porteria/rondas/hacer', '/condominio/perdidos-y-encontrados', '/condominio/mascotas-y-vehiculos'], 'tasks' => ['/condominio/solicitudes'], 'community' => ['/condominio/comunicados', '/condominio/documentos']]],
    'propietario' => [CondominiumRole::Owner, ['general' => ['/dashboard'], 'access' => ['/condominio/alarma', '/condominio/perdidos-y-encontrados', '/condominio/mascotas-y-vehiculos'], 'tasks' => ['/condominio/solicitudes'], 'community' => ['/condominio/comunicados', '/condominio/documentos', '/condominio/votaciones', '/condominio/reuniones', '/condominio/proveedores-recomendados']]],
]);

it('muestra el menú según el rol, y cada ítem se puede abrir', function (CondominiumRole $role, array $expected) {
    $user = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $user, $role);

    $menu = menuOf($user);

    expect($menu)->toBe($expected);

    foreach (array_merge(...array_values($menu)) as $href) {
        $this->actingAs($user)->get($href)->assertOk();
    }
})->with('roles');

it('un residente con vivienda ve "Mis pagos" y "Mis visitas", y se abren', function () {
    $user = User::factory()->create(['email' => 'rosa@demo.test']);
    app(TenantContext::class)->run($this->condominium->id, function () {
        $unit = Unit::factory()->create(['code' => 'A-101']);
        app(AddResident::class)->handle($unit, ['name' => 'Rosa', 'email' => 'rosa@demo.test', 'relation' => 'owner']);
    });

    $menu = menuOf($user);

    expect($menu)->toBe([
        'general' => ['/dashboard'],
        'billing' => ['/condominio/cobranza/mis-pagos'],
        'access' => ['/condominio/alarma', '/condominio/mis-visitas', '/condominio/mis-visitas-frecuentes', '/condominio/perdidos-y-encontrados', '/condominio/mascotas-y-vehiculos'],
        'tasks' => ['/condominio/solicitudes'],
        'reservations' => ['/condominio/mis-reservas'],
        'community' => ['/condominio/comunicados', '/condominio/documentos', '/condominio/votaciones', '/condominio/reuniones', '/condominio/proveedores-recomendados'],
    ]);
    $this->actingAs($user)->get('/condominio/cobranza/mis-pagos')->assertOk();
    $this->actingAs($user)->get('/condominio/mis-reservas')->assertOk();
    $this->actingAs($user)->get('/condominio/mis-visitas')->assertOk();
    $this->actingAs($user)->get('/condominio/mis-visitas-frecuentes')->assertOk();
});

it('nombra la sección con el condominio y la unidad con su etiqueta', function () {
    $admin = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $admin, CondominiumRole::Admin);

    $this->actingAs($admin)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('navigation.1.label', 'Torres del Sur')
        ->where('navigation.1.items.0.title', 'Departamentos')
        ->where('navigation.1.items.0.icon', 'door-open')
        ->where('navigation.0.label', 'General'));
});

it('el superadmin sin condominio ve la plataforma; con uno, también el condominio', function () {
    $superadmin = User::factory()->superadmin()->create();

    expect(menuOf($superadmin))->toBe([
        'general' => ['/dashboard'],
        'platform' => ['/plataforma', '/plataforma/solicitudes', '/plataforma/organizaciones', '/plataforma/planes', '/plataforma/empresas-de-servicios', '/plataforma/facturacion', '/plataforma/cobro-qr', '/plataforma/soporte'],
    ]);

    app(AddMember::class)->handle($this->condominium, $superadmin, CondominiumRole::Admin);

    expect(array_keys(menuOf($superadmin)))->toBe(['general', 'condominium', 'billing', 'access', 'tasks', 'reservations', 'community', 'administration', 'organization', 'platform']);
});

it('el menú del condominio sigue en los ajustes de la cuenta', function () {
    $admin = User::factory()->create();
    app(AddMember::class)->handle($this->condominium, $admin, CondominiumRole::Admin);

    expect(menuOf($admin, '/settings/profile'))->toHaveKey('condominium')
        ->and(menuOf($admin, '/settings/appearance'))->toHaveKey('administration');
});

it('sin condominio solo queda el inicio', function () {
    expect(menuOf(User::factory()->create()))->toBe(['general' => ['/dashboard']]);
});
