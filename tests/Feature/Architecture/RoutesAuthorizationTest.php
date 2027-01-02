<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

/*
 * B6: todas las rutas de los módulos verifican permiso con `can:`.
 */

// Públicas a propósito: el token del enlace de la invitación es la autorización (C7, N2), y la firma
// de la URL que da la API después de verificar el permiso, en los PDF y el QR de la app (I1, U).
const PUBLIC_MODULE_ROUTES = [
    'invitations.show',
    'invitations.register',
    // X3: el registro público de una administradora.
    'signup.create',
    'signup.store',
    'condominium.billing.signed.receipt',
    'condominium.billing.signed.statement',
    'condominium.billing.signed.qr',
    'condominium.community.signed.document',
    'condominium.tasks.signed.attachment',
    'visits.invitation',
    // V3: la autorización son las credenciales de la cuenta de cobro.
    'payments.webhook',
    // RE1: el panel lo ve todo usuario con sesión; cada indicador verifica su habilidad en
    // App\Shared\Dashboard y el resumen solo recorre los condominios del usuario.
    'dashboard',
    // GU1: las guías las lee todo usuario con sesión; Support\Support\UserGuides elige cuáles según su rol.
    'help.guides',
    // LP2: entrar a la Demo desde la página comercial; solo con DEMO_PUBLIC y a cuentas @prueba.test.
    'demo.login',
];

it('toda ruta de un módulo lleva can:', function () {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route) => str_starts_with($route->getActionName(), 'App\\Modules\\'))
        ->reject(fn (RoutingRoute $route) => in_array($route->getName(), PUBLIC_MODULE_ROUTES, true));

    expect($routes)->not->toBeEmpty();

    $missing = $routes
        ->reject(fn (RoutingRoute $route) => collect($route->gatherMiddleware())
            ->contains(fn ($middleware) => is_string($middleware) && str_starts_with($middleware, 'can:')))
        ->map(fn (RoutingRoute $route) => implode('|', $route->methods()).' '.$route->uri())
        ->values()
        ->all();

    expect($missing)->toBe([]);
});

it('los modelos de la ruta se resuelven dentro del condominio activo', function () {
    Route::middleware(['web', 'auth', 'condominium'])
        ->get('/_unit-probe/{unit}', fn (Unit $unit) => ['code' => $unit->code]);

    [$a, $b] = Condominium::factory()->count(2)->create();
    $user = User::factory()->create();
    app(AddMember::class)->handle($a, $user, CondominiumRole::Admin);
    $tenant = app(TenantContext::class);
    $unitA = $tenant->run($a->id, fn () => Unit::factory()->create(['code' => 'A-1']));
    $unitB = $tenant->run($b->id, fn () => Unit::factory()->create(['code' => 'B-1']));

    $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $a->id])
        ->getJson("/_unit-probe/{$unitA->id}")->assertOk()->assertJson(['code' => 'A-1']);

    $this->actingAs($user)->withSession([ResolveCondominium::SESSION_KEY => $a->id])
        ->getJson("/_unit-probe/{$unitB->id}")->assertNotFound();
});
