<?php

declare(strict_types=1);

use App\Modules\Exports\Http\Controllers\ExportController;
use App\Modules\Exports\Models\Export;
use Illuminate\Support\Facades\Route;

/*
 * Rutas web del módulo Exports. Todas llevan `can:` (B6) y van dentro del condominio activo. Qué
 * listado puede exportar cada uno lo decide además el registro, con la habilidad de su tipo.
 */

Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio/exportaciones')->name('condominium.exports.')->group(function () {
    // J1: las exportaciones propias, una nueva (con los filtros de la URL) y la descarga de una de la cola.
    Route::get('/', [ExportController::class, 'index'])
        ->name('index')->can('viewAny', Export::class);
    Route::get('nueva/{type}', [ExportController::class, 'create'])
        ->name('create')->can('viewAny', Export::class)->where('type', '[a-z0-9.-]+');
    Route::get('{export}/descargar', [ExportController::class, 'download'])
        ->name('download')->can('download', 'export')->whereNumber('export');
});
