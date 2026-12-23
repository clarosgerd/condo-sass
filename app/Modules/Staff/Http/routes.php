<?php

declare(strict_types=1);

use App\Modules\Staff\Http\Controllers\CondominiumStaffController;
use App\Modules\Staff\Http\Controllers\StaffAbsenceController;
use App\Modules\Staff\Http\Controllers\StaffAssignmentController;
use App\Modules\Staff\Http\Controllers\StaffDocumentController;
use App\Modules\Staff\Http\Controllers\StaffMemberController;
use App\Modules\Staff\Http\Controllers\StaffShiftController;
use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Tenancy\Models\Organization;
use Illuminate\Support\Facades\Route;

/*
 * Rutas web del módulo Staff. Todas llevan `can:` (B6).
 *
 * - Las fichas y las asignaciones son de la administradora: las maneja quien responde por ella, con
 *   o sin condominio activo. La edición de la ficha va por POST: un PUT multipart no trae la foto.
 * - Dentro del condominio, la administración ve quién trabaja en él.
 */

Route::middleware(['auth', 'verified', 'condominium:optional'])->prefix('mi-administradora')->name('organization.staff.')->group(function () {
    Route::get('personal', [StaffMemberController::class, 'start'])
        ->name('start')->can('manageAny', Organization::class);

    Route::prefix('{organization}/personal')->whereNumber('organization')->group(function () {
        Route::get('/', [StaffMemberController::class, 'index'])
            ->name('index')->can('manage', 'organization');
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
});
