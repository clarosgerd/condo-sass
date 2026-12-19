<?php

declare(strict_types=1);

use App\Modules\Tenancy\Models\Condominium;
use App\Shared\Tenancy\NoTenantContextException;
use App\Shared\Tenancy\Sequences;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->tenant = app(TenantContext::class);
    $this->tenant->forget();
});

it('entrega correlativos consecutivos por clave', function () {
    $condominium = Condominium::factory()->create();

    $values = $this->tenant->run($condominium->id, function () {
        $sequences = app(Sequences::class);

        return [
            $sequences->next('tasks'),
            $sequences->next('tasks'),
            $sequences->next('recurring_tasks'),
            $sequences->next('tasks'),
        ];
    });

    expect($values)->toBe([1, 2, 1, 3]);
});

it('lleva correlativos independientes por condominio', function () {
    [$a, $b] = Condominium::factory()->count(2)->create();

    $first = $this->tenant->run($a->id, fn () => [app(Sequences::class)->next('tasks'), app(Sequences::class)->next('tasks')]);
    $other = $this->tenant->run($b->id, fn () => app(Sequences::class)->next('tasks'));
    $next = $this->tenant->run($a->id, fn () => app(Sequences::class)->next('tasks'));

    expect($first)->toBe([1, 2])->and($other)->toBe(1)->and($next)->toBe(3);
});

it('si la transacción que pidió el número se revierte, el número se vuelve a usar', function () {
    $condominium = Condominium::factory()->create();

    $values = $this->tenant->run($condominium->id, function () {
        $sequences = app(Sequences::class);
        $first = $sequences->next('receipts');

        try {
            DB::transaction(function () use ($sequences) {
                $sequences->next('receipts');

                throw new RuntimeException('falla el guardado del recibo');
            });
        } catch (RuntimeException) {
            // esperado
        }

        return [$first, $sequences->next('receipts')];
    });

    expect($values)->toBe([1, 2]);
});

it('falla sin condominio activo', function () {
    app(Sequences::class)->next('tasks');
})->throws(NoTenantContextException::class);

it('rechaza una clave vacía o demasiado larga', function (string $key) {
    $condominium = Condominium::factory()->create();

    $this->tenant->run($condominium->id, fn () => app(Sequences::class)->next($key));
})->with(['vacía' => '', 'de 61 caracteres' => str_repeat('k', 61)])
    ->throws(InvalidArgumentException::class);
