<?php

declare(strict_types=1);

use App\Modules\Access\Http\Controllers\AccessPointController;
use App\Modules\Access\Http\Controllers\GateController;
use App\Modules\Access\Http\Controllers\RestrictedPersonController;
use App\Modules\Access\Http\Controllers\VisitLogController;
use App\Modules\Access\Http\Controllers\VisitNotesController;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\RestrictedPerson;
use App\Modules\Access\Models\Visit;
use Illuminate\Support\Facades\Route;

/*
 * Rutas web del módulo Access (portería). Todas llevan `can:` (B6) y van dentro del condominio
 * activo.
 */

Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio/porteria')->name('condominium.access.')->group(function () {
    // K2: la pantalla del guardia. Registra ingresos y muestra los de hoy.
    Route::get('/', [GateController::class, 'index'])
        ->name('gate')->can('register', Visit::class);
    Route::post('ingresos', [GateController::class, 'store'])
        ->name('visits.store')->can('register', Visit::class);
    // K3: salida de una o varias visitas ("Registrar salidas").
    Route::post('salidas', [GateController::class, 'exits'])
        ->name('visits.exits')->can('register', Visit::class);
    // L2: visitantes anteriores por CI, para completar el formulario.
    Route::get('sugerencias', [GateController::class, 'suggestions'])
        ->name('visits.suggestions')->can('register', Visit::class);

    // M2: editar las observaciones, desde portería y desde la bitácora.
    Route::put('visitas/{visit}/observaciones', [VisitNotesController::class, 'update'])
        ->name('visits.notes')->can('updateNotes', 'visit')->whereNumber('visit');

    // M1: la bitácora (administración y directorio).
    Route::get('bitacora', [VisitLogController::class, 'index'])
        ->name('log')->can('viewAny', Visit::class);

    // L1: personas restringidas. Las lleva la administración; portería recibe la lista al registrar.
    Route::get('restringidos', [RestrictedPersonController::class, 'index'])
        ->name('restricted.index')->can('viewAny', RestrictedPerson::class);
    Route::post('restringidos', [RestrictedPersonController::class, 'store'])
        ->name('restricted.store')->can('create', RestrictedPerson::class);
    Route::put('restringidos/{restrictedPerson}', [RestrictedPersonController::class, 'update'])
        ->name('restricted.update')->can('update', 'restrictedPerson')->whereNumber('restrictedPerson');

    // K1: puntos de acceso. Los configura la administración.
    Route::get('puntos-de-acceso', [AccessPointController::class, 'index'])
        ->name('points.index')->can('viewAny', AccessPoint::class);
    Route::post('puntos-de-acceso', [AccessPointController::class, 'store'])
        ->name('points.store')->can('create', AccessPoint::class);
    Route::put('puntos-de-acceso/{accessPoint}', [AccessPointController::class, 'update'])
        ->name('points.update')->can('update', 'accessPoint')->whereNumber('accessPoint');
});
