<?php

declare(strict_types=1);

use App\Modules\Reservations\Http\Controllers\AmenityController;
use App\Modules\Reservations\Models\Amenity;
use Illuminate\Support\Facades\Route;

/*
 * Rutas web del módulo Reservations. Todas llevan `can:` (B6) y van dentro del condominio activo.
 */

Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio/reservas')->name('condominium.reservations.')->group(function () {
    // RS1: áreas comunes y sus reglas. La edición va por POST: un PUT multipart no trae la foto en PHP.
    Route::get('areas', [AmenityController::class, 'index'])
        ->name('amenities.index')->can('viewAny', Amenity::class);
    Route::get('areas/nueva', [AmenityController::class, 'create'])
        ->name('amenities.create')->can('create', Amenity::class);
    Route::post('areas', [AmenityController::class, 'store'])
        ->name('amenities.store')->can('create', Amenity::class);
    Route::get('areas/{amenity}/editar', [AmenityController::class, 'edit'])
        ->name('amenities.edit')->can('update', 'amenity')->whereNumber('amenity');
    Route::post('areas/{amenity}', [AmenityController::class, 'update'])
        ->name('amenities.update')->can('update', 'amenity')->whereNumber('amenity');
    Route::get('areas/{amenity}/foto', [AmenityController::class, 'photo'])
        ->name('amenities.photo')->can('view', 'amenity')->whereNumber('amenity');
});
