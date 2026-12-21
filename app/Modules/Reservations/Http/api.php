<?php

declare(strict_types=1);

use App\Modules\Reservations\Http\Controllers\Api\ReservationController;
use App\Modules\Reservations\Models\Reservation;
use Illuminate\Support\Facades\Route;

/*
 * RS5: API v1 de Reservations (04-api-movil). Dentro del condominio de `X-Condominium-Id`; todas llevan
 * `can:`. Son para residentes con vivienda vigente, como "Mis reservas".
 */

Route::get('amenities', [ReservationController::class, 'amenities'])
    ->name('amenities.index')->can('request', Reservation::class);
Route::get('amenities/{amenity}/availability', [ReservationController::class, 'availability'])
    ->name('amenities.availability')->can('request', Reservation::class)->whereNumber('amenity');

Route::prefix('reservations')->name('reservations.')->whereNumber('reservation')->group(function () {
    Route::get('/', [ReservationController::class, 'index'])
        ->name('index')->can('request', Reservation::class);
    Route::post('/', [ReservationController::class, 'store'])
        ->middleware('throttle:10,1')->name('store')->can('request', Reservation::class);
    Route::delete('{reservation}', [ReservationController::class, 'destroy'])
        ->name('destroy')->can('cancelOwn', 'reservation');
});
