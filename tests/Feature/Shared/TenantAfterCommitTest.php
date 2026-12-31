<?php

declare(strict_types=1);

use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/*
 * Un aviso que se deja para después del commit corre en el condominio de cuando se dejó, aunque la
 * transacción de más afuera se cierre en otro contexto (como al reiniciar la Demo).
 */

it('corre después del commit en el condominio de cuando se dejó', function () {
    $tenant = app(TenantContext::class);
    $seen = [];

    DB::transaction(function () use ($tenant, &$seen) {
        $note = function () use ($tenant, &$seen) {
            $seen[] = $tenant->id();
        };
        $tenant->run(7, fn () => $tenant->afterCommit($note));
        $tenant->run(9, fn () => DB::afterCommit($note));

        expect($seen)->toBe([]);
    });

    // DB::afterCommit solo ya no sabe de qué condominio era; el nuevo sí, y deja el contexto como estaba.
    expect($seen)->toBe([7, null])->and($tenant->id())->toBeNull();
});

it('sin condominio activo corre sin ninguno, aunque haya uno al momento del commit', function () {
    $tenant = app(TenantContext::class);
    $seen = 'sin correr';

    $tenant->run(3, function () use ($tenant, &$seen) {
        DB::transaction(function () use ($tenant, &$seen) {
            $tenant->forget();
            $tenant->afterCommit(function () use ($tenant, &$seen) {
                $seen = $tenant->id();
            });
            $tenant->set(3);
        });

        expect($tenant->id())->toBe(3);
    });

    expect($seen)->toBeNull();
});
