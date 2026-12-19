<?php

declare(strict_types=1);

use App\Modules\Access\Http\Controllers\Api\GuardRestrictedController;
use App\Modules\Access\Http\Controllers\Api\GuardSetupController;
use App\Modules\Access\Http\Controllers\Api\GuardVisitController;
use App\Modules\Access\Models\Visit;
use Illuminate\Support\Facades\Route;

/*
 * M3: API v1 del guardia (04-api-movil.md §6). Las carga el provider con prefijo `api/v1` y
 * ['api', 'auth:sanctum', 'throttle:api', 'condominium.api']: todo es del condominio de
 * `X-Condominium-Id`. Todas piden access.register, como la pantalla de portería.
 */
Route::prefix('guard')->name('guard.')->group(function () {
    // M4: puntos, viviendas y tipos para armar el formulario.
    Route::get('setup', [GuardSetupController::class, 'show'])
        ->name('setup')->can('register', Visit::class);
    Route::post('visits', [GuardVisitController::class, 'store'])
        ->name('visits.store')->can('register', Visit::class);
    Route::post('visits/exit-batch', [GuardVisitController::class, 'exitBatch'])
        ->name('visits.exit-batch')->can('register', Visit::class);
    Route::post('visits/{visit}/exit', [GuardVisitController::class, 'exit'])
        ->name('visits.exit')->can('register', Visit::class)->whereNumber('visit');
    Route::get('restricted', [GuardRestrictedController::class, 'index'])
        ->name('restricted')->can('register', Visit::class);
});
