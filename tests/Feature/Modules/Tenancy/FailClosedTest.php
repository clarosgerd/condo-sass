<?php

declare(strict_types=1);

use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\NoTenantContextException;
use App\Shared\Tenancy\TenantContext;
use App\Shared\Tenancy\TenantMismatchException;

beforeEach(function () {
    app(TenantContext::class)->forget();
});

it('lanza excepción al consultar sin condominio activo', function () {
    Unit::query()->get();
})->throws(NoTenantContextException::class);

it('lanza excepción al contar sin condominio activo', function () {
    Unit::query()->count();
})->throws(NoTenantContextException::class);

it('lanza excepción al crear sin condominio activo', function () {
    Unit::factory()->create();
})->throws(NoTenantContextException::class);

it('lanza excepción al crear sin condominio activo aunque el registro traiga su condominio', function () {
    $condominium = Condominium::factory()->create();

    $unit = new Unit(['code' => 'A-1']);
    $unit->condominium_id = $condominium->id;
    $unit->save();
})->throws(NoTenantContextException::class);

it('no deja mudar un registro a otro condominio', function () {
    [$a, $b] = Condominium::factory()->count(2)->create();
    $tenant = app(TenantContext::class);

    $tenant->run($a->id, function () use ($b) {
        $unit = Unit::factory()->create();
        $unit->condominium_id = $b->id;
        $unit->save();
    });
})->throws(TenantMismatchException::class);

it('idOrFail lanza excepción si no hay contexto', function () {
    app(TenantContext::class)->idOrFail();
})->throws(NoTenantContextException::class);

it('run() restaura el contexto aunque el bloque falle', function () {
    $tenant = app(TenantContext::class);

    try {
        $tenant->run(99, fn () => throw new RuntimeException('falla'));
    } catch (RuntimeException) {
        // esperado
    }

    expect($tenant->has())->toBeFalse();
});
