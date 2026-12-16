<?php

declare(strict_types=1);

use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use App\Shared\Tenancy\TenantMismatchException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    $this->tenant->forget();

    $this->a = Condominium::factory()->create();
    $this->b = Condominium::factory()->create();

    $this->unitA = $this->tenant->run($this->a->id, fn () => Unit::factory()->create(['code' => 'A-101']));
    $this->unitB = $this->tenant->run($this->b->id, fn () => Unit::factory()->create(['code' => 'B-101']));
});

it('lista solo las viviendas del condominio activo', function () {
    $codes = $this->tenant->run($this->a->id, fn () => Unit::query()->pluck('code')->all());

    expect($codes)->toBe(['A-101']);
});

it('no devuelve una vivienda de otro condominio al buscar por id', function () {
    $found = $this->tenant->run($this->a->id, fn () => Unit::query()->find($this->unitB->id));

    expect($found)->toBeNull();
});

it('findOrFail de una vivienda de otro condominio lanza ModelNotFound', function () {
    $this->tenant->run($this->a->id, fn () => Unit::query()->findOrFail($this->unitB->id));
})->throws(ModelNotFoundException::class);

it('no puede actualizar ni borrar viviendas de otro condominio', function () {
    $this->tenant->run($this->a->id, function () {
        $updated = Unit::query()->whereKey($this->unitB->id)->update(['code' => 'HACK']);
        $deleted = Unit::query()->whereKey($this->unitB->id)->delete();

        expect($updated)->toBe(0)->and($deleted)->toBe(0);
    });

    $still = $this->tenant->run($this->b->id, fn () => Unit::query()->find($this->unitB->id));

    expect($still)->not->toBeNull()->and($still->code)->toBe('B-101');
});

it('asigna el condominio activo al crear', function () {
    $unit = $this->tenant->run($this->b->id, fn () => Unit::factory()->create());

    expect($unit->condominium_id)->toBe($this->b->id);
});

it('rechaza crear una vivienda asignada a otro condominio', function () {
    $this->tenant->run($this->a->id, function () {
        $unit = new Unit(['code' => 'X-1']);
        $unit->condominium_id = $this->b->id;
        $unit->save();
    });
})->throws(TenantMismatchException::class);

it('no deja cambiar el condominio por asignación masiva', function () {
    $unit = $this->tenant->run($this->a->id, fn () => Unit::query()->create([
        'code' => 'M-1',
        'condominium_id' => $this->b->id, // se ignora: no está en $fillable
    ]));

    expect($unit->condominium_id)->toBe($this->a->id);
});

it('permite el mismo código de vivienda en condominios distintos', function () {
    $unit = $this->tenant->run($this->b->id, fn () => Unit::factory()->create(['code' => 'A-101']));

    expect($unit->code)->toBe('A-101')->and($unit->condominium_id)->toBe($this->b->id);
});

it('no permite repetir el código de vivienda dentro del mismo condominio', function () {
    $this->tenant->run($this->a->id, fn () => Unit::factory()->create(['code' => 'A-101']));
})->throws(QueryException::class);

it('consulta todos los condominios solo de forma explícita', function () {
    // Sin condominio activo: solo funciona quitando el scope a propósito.
    $total = Unit::query()->withoutGlobalScopes()->count();

    expect($total)->toBe(2);
});

it('restaura el condominio anterior después de run()', function () {
    $this->tenant->set($this->a->id);

    $this->tenant->run($this->b->id, fn () => expect($this->tenant->id())->toBe($this->b->id));

    expect($this->tenant->id())->toBe($this->a->id);
});
