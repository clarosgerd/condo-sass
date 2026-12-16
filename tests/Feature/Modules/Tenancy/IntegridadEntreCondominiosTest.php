<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * Defensa en la base: aunque el código se saltee el scope, un residente o una invitación no pueden
 * apuntar a una vivienda de otro condominio (clave foránea compuesta condominium_id + unit_id).
 */

beforeEach(function () {
    $tenant = app(TenantContext::class);
    [$this->a, $this->b] = Condominium::factory()->count(2)->create();
    $this->unitB = $tenant->run($this->b->id, fn () => Unit::factory()->create());
    $this->user = User::factory()->create();
});

it('la base rechaza un residente del condominio A en una vivienda del B', function () {
    DB::table('unit_residents')->insert([
        'condominium_id' => $this->a->id, 'unit_id' => $this->unitB->id, 'user_id' => $this->user->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
})->throws(QueryException::class);

it('la base rechaza una invitación del condominio A a una vivienda del B', function () {
    DB::table('user_invitations')->insert([
        'condominium_id' => $this->a->id, 'unit_id' => $this->unitB->id, 'email' => 'x@example.com',
        'role' => 'owner', 'token_hash' => str_repeat('a', 64), 'expires_at' => now()->addDay(),
        'created_at' => now(), 'updated_at' => now(),
    ]);
})->throws(QueryException::class);

it('acepta un residente y una invitación sin vivienda dentro del mismo condominio', function () {
    DB::table('unit_residents')->insert([
        'condominium_id' => $this->b->id, 'unit_id' => $this->unitB->id, 'user_id' => $this->user->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('user_invitations')->insert([
        'condominium_id' => $this->a->id, 'unit_id' => null, 'email' => 'y@example.com',
        'role' => 'guard', 'token_hash' => str_repeat('b', 64), 'expires_at' => now()->addDay(),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    expect(DB::table('unit_residents')->count())->toBe(1)
        ->and(DB::table('user_invitations')->count())->toBe(1);
});

it('todas las tablas del módulo guardan las fechas con zona horaria', function () {
    $sinZona = collect(DB::select(
        "select table_name, column_name from information_schema.columns
         where table_schema = current_schema() and data_type = 'timestamp without time zone'
           and table_name in ('organizations','condominiums','memberships','units','unit_residents','user_invitations','sequences')"
    ))->map(fn ($c) => "{$c->table_name}.{$c->column_name}")->all();

    expect($sinZona)->toBe([]);
});
