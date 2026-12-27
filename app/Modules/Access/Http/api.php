<?php

declare(strict_types=1);

use App\Modules\Access\Http\Controllers\Api\AlarmController;
use App\Modules\Access\Http\Controllers\Api\GuardAlarmController;
use App\Modules\Access\Http\Controllers\Api\GuardInvitationController;
use App\Modules\Access\Http\Controllers\Api\GuardOfflineController;
use App\Modules\Access\Http\Controllers\Api\GuardRestrictedController;
use App\Modules\Access\Http\Controllers\Api\GuardSetupController;
use App\Modules\Access\Http\Controllers\Api\GuardVisitController;
use App\Modules\Access\Http\Controllers\Api\GuardVisitPhotoController;
use App\Modules\Access\Http\Controllers\Api\HouseholdController;
use App\Modules\Access\Http\Controllers\Api\InvitationController;
use App\Modules\Access\Http\Controllers\Api\LostFoundController;
use App\Modules\Access\Http\Controllers\Api\ResidentVisitController;
use App\Modules\Access\Http\Controllers\Api\RoundScanController;
use App\Modules\Access\Http\Controllers\Api\VisitSyncController;
use App\Modules\Access\Models\Alarm;
use App\Modules\Access\Models\LostFoundPost;
use App\Modules\Access\Models\RoundCheckpoint;
use App\Modules\Access\Models\UnitPet;
use App\Modules\Access\Models\UnitVehicle;
use App\Modules\Access\Models\Visit;
use App\Modules\Access\Models\VisitInvitation;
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
    // RD1 (ACC-17): rondas: puntos y vueltas en curso, y las pasadas en lote.
    Route::get('rounds', [RoundScanController::class, 'show'])
        ->name('rounds.show')->can('scan', RoundCheckpoint::class);
    Route::post('rounds/scans', [RoundScanController::class, 'store'])
        ->name('rounds.scans.store')->can('scan', RoundCheckpoint::class);
    // FV1 (ACC-16): fotos de una visita, hasta dos.
    Route::get('visits/{visit}/photos', [GuardVisitPhotoController::class, 'index'])
        ->name('visits.photos.index')->can('photos', 'visit')->whereNumber('visit');
    Route::post('visits/{visit}/photos', [GuardVisitPhotoController::class, 'store'])
        ->name('visits.photos.store')->can('photos', 'visit')->whereNumber('visit');
    Route::delete('visits/{visit}/photos/{photo}', [GuardVisitPhotoController::class, 'destroy'])
        ->name('visits.photos.destroy')->can('photos', 'visit')->whereNumber(['visit', 'photo'])->scopeBindings();
    Route::get('restricted', [GuardRestrictedController::class, 'index'])
        ->name('restricted')->can('register', Visit::class);
    // O2: invitaciones.
    Route::post('scan', [GuardInvitationController::class, 'scan'])
        ->middleware('throttle:60,1')->name('scan')->can('register', Visit::class);
    Route::get('invitations/today', [GuardInvitationController::class, 'today'])
        ->name('invitations.today')->can('register', Visit::class);
    // AL1 (ACC-18): las alarmas abiertas, para portería y la administración (alarms.respond).
    Route::get('alarms', [GuardAlarmController::class, 'index'])
        ->name('alarms.index')->can('respond', Alarm::class);
    Route::post('alarms/{alarm}/attend', [GuardAlarmController::class, 'attend'])
        ->name('alarms.attend')->can('respond', 'alarm')->whereNumber('alarm');
    Route::post('alarms/{alarm}/close', [GuardAlarmController::class, 'close'])
        ->name('alarms.close')->can('respond', 'alarm')->whereNumber('alarm');
    // Z2: todo lo anterior junto, para trabajar sin conexión.
    Route::get('offline', [GuardOfflineController::class, 'show'])
        ->name('offline')->can('register', Visit::class);
});

// Z1: el lote de lo registrado sin conexión (04-api-movil §6).
Route::post('sync/visits', [VisitSyncController::class, 'store'])
    ->middleware('throttle:30,1')->name('sync.visits')->can('register', Visit::class);

// Q2: las visitas que ve el residente.
Route::get('visits', [ResidentVisitController::class, 'index'])
    ->name('visits.index')->can('viewOwn', Visit::class);

// N3: las invitaciones del residente, las mismas de "Mis visitas".
Route::prefix('invitations')->name('invitations.')->group(function () {
    Route::get('/', [InvitationController::class, 'index'])
        ->name('index')->can('viewAny', VisitInvitation::class);
    Route::post('/', [InvitationController::class, 'store'])
        ->middleware('throttle:30,1')->name('store')->can('create', VisitInvitation::class);
    Route::get('{visitInvitation}', [InvitationController::class, 'show'])
        ->name('show')->can('view', 'visitInvitation')->whereNumber('visitInvitation');
    Route::delete('{visitInvitation}', [InvitationController::class, 'destroy'])
        ->name('destroy')->can('revoke', 'visitInvitation')->whereNumber('visitInvitation');
});

// AL1 (ACC-18): la alarma del residente.
Route::get('alarms', [AlarmController::class, 'index'])
    ->name('alarms.index')->can('raise', Alarm::class);
Route::post('alarms', [AlarmController::class, 'store'])
    ->middleware('throttle:10,1')->name('alarms.store')->can('raise', Alarm::class);
Route::post('alarms/{alarm}/cancel', [AlarmController::class, 'cancel'])
    ->name('alarms.cancel')->can('cancel', 'alarm')->whereNumber('alarm');

// LF1 (ACC-19): perdidos y encontrados.
Route::get('lost-found', [LostFoundController::class, 'index'])
    ->name('lost-found.index')->can('viewAny', LostFoundPost::class);
Route::post('lost-found', [LostFoundController::class, 'store'])
    ->middleware('throttle:20,1')->name('lost-found.store')->can('create', LostFoundPost::class);
Route::post('lost-found/{lostFoundPost}/resolve', [LostFoundController::class, 'resolve'])
    ->name('lost-found.resolve')->can('resolve', 'lostFoundPost')->whereNumber('lostFoundPost');
Route::delete('lost-found/{lostFoundPost}', [LostFoundController::class, 'destroy'])
    ->name('lost-found.destroy')->can('remove', 'lostFoundPost')->whereNumber('lostFoundPost');

// PV1 (ACC-20): mascotas y vehículos por vivienda.
Route::get('household', [HouseholdController::class, 'index'])
    ->name('household.index')->can('viewAny', UnitPet::class);
Route::post('household/pets', [HouseholdController::class, 'storePet'])
    ->middleware('throttle:30,1')->name('household.pets.store')->can('create', UnitPet::class);
Route::post('household/pets/{unitPet}', [HouseholdController::class, 'updatePet'])
    ->middleware('throttle:30,1')->name('household.pets.update')->can('update', 'unitPet')->whereNumber('unitPet');
Route::delete('household/pets/{unitPet}', [HouseholdController::class, 'destroyPet'])
    ->name('household.pets.destroy')->can('delete', 'unitPet')->whereNumber('unitPet');
Route::post('household/vehicles', [HouseholdController::class, 'storeVehicle'])
    ->name('household.vehicles.store')->can('create', UnitVehicle::class);
Route::put('household/vehicles/{unitVehicle}', [HouseholdController::class, 'updateVehicle'])
    ->name('household.vehicles.update')->can('update', 'unitVehicle')->whereNumber('unitVehicle');
Route::delete('household/vehicles/{unitVehicle}', [HouseholdController::class, 'destroyVehicle'])
    ->name('household.vehicles.destroy')->can('delete', 'unitVehicle')->whereNumber('unitVehicle');
