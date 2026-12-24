<?php

declare(strict_types=1);

use App\Modules\Staff\Http\Controllers\CondominiumStaffController;
use App\Modules\Staff\Http\Controllers\OwnAttendanceController;
use App\Modules\Staff\Http\Controllers\StaffAbsenceController;
use App\Modules\Staff\Http\Controllers\StaffAssignmentController;
use App\Modules\Staff\Http\Controllers\StaffAttendanceController;
use App\Modules\Staff\Http\Controllers\StaffCredentialController;
use App\Modules\Staff\Http\Controllers\StaffDocumentController;
use App\Modules\Staff\Http\Controllers\StaffGateController;
use App\Modules\Staff\Http\Controllers\StaffMemberController;
use App\Modules\Staff\Http\Controllers\StaffReportController;
use App\Modules\Staff\Http\Controllers\StaffShiftController;
use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Models\StaffAttendance;
use App\Modules\Tenancy\Models\Organization;
use Illuminate\Support\Facades\Route;

/*
 * Rutas web del módulo Staff. Todas llevan `can:` (B6).
 *
 * - Las fichas y las asignaciones son de la administradora: las maneja quien responde por ella, con
 *   o sin condominio activo. La edición de la ficha va por POST: un PUT multipart no trae la foto.
 * - Dentro del condominio, la administración ve quién trabaja en él.
 * - PE3: portería marca la asistencia con la credencial (JSON, también sin conexión); la administración
 *   la ve y la corrige; quien tiene la cuenta vinculada marca la suya en `mi-asistencia`.
 */

Route::middleware(['auth', 'verified', 'condominium:optional'])->prefix('mi-administradora')->name('organization.staff.')->group(function () {
    Route::get('personal', [StaffMemberController::class, 'start'])
        ->name('start')->can('manageAny', Organization::class);
    // PE4: el menú lleva a la asistencia de la primera administradora que maneja.
    Route::get('asistencia', [StaffMemberController::class, 'reportStart'])
        ->name('report-start')->can('manageAny', Organization::class);

    Route::prefix('{organization}/personal')->whereNumber('organization')->group(function () {
        Route::get('/', [StaffMemberController::class, 'index'])
            ->name('index')->can('manage', 'organization');
        Route::get('reporte', [StaffReportController::class, 'show'])
            ->name('report')->can('manage', 'organization');
        Route::get('reporte/exportar', [StaffReportController::class, 'export'])
            ->name('report.export')->can('manage', 'organization');
        Route::get('nueva', [StaffMemberController::class, 'create'])
            ->name('create')->can('manage', 'organization');
        Route::post('/', [StaffMemberController::class, 'store'])
            ->name('store')->can('manage', 'organization');
        Route::get('{staffMember}', [StaffMemberController::class, 'show'])
            ->name('show')->can('manage', 'organization')->whereNumber('staffMember');
        Route::get('{staffMember}/editar', [StaffMemberController::class, 'edit'])
            ->name('edit')->can('manage', 'organization')->whereNumber('staffMember');
        Route::post('{staffMember}', [StaffMemberController::class, 'update'])
            ->name('update')->can('manage', 'organization')->whereNumber('staffMember');
        Route::get('{staffMember}/foto', [StaffMemberController::class, 'photo'])
            ->name('photo')->can('manage', 'organization')->whereNumber('staffMember');

        Route::post('{staffMember}/documentos', [StaffDocumentController::class, 'store'])
            ->name('documents.store')->can('manage', 'organization')->whereNumber('staffMember');
        Route::get('{staffMember}/documentos/{staffDocument}', [StaffDocumentController::class, 'download'])
            ->name('documents.show')->can('manage', 'organization')->whereNumber(['staffMember', 'staffDocument']);
        Route::delete('{staffMember}/documentos/{staffDocument}', [StaffDocumentController::class, 'destroy'])
            ->name('documents.destroy')->can('manage', 'organization')->whereNumber(['staffMember', 'staffDocument']);

        Route::post('{staffMember}/asignaciones', [StaffAssignmentController::class, 'store'])
            ->name('assignments.store')->can('manage', 'organization')->whereNumber('staffMember');
        Route::put('{staffMember}/asignaciones/{assignment}', [StaffAssignmentController::class, 'update'])
            ->name('assignments.update')->can('manage', 'organization')->whereNumber(['staffMember', 'assignment']);
        Route::delete('{staffMember}/asignaciones/{assignment}', [StaffAssignmentController::class, 'destroy'])
            ->name('assignments.destroy')->can('manage', 'organization')->whereNumber(['staffMember', 'assignment']);

        // PE2: turnos de cada asignación y ausencias de la persona.
        Route::post('{staffMember}/asignaciones/{assignment}/turnos', [StaffShiftController::class, 'store'])
            ->name('shifts.store')->can('manage', 'organization')->whereNumber(['staffMember', 'assignment']);
        Route::put('{staffMember}/asignaciones/{assignment}/turnos/{shift}', [StaffShiftController::class, 'update'])
            ->name('shifts.update')->can('manage', 'organization')->whereNumber(['staffMember', 'assignment', 'shift']);
        Route::delete('{staffMember}/asignaciones/{assignment}/turnos/{shift}', [StaffShiftController::class, 'destroy'])
            ->name('shifts.destroy')->can('manage', 'organization')->whereNumber(['staffMember', 'assignment', 'shift']);
        Route::post('{staffMember}/ausencias', [StaffAbsenceController::class, 'store'])
            ->name('absences.store')->can('manage', 'organization')->whereNumber('staffMember');
        Route::delete('{staffMember}/ausencias/{staffAbsence}', [StaffAbsenceController::class, 'destroy'])
            ->name('absences.destroy')->can('manage', 'organization')->whereNumber(['staffMember', 'staffAbsence']);

        // PE3: credencial con QR y cuenta vinculada.
        Route::get('{staffMember}/credencial', [StaffCredentialController::class, 'show'])
            ->name('credential.show')->can('manage', 'organization')->whereNumber('staffMember');
        Route::post('{staffMember}/credencial', [StaffCredentialController::class, 'store'])
            ->name('credential.store')->can('manage', 'organization')->whereNumber('staffMember');
        Route::put('{staffMember}/cuenta', [StaffCredentialController::class, 'account'])
            ->name('account.update')->can('manage', 'organization')->whereNumber('staffMember');
    });
});

Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio')->name('condominium.')->group(function () {
    Route::get('personal', [CondominiumStaffController::class, 'index'])
        ->name('staff.index')->can('viewAny', StaffAssignment::class);
    // PE2: la grilla semanal, y las ausencias con quién las cubre en el condominio.
    Route::get('personal/semana', [CondominiumStaffController::class, 'week'])
        ->name('staff.week')->can('viewAny', StaffAssignment::class);
    Route::post('personal/ausencias', [CondominiumStaffController::class, 'storeAbsence'])
        ->name('staff.absences.store')->can('manage', StaffAssignment::class);
    Route::put('personal/ausencias/{absence}/reemplazo', [CondominiumStaffController::class, 'replacement'])
        ->name('staff.absences.replacement')->can('manage', StaffAssignment::class)->whereNumber('absence');
    Route::delete('personal/ausencias/{absence}', [CondominiumStaffController::class, 'destroyAbsence'])
        ->name('staff.absences.destroy')->can('manage', StaffAssignment::class)->whereNumber('absence');

    // PE3: asistencia del día, correcciones y el QR del condominio.
    Route::get('personal/asistencia', [StaffAttendanceController::class, 'index'])
        ->name('staff.attendance')->can('viewAny', StaffAttendance::class);
    Route::post('personal/asistencia', [StaffAttendanceController::class, 'store'])
        ->name('staff.attendance.store')->can('manage', StaffAttendance::class);
    Route::post('personal/asistencia/{attendance}/anular', [StaffAttendanceController::class, 'void'])
        ->name('staff.attendance.void')->can('manage', StaffAttendance::class)->whereNumber('attendance');
    // PE4: el período, para la administración y el directorio (sin nombres).
    Route::get('personal/reporte', [StaffAttendanceController::class, 'report'])
        ->name('staff.report')->can('summary', StaffAttendance::class);
    Route::get('personal/qr', [StaffAttendanceController::class, 'siteCode'])
        ->name('staff.site-code')->can('manage', StaffAttendance::class);
    Route::post('personal/qr', [StaffAttendanceController::class, 'renewSiteCode'])
        ->name('staff.site-code.renew')->can('manage', StaffAttendance::class);

    // PE3 (PER-05): portería marca al personal con su credencial.
    Route::post('porteria/personal/buscar', [StaffGateController::class, 'lookup'])
        ->middleware('throttle:60,1')->name('staff.gate.lookup')->can('gate', StaffAttendance::class);
    Route::post('porteria/personal', [StaffGateController::class, 'store'])
        ->name('staff.gate.store')->can('gate', StaffAttendance::class);
    Route::get('porteria/personal/paquete', [StaffGateController::class, 'package'])
        ->name('staff.gate.package')->can('gate', StaffAttendance::class);
    Route::post('porteria/personal/sincronizar', [StaffGateController::class, 'sync'])
        ->middleware('throttle:30,1')->name('staff.gate.sync')->can('gate', StaffAttendance::class);
    Route::get('porteria/personal/{staffMember}/foto', [StaffGateController::class, 'photo'])
        ->name('staff.gate.photo')->can('gate', StaffAttendance::class)->whereNumber('staffMember');
});

// PE3 (PER-06): la propia asistencia, sin condominio activo (el personal puede no tener rol en él).
Route::middleware(['auth', 'verified', 'condominium:optional'])->group(function () {
    Route::get('mi-asistencia', [OwnAttendanceController::class, 'index'])
        ->name('staff.own.index')->can('markOwn', StaffAttendance::class);
    Route::post('mi-asistencia', [OwnAttendanceController::class, 'store'])
        ->middleware('throttle:20,1')->name('staff.own.store')->can('markOwn', StaffAttendance::class);
});
