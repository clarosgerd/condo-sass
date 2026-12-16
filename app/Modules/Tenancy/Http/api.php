<?php

declare(strict_types=1);

use App\Modules\Tenancy\Http\Controllers\Api\MyUnitsController;
use App\Modules\Tenancy\Models\Unit;
use Illuminate\Support\Facades\Route;

/*
 * API v1 del módulo Tenancy (04-api-movil.md). Las carga el provider con prefijo `api/v1` y
 * ['api', 'auth:sanctum', 'throttle:api', 'condominium.api']: todas van dentro del condominio de
 * `X-Condominium-Id`. Como las web, todas llevan `can:` (RoutesAuthorizationTest).
 */
Route::get('units', [MyUnitsController::class, 'index'])
    ->name('units.index')->can('viewMine', Unit::class);
