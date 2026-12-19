<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

/*
 * Las fechas se guardan como timestamptz y la app corre en UTC. Si la sesión de PostgreSQL usara la
 * zona del servidor, cada fecha escrita quedaría corrida (pasó con el homelab en America/La_Paz).
 */

it('la sesión de PostgreSQL está en UTC', function () {
    expect(DB::selectOne('show timezone')->TimeZone)->toBe('UTC');
});

it('una fecha escrita por la app se lee como el mismo instante', function () {
    DB::statement('create temporary table tz_probe (t timestamptz)');
    $now = now()->startOfSecond();

    DB::table('tz_probe')->insert(['t' => $now]);

    $epoch = (int) DB::selectOne('select extract(epoch from t) as e from tz_probe')->e;

    expect($epoch)->toBe($now->getTimestamp());
});
