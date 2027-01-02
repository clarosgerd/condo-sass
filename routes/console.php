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

// Bloque U: avisa a la administración que su QR de cobro está por vencer (una vez por vencimiento).
Schedule::command('cobranza:avisar-qr')->dailyAt('08:00')->timezone('America/La_Paz')->withoutOverlapping();

// RC2: crea las tareas de las recurrentes, antes del aviso de vencimientos (idempotente).
Schedule::command('tareas:generar-recurrentes')->dailyAt('06:00')->timezone('America/La_Paz')->withoutOverlapping();
// T3: avisa de las tareas que vencen mañana u hoy (una vez por fecha límite).
Schedule::command('tareas:avisar-vencimientos')->dailyAt('07:30')->timezone('America/La_Paz')->withoutOverlapping();

// RES-09: recuerda las reservas de mañana y el saldo o la garantía por vencer (una vez por reserva).
Schedule::command('reservas:recordar')->dailyAt('08:00')->timezone('America/La_Paz')->withoutOverlapping();
// V3: cobros por QR. El aviso del proveedor puede no llegar: se consulta igual.
Schedule::command('cobros:consultar')->everyFiveMinutes()->withoutOverlapping(10);
// VT1 (COM-03): cierra las votaciones vencidas y recuerda a los que faltan el día antes del cierre.
Schedule::command('votaciones:procesar')->everyFifteenMinutes()->withoutOverlapping(10);
// MT1 (COM-04): el recordatorio del día antes de cada reunión convocada.
Schedule::command('reuniones:procesar')->everyFifteenMinutes()->withoutOverlapping(10);

// FV1 (ACC-16): las fotos de visitas se borran al pasar el plazo de cada condominio.
Schedule::command('porteria:borrar-fotos')->dailyAt('03:00')->timezone('America/La_Paz')->withoutOverlapping();

// RD1 (ACC-17): cierra las vueltas de ronda que terminaron y avisa las que no se hicieron.
Schedule::command('porteria:cerrar-rondas')->everyFifteenMinutes()->withoutOverlapping(10);

// X6: los cambios de plan pedidos rigen el 1.º del mes.
Schedule::command('plataforma:aplicar-cambios-de-plan')->dailyAt('00:10')->timezone('America/La_Paz')->withoutOverlapping();

// SP3 (doc 22): la administradora Demo vuelve a sus datos de ejemplo. LP2: todos los días, porque
// desde la página comercial la prueba cualquiera.
Schedule::command('plataforma:reiniciar-demo --si-existe --force')->dailyAt('03:00')->timezone('America/La_Paz')->withoutOverlapping();

// X4: rechaza las solicitudes de registro que no pagaron el primer mes en 7 días.
Schedule::command('plataforma:vencer-solicitudes')->dailyAt('07:00')->timezone('America/La_Paz')->withoutOverlapping();

// J1: borra las exportaciones de la cola con más de 7 días (y sus archivos).
Schedule::command('exportaciones:limpiar')->dailyAt('03:00')->timezone('America/La_Paz')->withoutOverlapping();

// PE4: documentos del personal por vencer, a la administradora; turnos sin cubrir, cada 15 minutos.
Schedule::command('personal:avisar-documentos')->dailyAt('07:00')->timezone('America/La_Paz')->withoutOverlapping();
Schedule::command('personal:avisar-turnos')->everyFifteenMinutes()->withoutOverlapping(10);
