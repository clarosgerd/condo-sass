<?php

declare(strict_types=1);

use App\Modules\Reservations\Http\Controllers\AmenityBlockController;
use App\Modules\Reservations\Http\Controllers\AmenityController;
use App\Modules\Reservations\Http\Controllers\CalendarController;
use App\Modules\Reservations\Http\Controllers\MyReservationController;
use App\Modules\Reservations\Http\Controllers\ReservationController;
use App\Modules\Reservations\Http\Controllers\ReservationReportController;
use App\Modules\Reservations\Http\Controllers\SignedPhotoController;
use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Models\Reservation;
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

    // RS2: bloqueos de un área (mantenimiento, feriados).
    Route::get('areas/{amenity}/bloqueos', [AmenityBlockController::class, 'index'])
        ->name('blocks.index')->can('update', 'amenity')->whereNumber('amenity');
    Route::post('areas/{amenity}/bloqueos', [AmenityBlockController::class, 'store'])
        ->name('blocks.store')->can('update', 'amenity')->whereNumber('amenity');
    Route::delete('areas/{amenity}/bloqueos/{block}', [AmenityBlockController::class, 'destroy'])
        ->name('blocks.destroy')->can('update', 'amenity')->whereNumber(['amenity', 'block'])->scopeBindings();

    // RS2: reservas. La administración reserva para una vivienda y cancela.
    Route::get('/', [ReservationController::class, 'index'])
        ->name('index')->can('viewAny', Reservation::class);
    // RS3: calendario de un área (día, semana, mes).
    Route::get('calendario', [CalendarController::class, 'show'])
        ->name('calendar')->can('viewAny', Reservation::class);
    // RE5 (REP-10): uso de las áreas, ingresos y garantías de un rango.
    Route::get('reporte', [ReservationReportController::class, 'index'])
        ->name('report')->can('viewAny', Reservation::class);
    Route::get('nueva', [ReservationController::class, 'create'])
        ->name('create')->can('create', Reservation::class);
    Route::post('/', [ReservationController::class, 'store'])
        ->name('store')->can('create', Reservation::class);
    Route::post('{reservation}/cancelar', [ReservationController::class, 'cancel'])
        ->name('cancel')->can('cancel', 'reservation')->whereNumber('reservation');
    // RS4: la administración responde los pedidos de los residentes.
    Route::post('{reservation}/aprobar', [ReservationController::class, 'approve'])
        ->name('approve')->can('decide', 'reservation')->whereNumber('reservation');
    Route::post('{reservation}/rechazar', [ReservationController::class, 'reject'])
        ->name('reject')->can('decide', 'reservation')->whereNumber('reservation');
    // RP1: la administración confirma que llegó el pago de la reserva.
    Route::post('{reservation}/confirmar-pago', [ReservationController::class, 'confirmPayment'])
        ->name('confirm-payment')->can('decide', 'reservation')->whereNumber('reservation');
    // RP4: después del uso, la administración devuelve o retiene la garantía.
    Route::post('{reservation}/garantia', [ReservationController::class, 'closeDeposit'])
        ->name('close-deposit')->can('decide', 'reservation')->whereNumber('reservation');
});

// RS5: la foto de un área para la app, por URL firmada. Sin sesión: la firma (que da la API) es la autorización.
Route::middleware('signed')->get('reservas/fotos/{condominium}/{amenity}', [SignedPhotoController::class, 'photo'])
    ->name('condominium.reservations.signed.photo')->whereNumber(['condominium', 'amenity']);

// RS4: "Mis reservas" del residente, para sus viviendas vigentes.
Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio/mis-reservas')->name('condominium.my-reservations.')->group(function () {
    Route::get('/', [MyReservationController::class, 'index'])
        ->name('index')->can('request', Reservation::class);
    Route::get('nueva', [MyReservationController::class, 'create'])
        ->name('create')->can('request', Reservation::class);
    Route::post('/', [MyReservationController::class, 'store'])
        ->middleware('throttle:10,1')->name('store')->can('request', Reservation::class);
    Route::post('{reservation}/cancelar', [MyReservationController::class, 'cancel'])
        ->name('cancel')->can('cancelOwn', 'reservation')->whereNumber('reservation');
});
