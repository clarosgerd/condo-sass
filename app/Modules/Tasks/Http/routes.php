<?php

declare(strict_types=1);

use App\Modules\Tasks\Http\Controllers\CatalogController;
use App\Modules\Tasks\Http\Controllers\TaskController;
use App\Modules\Tasks\Models\Location;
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

    // R2: tareas.
    Route::get('/', [TaskController::class, 'index'])
        ->name('index')->can('viewAny', Task::class);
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
});
