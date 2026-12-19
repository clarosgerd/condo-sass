<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Http\Listing;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * C8: búsqueda, orden y paginación de los listados.
 */

it('lee la query y descarta orden, dirección y tamaño que no están permitidos', function () {
    $listing = Listing::fromRequest(
        Request::create('/x', 'GET', ['q' => '  hola ', 'sort' => 'password', 'direction' => 'sideways', 'per_page' => '1000']),
        ['name' => 'name'],
        defaultSort: 'name',
    );

    expect($listing->filters())->toBe(['q' => 'hola', 'sort' => 'name', 'direction' => 'asc', 'per_page' => 25]);

    $listing = Listing::fromRequest(
        Request::create('/x', 'GET', ['sort' => 'name', 'direction' => 'DESC', 'per_page' => '50']),
        ['name' => 'name'],
    );

    expect($listing->filters())->toBe(['q' => '', 'sort' => 'name', 'direction' => 'desc', 'per_page' => 50]);
});

it('el orden solo usa la columna declarada, nunca lo que viene en la query', function () {
    $query = Organization::query();
    Listing::fromRequest(Request::create('/x', 'GET', ['sort' => 'id; drop table users']), ['name' => 'name'])->sort($query);

    expect($query->toBase()->orders)->toBeNull();

    $query = Organization::query();
    Listing::fromRequest(Request::create('/x', 'GET', ['sort' => 'condos', 'direction' => 'desc']), ['condos' => 'condominiums_count'])->sort($query);

    expect($query->toBase()->orders)->toBe([['column' => 'condominiums_count', 'direction' => 'desc']]);
});

it('las viviendas se ordenan, paginan y conservan los filtros en los enlaces', function () {
    $condominium = Condominium::factory()->create();
    $admin = User::factory()->create();
    app(AddMember::class)->handle($condominium, $admin, CondominiumRole::Admin);
    app(TenantContext::class)->run($condominium->id, function () {
        foreach (['A-1', 'A-2', 'A-3', 'B-1', 'B-2', 'B-3', 'C-1', 'C-2', 'C-3', 'C-4', 'C-5'] as $code) {
            Unit::factory()->create(['code' => $code, 'block' => $code[0]]);
        }
    });

    $this->actingAs($admin)->get('/condominio/viviendas?sort=code&direction=desc&per_page=10')
        ->assertInertia(fn (Assert $page) => $page
            ->where('units.data.0.code', 'C-5')
            ->where('units.per_page', 10)
            ->where('units.last_page', 2)
            ->where('units.total', 11)
            ->where('filters.sort', 'code')
            ->where('filters.direction', 'desc')
            ->where('filters.per_page', 10)
            ->where('units.next_page_url', fn (string $url) => str_contains($url, 'sort=code') && str_contains($url, 'per_page=10')));

    $this->actingAs($admin)->get('/condominio/viviendas?sort=code&direction=desc&per_page=10&page=2')
        ->assertInertia(fn (Assert $page) => $page->has('units.data', 1)->where('units.data.0.code', 'A-1'));

    // Un orden desconocido se ignora: queda el de por defecto.
    $this->actingAs($admin)->get('/condominio/viviendas?sort=residents_count;--&direction=desc')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('filters.sort', 'code')->where('units.data.0.code', 'C-5'));
});

it('las administradoras se buscan y ordenan', function () {
    $superadmin = User::factory()->superadmin()->create();
    $andina = Organization::factory()->create(['name' => 'Gestora Andina', 'contact_email' => 'hola@andina.bo']);
    Organization::factory()->create(['name' => 'Bienes del Sur']);
    Condominium::factory()->count(2)->create(['organization_id' => $andina->id]);

    $this->actingAs($superadmin)->get('/plataforma/organizaciones?q=ANDINA.bo')
        ->assertInertia(fn (Assert $page) => $page->where('organizations.total', 1)->where('filters.q', 'ANDINA.bo'));

    $this->actingAs($superadmin)->get('/plataforma/organizaciones?sort=condominiums&direction=desc')
        ->assertInertia(fn (Assert $page) => $page->where('organizations.data.0.name', 'Gestora Andina'));

    $this->actingAs($superadmin)->get('/plataforma/organizaciones')
        ->assertInertia(fn (Assert $page) => $page->where('organizations.data.0.name', 'Bienes del Sur'));
});
