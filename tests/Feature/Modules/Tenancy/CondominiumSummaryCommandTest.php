<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\RunForEachCondominium;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    $this->tenant->forget();
});

it('recorre solo los condominios de administradoras activas, cada uno con su contexto', function () {
    [$a, $b] = Condominium::factory()->count(2)->create();
    $suspended = Condominium::factory()->create([
        'organization_id' => Organization::factory()->suspended()->create()->id,
    ]);

    $seen = [];
    $count = app(RunForEachCondominium::class)->handle(function (Condominium $condominium) use (&$seen) {
        $seen[] = [$condominium->id, $this->tenant->id()];
    });

    expect($count)->toBe(2)
        ->and($seen)->toBe([[$a->id, $a->id], [$b->id, $b->id]])
        ->and($seen)->not->toContain([$suspended->id, $suspended->id])
        ->and($this->tenant->has())->toBeFalse();
});

it('el comando de ejemplo muestra las viviendas de cada condominio', function () {
    $a = Condominium::factory()->create(['name' => 'Torres del Sur']);
    $b = Condominium::factory()->create(['name' => 'Jardines']);
    $this->tenant->run($a->id, function () {
        Unit::factory()->count(2)->create();
        Unit::factory()->create(['is_active' => false]);
    });
    $this->tenant->run($b->id, fn () => Unit::factory()->create());

    $this->artisan('condominios:resumen')
        ->expectsTable(['Id', 'Condominio', 'Viviendas', 'Activas'], [
            [$a->id, 'Torres del Sur', 3, 2],
            [$b->id, 'Jardines', 1, 1],
        ])
        ->assertSuccessful();
});

it('el comando avisa si no hay condominios activos', function () {
    $this->artisan('condominios:resumen')
        ->expectsOutputToContain('No hay condominios activos.')
        ->assertSuccessful();
});
