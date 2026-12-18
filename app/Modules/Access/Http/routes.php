<?php

declare(strict_types=1);

use App\Modules\Access\Http\Controllers\AccessPointController;
use App\Modules\Access\Models\AccessPoint;
use Illuminate\Support\Facades\Route;

/*
 * Rutas web del módulo Access (portería). Todas llevan `can:` (B6) y van dentro del condominio
 * activo.
 */

Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio/porteria')->name('condominium.access.')->group(function () {
    // K1: puntos de acceso. Los configura la administración.
    Route::get('puntos-de-acceso', [AccessPointController::class, 'index'])
        ->name('points.index')->can('viewAny', AccessPoint::class);
    Route::post('puntos-de-acceso', [AccessPointController::class, 'store'])
        ->name('points.store')->can('create', AccessPoint::class);
    Route::put('puntos-de-acceso/{accessPoint}', [AccessPointController::class, 'update'])
        ->name('points.update')->can('update', 'accessPoint')->whereNumber('accessPoint');
});
