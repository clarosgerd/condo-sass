<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Models\Plan;

/*
 * LP1: la página comercial en `/`, en Blade. Los precios salen de los planes activos con precio; la
 * Demo, los inactivos y los que no tienen precio no se muestran.
 */

beforeEach(function () {
    config(['app.name' => 'Condozaz']);
});

it('se ve sin sesión, con la marca y el registro', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('<title>Condozaz · Administración de condominios</title>', false)
        ->assertSee('name="description"', false)
        ->assertSee('og:image', false)
        ->assertSee('Registrá tu administradora')
        ->assertSee(route('signup.create'), false)
        ->assertSee('Ingresar')
        ->assertDontSee('Entrar al panel');
});

it('con sesión ofrece entrar al panel', function () {
    $this->actingAs(User::factory()->create())
        ->get('/')
        ->assertOk()
        ->assertSee('Entrar al panel')
        ->assertSee(route('dashboard'), false);
});

it('muestra solo los planes activos con precio, ordenados por viviendas', function () {
    // Las migraciones crean Básico, Premium, Profesional y Demo sin precio.
    Plan::query()->where('name', 'Premium')->update(['monthly_price' => 15000, 'usage_rate' => 200, 'unit_price' => 0]);
    Plan::query()->where('name', 'Profesional')->update(['monthly_price' => 60000, 'usage_rate' => 250, 'unit_price' => 300]);
    Plan::query()->where('name', 'Básico')->update(['monthly_price' => 9000, 'is_active' => false]);
    Plan::query()->where('is_demo', true)->update(['monthly_price' => 100]);

    $response = $this->get('/')->assertOk();

    $response->assertSee('id="precios"', false)
        ->assertSeeInOrder(['Premium', '51 a 150 viviendas', 'Bs. 150,00', '2 % de lo recaudado', 'Profesional', 'Más de 150 viviendas', 'Bs. 600,00', '2,5 % de lo recaudado', 'Bs. 3,00 por vivienda', Plan::FEATURES[Plan::UTILITIES]])
        ->assertDontSee('Bs. 90,00')
        ->assertDontSee('Bs. 1,00');

    // Premium va con 0 por vivienda: no se muestra la línea.
    expect(substr_count($response->getContent(), 'por vivienda</li>'))->toBe(1);
});

it('sin planes con precio no muestra la sección de precios', function () {
    $this->get('/')
        ->assertOk()
        ->assertDontSee('id="precios"', false);
});
