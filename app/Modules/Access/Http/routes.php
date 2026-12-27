<?php

declare(strict_types=1);

use App\Modules\Access\Http\Controllers\AccessPointController;
use App\Modules\Access\Http\Controllers\AdministrationAuthorizedVisitorController;
use App\Modules\Access\Http\Controllers\AdministrationInvitationController;
use App\Modules\Access\Http\Controllers\AlarmController;
use App\Modules\Access\Http\Controllers\AlarmDeskController;
use App\Modules\Access\Http\Controllers\Api\GuardOfflineController;
use App\Modules\Access\Http\Controllers\Api\RoundScanController;
use App\Modules\Access\Http\Controllers\Api\VisitSyncController;
use App\Modules\Access\Http\Controllers\AuthorizedVisitorController;
use App\Modules\Access\Http\Controllers\GateController;
use App\Modules\Access\Http\Controllers\GateReportController;
use App\Modules\Access\Http\Controllers\HouseholdController;
use App\Modules\Access\Http\Controllers\LostFoundController;
use App\Modules\Access\Http\Controllers\PublicInvitationController;
use App\Modules\Access\Http\Controllers\ResidentVisitController;
use App\Modules\Access\Http\Controllers\RestrictedPersonController;
use App\Modules\Access\Http\Controllers\RoundController;
use App\Modules\Access\Http\Controllers\SignedLostFoundPhotoController;
use App\Modules\Access\Http\Controllers\SignedPetPhotoController;
use App\Modules\Access\Http\Controllers\SignedVisitPhotoController;
use App\Modules\Access\Http\Controllers\VisitInvitationController;
use App\Modules\Access\Http\Controllers\VisitLogController;
use App\Modules\Access\Http\Controllers\VisitNotesController;
use App\Modules\Access\Http\Controllers\VisitPhotoController;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\AccessSettings;
use App\Modules\Access\Models\Alarm;
use App\Modules\Access\Models\AuthorizedVisitor;
use App\Modules\Access\Models\LostFoundPost;
use App\Modules\Access\Models\RestrictedPerson;
use App\Modules\Access\Models\RoundCheckpoint;
use App\Modules\Access\Models\UnitPet;
use App\Modules\Access\Models\UnitVehicle;
use App\Modules\Access\Models\Visit;
use App\Modules\Access\Models\VisitInvitation;
use Illuminate\Support\Facades\Route;

/*
 * Rutas web del módulo Access (portería). Todas llevan `can:` (B6) y van dentro del condominio
 * activo. La única pública es la página que abre el invitado (N2): su token firmado la autoriza.
 */

Route::get('visita/{token}', [PublicInvitationController::class, 'show'])
    ->middleware('throttle:60,1')->name('visits.invitation');

// N1: "Mis visitas", las invitaciones de cada residente.
Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio/mis-visitas')->name('condominium.access.invitations.')->group(function () {
    Route::get('/', [VisitInvitationController::class, 'index'])
        ->name('index')->can('viewAny', VisitInvitation::class);
    Route::post('/', [VisitInvitationController::class, 'store'])
        ->middleware('throttle:30,1')->name('store')->can('create', VisitInvitation::class);
    // Q2: quiénes entraron.
    Route::get('ingresos', [ResidentVisitController::class, 'index'])
        ->name('entries')->can('viewOwn', Visit::class);
    Route::get('{visitInvitation}', [VisitInvitationController::class, 'show'])
        ->name('show')->can('view', 'visitInvitation')->whereNumber('visitInvitation');
    Route::delete('{visitInvitation}', [VisitInvitationController::class, 'destroy'])
        ->name('destroy')->can('revoke', 'visitInvitation')->whereNumber('visitInvitation');
});

// P1: el personal doméstico y las visitas frecuentes de cada residente.
Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio/mis-visitas-frecuentes')->name('condominium.access.frequent.mine.')->group(function () {
    Route::get('/', [AuthorizedVisitorController::class, 'index'])
        ->name('index')->can('viewAny', AuthorizedVisitor::class);
    Route::post('/', [AuthorizedVisitorController::class, 'store'])
        ->middleware('throttle:30,1')->name('store')->can('create', AuthorizedVisitor::class);
    Route::put('{authorizedVisitor}', [AuthorizedVisitorController::class, 'update'])
        ->name('update')->can('update', 'authorizedVisitor')->whereNumber('authorizedVisitor');
});

Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio/porteria')->name('condominium.access.')->group(function () {
    // K2: la pantalla del guardia. Registra ingresos y muestra los de hoy.
    Route::get('/', [GateController::class, 'index'])
        ->name('gate')->can('register', Visit::class);
    Route::post('ingresos', [GateController::class, 'store'])
        ->name('visits.store')->can('register', Visit::class);
    // Z2: el paquete para trabajar sin conexión (JSON, lo guarda la portería en el teléfono).
    Route::get('paquete', [GuardOfflineController::class, 'show'])
        ->name('offline')->can('register', Visit::class);
    // Z1: lo registrado sin conexión, en un lote (responde JSON, lo llama la cola de la portería).
    Route::post('sincronizar', [VisitSyncController::class, 'store'])
        ->middleware('throttle:30,1')->name('sync')->can('register', Visit::class);
    // K3: salida de una o varias visitas ("Registrar salidas").
    Route::post('salidas', [GateController::class, 'exits'])
        ->name('visits.exits')->can('register', Visit::class);
    // L2: visitantes anteriores por CI, para completar el formulario.
    Route::get('sugerencias', [GateController::class, 'suggestions'])
        ->name('visits.suggestions')->can('register', Visit::class);

    // O1: la invitación que presenta la visita, para completar el formulario. POST: lleva el token.
    Route::post('invitacion', [GateController::class, 'invitation'])
        ->middleware('throttle:60,1')->name('visits.invitation')->can('register', Visit::class);

    // AL1 (ACC-18): las alarmas de los residentes. `abiertas` responde JSON: lo consulta el aviso en
    // pantalla de portería y de la administración.
    Route::get('alarmas', [AlarmDeskController::class, 'index'])
        ->name('alarms.index')->can('viewAny', Alarm::class);
    Route::get('alarmas/abiertas', [AlarmDeskController::class, 'open'])
        ->name('alarms.open')->can('respond', Alarm::class);
    Route::post('alarmas/{alarm}/tomar', [AlarmDeskController::class, 'attend'])
        ->name('alarms.attend')->can('respond', 'alarm')->whereNumber('alarm');
    Route::post('alarmas/{alarm}/cerrar', [AlarmDeskController::class, 'close'])
        ->name('alarms.close')->can('respond', 'alarm')->whereNumber('alarm');

    // M2: editar las observaciones, desde portería y desde la bitácora.
    Route::put('visitas/{visit}/observaciones', [VisitNotesController::class, 'update'])
        ->name('visits.notes')->can('updateNotes', 'visit')->whereNumber('visit');

    // FV1 (ACC-16): fotos de una visita (hasta dos) y el plazo en que se borran.
    Route::post('visitas/{visit}/fotos', [VisitPhotoController::class, 'store'])
        ->name('visits.photos.store')->can('photos', 'visit')->whereNumber('visit');
    Route::get('visitas/{visit}/fotos/{photo}', [VisitPhotoController::class, 'show'])
        ->name('visits.photos.show')->can('photos', 'visit')->whereNumber(['visit', 'photo'])->scopeBindings();
    Route::delete('visitas/{visit}/fotos/{photo}', [VisitPhotoController::class, 'destroy'])
        ->name('visits.photos.destroy')->can('photos', 'visit')->whereNumber(['visit', 'photo'])->scopeBindings();
    Route::put('ajustes/fotos', [VisitPhotoController::class, 'settings'])
        ->name('settings.photos')->can('update', AccessSettings::class);

    // RD1 (ACC-17): rondas. Supervisión, la del guardia y configurar puntos y horarios.
    Route::get('rondas', [RoundController::class, 'index'])
        ->name('rounds.index')->can('viewAny', RoundCheckpoint::class);
    Route::get('rondas/hacer', [RoundController::class, 'scan'])
        ->name('rounds.scan')->can('scan', RoundCheckpoint::class);
    Route::get('rondas/estado', [RoundScanController::class, 'show'])
        ->name('rounds.desk')->can('scan', RoundCheckpoint::class);
    Route::post('rondas/marcas', [RoundScanController::class, 'store'])
        ->name('rounds.scans.store')->can('scan', RoundCheckpoint::class);
    Route::get('rondas/configurar', [RoundController::class, 'setup'])
        ->name('rounds.setup')->can('manage', RoundCheckpoint::class);
    Route::get('rondas/puntos/imprimir', [RoundController::class, 'print'])
        ->name('rounds.checkpoints.print')->can('manage', RoundCheckpoint::class);
    Route::post('rondas/puntos', [RoundController::class, 'storeCheckpoint'])
        ->name('rounds.checkpoints.store')->can('manage', RoundCheckpoint::class);
    Route::put('rondas/puntos/{roundCheckpoint}', [RoundController::class, 'updateCheckpoint'])
        ->name('rounds.checkpoints.update')->can('manage', RoundCheckpoint::class)->whereNumber('roundCheckpoint');
    Route::post('rondas/horarios', [RoundController::class, 'storeSchedule'])
        ->name('rounds.schedules.store')->can('manage', RoundCheckpoint::class);
    Route::put('rondas/horarios/{roundSchedule}', [RoundController::class, 'updateSchedule'])
        ->name('rounds.schedules.update')->can('manage', RoundCheckpoint::class)->whereNumber('roundSchedule');

    // M1: la bitácora (administración y directorio).
    Route::get('bitacora', [VisitLogController::class, 'index'])
        ->name('log')->can('viewAny', Visit::class);
    // RE5 (REP-10): el reporte de portería de un rango.
    Route::get('reporte', [GateReportController::class, 'index'])
        ->name('report')->can('viewAny', Visit::class);

    // O3: las invitaciones vigentes de todo el condominio y las que hace la administración.
    Route::get('invitaciones', [AdministrationInvitationController::class, 'index'])
        ->name('guests.index')->can('manageAny', VisitInvitation::class);
    Route::post('invitaciones', [AdministrationInvitationController::class, 'store'])
        ->middleware('throttle:30,1')->name('guests.store')->can('manageAny', VisitInvitation::class);
    Route::get('invitaciones/{visitInvitation}', [AdministrationInvitationController::class, 'show'])
        ->name('guests.show')->can('manage', 'visitInvitation')->whereNumber('visitInvitation');
    Route::delete('invitaciones/{visitInvitation}', [AdministrationInvitationController::class, 'destroy'])
        ->name('guests.destroy')->can('manage', 'visitInvitation')->whereNumber('visitInvitation');

    // P1: las visitas frecuentes de todo el condominio.
    Route::get('frecuentes', [AdministrationAuthorizedVisitorController::class, 'index'])
        ->name('frequent.index')->can('manageAny', AuthorizedVisitor::class);
    Route::post('frecuentes', [AdministrationAuthorizedVisitorController::class, 'store'])
        ->name('frequent.store')->can('manageAny', AuthorizedVisitor::class);
    Route::put('frecuentes/{authorizedVisitor}', [AdministrationAuthorizedVisitorController::class, 'update'])
        ->name('frequent.update')->can('manage', 'authorizedVisitor')->whereNumber('authorizedVisitor');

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

// AL1 (ACC-18): la alarma del residente.
Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio/alarma')->name('condominium.alarm.')->group(function () {
    Route::get('/', [AlarmController::class, 'index'])
        ->name('index')->can('raise', Alarm::class);
    Route::post('/', [AlarmController::class, 'store'])
        ->middleware('throttle:10,1')->name('store')->can('raise', Alarm::class);
    Route::post('{alarm}/cancelar', [AlarmController::class, 'cancel'])
        ->name('cancel')->can('cancel', 'alarm')->whereNumber('alarm');
});

// LF1 (ACC-19): perdidos y encontrados.
Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio/perdidos-y-encontrados')->name('condominium.lost-found.')->group(function () {
    Route::get('/', [LostFoundController::class, 'index'])
        ->name('index')->can('viewAny', LostFoundPost::class);
    Route::post('/', [LostFoundController::class, 'store'])
        ->middleware('throttle:20,1')->name('store')->can('create', LostFoundPost::class);
    Route::post('{lostFoundPost}/resolver', [LostFoundController::class, 'resolve'])
        ->name('resolve')->can('resolve', 'lostFoundPost')->whereNumber('lostFoundPost');
    Route::delete('{lostFoundPost}', [LostFoundController::class, 'destroy'])
        ->name('destroy')->can('remove', 'lostFoundPost')->whereNumber('lostFoundPost');
    Route::get('{lostFoundPost}/foto', [LostFoundController::class, 'photo'])
        ->name('photo')->can('view', 'lostFoundPost')->whereNumber('lostFoundPost');
});

// LF1: la foto para la app, por URL firmada (la firma es la autorización).
Route::middleware('signed')->get('perdidos-y-encontrados/fotos/{condominium}/{post}', [SignedLostFoundPhotoController::class, 'photo'])
    ->name('condominium.lost-found.signed.photo')->whereNumber(['condominium', 'post']);

// FV1: la foto de una visita para la app del guardia, por URL firmada.
Route::middleware('signed')->get('porteria/fotos/{condominium}/{photo}', [SignedVisitPhotoController::class, 'photo'])
    ->name('condominium.access.signed.photo')->whereNumber(['condominium', 'photo']);

// PV1 (ACC-20): mascotas y vehículos por vivienda.
Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio/mascotas-y-vehiculos')->name('condominium.household.')->group(function () {
    Route::get('/', [HouseholdController::class, 'index'])
        ->name('index')->can('viewAny', UnitPet::class);
    Route::post('mascotas', [HouseholdController::class, 'storePet'])
        ->middleware('throttle:30,1')->name('pets.store')->can('create', UnitPet::class);
    Route::post('mascotas/{unitPet}', [HouseholdController::class, 'updatePet'])
        ->middleware('throttle:30,1')->name('pets.update')->can('update', 'unitPet')->whereNumber('unitPet');
    Route::delete('mascotas/{unitPet}', [HouseholdController::class, 'destroyPet'])
        ->name('pets.destroy')->can('delete', 'unitPet')->whereNumber('unitPet');
    Route::get('mascotas/{unitPet}/foto', [HouseholdController::class, 'petPhoto'])
        ->name('pets.photo')->can('view', 'unitPet')->whereNumber('unitPet');
    Route::post('vehiculos', [HouseholdController::class, 'storeVehicle'])
        ->name('vehicles.store')->can('create', UnitVehicle::class);
    Route::put('vehiculos/{unitVehicle}', [HouseholdController::class, 'updateVehicle'])
        ->name('vehicles.update')->can('update', 'unitVehicle')->whereNumber('unitVehicle');
    Route::delete('vehiculos/{unitVehicle}', [HouseholdController::class, 'destroyVehicle'])
        ->name('vehicles.destroy')->can('delete', 'unitVehicle')->whereNumber('unitVehicle');
});

// PV1: la foto de la mascota para la app, por URL firmada (la firma es la autorización).
Route::middleware('signed')->get('mascotas-y-vehiculos/fotos/{condominium}/{pet}', [SignedPetPhotoController::class, 'photo'])
    ->name('condominium.household.signed.photo')->whereNumber(['condominium', 'pet']);
