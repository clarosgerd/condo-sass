<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Support\Support\UserGuides;
use App\Modules\Tenancy\Actions\AddMember;
use App\Modules\Tenancy\Actions\AddOrganizationManager;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Authorization\TenantAuthorization;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;

/*
 * GU1: el panel de ayuda muestra las guías de docs/guia-*.md según el rol en el condominio activo. La
 * administración ve las tres; el residente y la guardia, solo la suya.
 */

beforeEach(function () {
    $this->organization = Organization::factory()->create();
    $this->condominium = Condominium::factory()->create(['organization_id' => $this->organization->id]);

    $this->member = function (CondominiumRole ...$roles): User {
        $user = User::factory()->create();

        foreach ($roles as $role) {
            app(AddMember::class)->handle($this->condominium, $user, $role);
        }

        return $user;
    };

    $this->keys = fn (User $user) => $this->actingAs($user)
        ->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id])
        ->getJson('/ayuda/guias')
        ->assertOk()
        ->json('guides.*.key');
});

it('le da a cada rol su guía', function (CondominiumRole $role, array $keys) {
    expect(($this->keys)(($this->member)($role)))->toBe($keys);
})->with([
    'administrador' => [CondominiumRole::Admin, ['administradora', 'residentes', 'porteria']],
    'directorio' => [CondominiumRole::Board, ['administradora']],
    'contador' => [CondominiumRole::Accountant, ['administradora']],
    'mantenimiento' => [CondominiumRole::Maintenance, ['administradora']],
    'guardia' => [CondominiumRole::Guard, ['porteria']],
    'propietario' => [CondominiumRole::Owner, ['residentes']],
    'inquilino' => [CondominiumRole::Tenant, ['residentes']],
]);

it('junta las guías de quien tiene dos roles', function () {
    expect(($this->keys)(($this->member)(CondominiumRole::Owner, CondominiumRole::Board)))
        ->toBe(['administradora', 'residentes']);
});

it('sin condominio activo muestra las de la administradora', function () {
    $manager = User::factory()->create(['email' => 'nueva@demo.test']);
    app(AddOrganizationManager::class)->handle(Organization::factory()->create(), 'nueva@demo.test');

    $this->actingAs($manager)->getJson('/ayuda/guias')
        ->assertOk()
        ->assertJsonPath('guides.0.key', 'administradora');
});

it('pide sesión', function () {
    $this->getJson('/ayuda/guias')->assertUnauthorized();
});

it('arma el índice, quita el título y cambia los links entre guías', function () {
    $guide = $this->actingAs(($this->member)(CondominiumRole::Admin))
        ->withSession([ResolveCondominium::SESSION_KEY => $this->condominium->id])
        ->getJson('/ayuda/guias')
        ->json('guides.0');

    expect($guide['title'])->toBe('Guía para una administradora nueva')
        ->and($guide['html'])->not->toContain('<h1')
        ->and($guide['sections'][0])->toBe(['id' => 'administradora-antes-de-empezar', 'title' => 'Antes de empezar'])
        ->and($guide['html'])->toContain('<h2 id="administradora-antes-de-empezar">')
        ->and($guide['html'])->toContain('href="#guia-residentes"')
        ->and($guide['html'])->toContain('href="#guia-porteria"')
        // El link a la demo de reservas queda como texto: ese documento no está en el panel.
        ->and($guide['html'])->not->toContain('demo-reservas.md')
        ->and($guide['html'])->toContain('demo de reservas')
        ->and($guide['html'])->toContain('<table>');
});

it('escapa el HTML que venga en el Markdown', function () {
    $base = sys_get_temp_dir().'/guias-'.uniqid();
    mkdir($base);

    foreach (UserGuides::FILES as $file) {
        file_put_contents($base.'/'.$file, "# Guía\n\n## Parte\n\n<script>alert(1)</script>\n\n[x](javascript:alert(1))\n");
    }

    $guides = new UserGuides(app(TenantAuthorization::class), app(TenantContext::class), $base);
    $html = $guides->render(['residentes'])[0]['html'];

    expect($html)->not->toContain('<script>')
        ->and($html)->toContain('&lt;script&gt;')
        ->and($html)->not->toContain('javascript:');
});
