<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// D5: borra las sesiones de la app vencidas hace más de un día; sus tokens push caen en cascada.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// H2: multas por mora y recordatorios de cada condominio, a primera hora (idempotente).
Schedule::command('cobranza:aplicar-mora')->dailyAt('06:00')->timezone('America/La_Paz')->withoutOverlapping();
