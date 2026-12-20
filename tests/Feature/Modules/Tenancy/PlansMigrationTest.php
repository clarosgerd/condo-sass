<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

/*
 * D8: la migración de planes lleva el texto libre de `organizations.plan` a la tabla `plans`.
 */

it('convierte el plan de texto libre en planes y vuelve atrás', function () {
    $migration = require base_path('app/Modules/Tenancy/Database/Migrations/2026_12_16_100016_create_plans_table.php');
    // X6 apunta a `plans`: se deshace antes, como en un rollback de verdad.
    $nextPlan = require base_path('app/Modules/Tenancy/Database/Migrations/2026_12_20_100058_add_next_plan_to_organizations.php');

    $nextPlan->down();
    $migration->down();

    $now = now();
    DB::table('organizations')->insert([
        ['name' => 'Andina', 'country' => 'BO', 'plan' => 'hasta 50', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
        ['name' => 'Bolívar', 'country' => 'BO', 'plan' => 'hasta 50', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
        ['name' => 'Cusi', 'country' => 'BO', 'plan' => null, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
    ]);

    $migration->up();

    $plan = DB::table('plans')->sole();
    expect($plan->name)->toBe('hasta 50')
        ->and($plan->max_units)->toBeNull()
        ->and(DB::table('organizations')->where('plan_id', $plan->id)->pluck('name')->sort()->values()->all())->toBe(['Andina', 'Bolívar'])
        ->and(DB::table('organizations')->where('name', 'Cusi')->value('plan_id'))->toBeNull();

    $migration->down();
    expect(DB::table('organizations')->where('name', 'Andina')->value('plan'))->toBe('hasta 50');

    $migration->up();
    $nextPlan->up();
});
