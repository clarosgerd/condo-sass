<?php

declare(strict_types=1);

use App\Modules\Tasks\Http\Controllers\CatalogController;
use App\Modules\Tasks\Http\Controllers\RecurringTaskController;
use App\Modules\Tasks\Http\Controllers\RequestController;
use App\Modules\Tasks\Http\Controllers\RequestInboxController;
use App\Modules\Tasks\Http\Controllers\SignedAttachmentController;
use App\Modules\Tasks\Http\Controllers\TaskController;
use App\Modules\Tasks\Http\Controllers\TaskEntryController;
use App\Modules\Tasks\Http\Controllers\TaskReportController;
use App\Modules\Tasks\Models\Location;
use App\Modules\Tasks\Models\RecurringTask;
use App\Modules\Tasks\Models\ResidentRequest;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskCategory;
use Illuminate\Support\Facades\Route;

/*
 * Rutas web del módulo Tasks. Todas llevan `can:` (B6) y van dentro del condominio activo.
 */

Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio/tareas')->name('condominium.tasks.')->group(function () {
    // R1: categorías y ubicaciones.
    Route::get('catalogos', [CatalogController::class, 'index'])
        ->name('catalogs')->can('viewAny', TaskCategory::class);
    Route::post('categorias', [CatalogController::class, 'storeCategory'])
        ->name('categories.store')->can('create', TaskCategory::class);
    Route::put('categorias/{taskCategory}', [CatalogController::class, 'updateCategory'])
        ->name('categories.update')->can('update', 'taskCategory')->whereNumber('taskCategory');
    Route::post('ubicaciones', [CatalogController::class, 'storeLocation'])
        ->name('locations.store')->can('create', Location::class);
    Route::put('ubicaciones/{location}', [CatalogController::class, 'updateLocation'])
        ->name('locations.update')->can('update', 'location')->whereNumber('location');

    // T2: la bandeja de solicitudes.
    Route::get('solicitudes', [RequestInboxController::class, 'index'])
        ->name('requests.index')->can('viewAny', ResidentRequest::class);
    Route::get('solicitudes/{residentRequest}', [RequestInboxController::class, 'show'])
        ->name('requests.show')->can('viewAny', ResidentRequest::class)->whereNumber('residentRequest');
    Route::put('solicitudes/{residentRequest}/tarea', [RequestInboxController::class, 'link'])
        ->name('requests.link')->can('resolve', 'residentRequest')->whereNumber('residentRequest');
    Route::post('solicitudes/{residentRequest}/archivar', [RequestInboxController::class, 'archive'])
        ->name('requests.archive')->can('resolve', 'residentRequest')->whereNumber('residentRequest');

    // RC1 (TAR-12): tareas recurrentes.
    Route::get('recurrentes', [RecurringTaskController::class, 'index'])
        ->name('recurring.index')->can('viewAny', RecurringTask::class);
    Route::get('recurrentes/crear', [RecurringTaskController::class, 'create'])
        ->name('recurring.create')->can('create', RecurringTask::class);
    Route::post('recurrentes', [RecurringTaskController::class, 'store'])
        ->name('recurring.store')->can('create', RecurringTask::class);
    Route::get('recurrentes/{recurringTask}/editar', [RecurringTaskController::class, 'edit'])
        ->name('recurring.edit')->can('update', 'recurringTask')->whereNumber('recurringTask');
    Route::put('recurrentes/{recurringTask}', [RecurringTaskController::class, 'update'])
        ->name('recurring.update')->can('update', 'recurringTask')->whereNumber('recurringTask');
    Route::post('recurrentes/{recurringTask}/pausar', [RecurringTaskController::class, 'pause'])
        ->name('recurring.pause')->can('update', 'recurringTask')->whereNumber('recurringTask');
    Route::post('recurrentes/{recurringTask}/reactivar', [RecurringTaskController::class, 'resume'])
        ->name('recurring.resume')->can('update', 'recurringTask')->whereNumber('recurringTask');

    // R2: tareas.
    Route::get('/', [TaskController::class, 'index'])
        ->name('index')->can('viewAny', Task::class);
    // R3: el tablero.
    Route::get('tablero', [TaskController::class, 'board'])
        ->name('board')->can('viewAny', Task::class);
    // RE5 (REP-10): el reporte de mantenimiento.
    Route::get('reporte', [TaskReportController::class, 'index'])
        ->name('report')->can('viewAll', Task::class);
    Route::get('crear', [TaskController::class, 'create'])
        ->name('create')->can('create', Task::class);
    Route::post('/', [TaskController::class, 'store'])
        ->name('store')->can('create', Task::class);
    Route::get('{task}', [TaskController::class, 'show'])
        ->name('show')->can('view', 'task')->whereNumber('task');
    Route::get('{task}/editar', [TaskController::class, 'edit'])
        ->name('edit')->can('update', 'task')->whereNumber('task');
    Route::put('{task}', [TaskController::class, 'update'])
        ->name('update')->can('update', 'task')->whereNumber('task');
    Route::put('{task}/estado', [TaskController::class, 'status'])
        ->name('status')->can('changeStatus', 'task')->whereNumber('task');
    // S3: archivar, restaurar y borrar.
    Route::post('{task}/archivar', [TaskController::class, 'archive'])
        ->name('archive')->can('update', 'task')->whereNumber('task');
    Route::post('{task}/restaurar', [TaskController::class, 'restore'])
        ->name('restore')->can('manageArchived', 'task')->whereNumber('task');
    Route::delete('{task}', [TaskController::class, 'destroy'])
        ->name('destroy')->can('manageArchived', 'task')->whereNumber('task');

    // S1 y S2: adjuntos y comentarios, siempre de la tarea de la ruta.
    Route::scopeBindings()->prefix('{task}')->whereNumber(['task', 'attachment', 'comment'])->group(function () {
        Route::post('adjuntos', [TaskEntryController::class, 'storeAttachment'])
            ->name('attachments.store')->can('attach', 'task');
        Route::get('adjuntos/{attachment}', [TaskEntryController::class, 'showAttachment'])
            ->name('attachments.show')->can('view', 'task');
        Route::delete('adjuntos/{attachment}', [TaskEntryController::class, 'destroyAttachment'])
            ->name('attachments.destroy')->can('delete', 'attachment');
        Route::post('comentarios', [TaskEntryController::class, 'storeComment'])
            ->name('comments.store')->can('comment', 'task');
        Route::delete('comentarios/{comment}', [TaskEntryController::class, 'destroyComment'])
            ->name('comments.destroy')->can('delete', 'comment');
    });
});

// T1: las solicitudes de cada residente y del guardia.
Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio/solicitudes')->name('condominium.requests.')
    ->whereNumber(['residentRequest', 'attachment'])->scopeBindings()->group(function () {
        Route::get('/', [RequestController::class, 'index'])
            ->name('index')->can('create', ResidentRequest::class);
        Route::get('crear', [RequestController::class, 'create'])
            ->name('create')->can('create', ResidentRequest::class);
        Route::post('/', [RequestController::class, 'store'])
            ->middleware('throttle:10,1')->name('store')->can('create', ResidentRequest::class);
        Route::get('{residentRequest}', [RequestController::class, 'show'])
            ->name('show')->can('viewOwn', 'residentRequest');
        Route::post('{residentRequest}/adjuntos', [RequestController::class, 'storeAttachment'])
            ->name('attachments.store')->can('attach', 'residentRequest');
        Route::get('{residentRequest}/adjuntos/{attachment}', [RequestController::class, 'showAttachment'])
            ->name('attachments.show')->can('view', 'residentRequest');
        Route::delete('{residentRequest}/adjuntos/{attachment}', [RequestController::class, 'destroyAttachment'])
            ->name('attachments.destroy')->can('delete', 'attachment');
    });

// T4: un archivo para la app por URL firmada. Sin sesión: la firma (que da la API tras verificar el permiso) es la autorización.
Route::middleware('signed')->get('tareas/archivos/{condominium}/{attachment}', [SignedAttachmentController::class, 'attachment'])
    ->name('condominium.tasks.signed.attachment')->whereNumber(['condominium', 'attachment']);
