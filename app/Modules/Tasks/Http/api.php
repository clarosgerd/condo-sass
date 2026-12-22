<?php

declare(strict_types=1);

use App\Modules\Tasks\Http\Controllers\Api\ResidentRequestController;
use App\Modules\Tasks\Http\Controllers\Api\TaskController;
use App\Modules\Tasks\Models\ResidentRequest;
use App\Modules\Tasks\Models\Task;
use Illuminate\Support\Facades\Route;

/*
 * T4: API v1 de Tasks (04-api-movil). Dentro del condominio de `X-Condominium-Id`; todas llevan `can:`.
 */

// Residentes y guardia.
Route::prefix('task-requests')->name('task-requests.')->whereNumber('residentRequest')->group(function () {
    Route::get('/', [ResidentRequestController::class, 'index'])
        ->name('index')->can('create', ResidentRequest::class);
    Route::get('setup', [ResidentRequestController::class, 'setup'])
        ->name('setup')->can('create', ResidentRequest::class);
    Route::post('/', [ResidentRequestController::class, 'store'])
        ->middleware('throttle:10,1')->name('store')->can('create', ResidentRequest::class);
    Route::get('{residentRequest}', [ResidentRequestController::class, 'show'])
        ->name('show')->can('viewOwn', 'residentRequest');
    Route::post('{residentRequest}/attachments', [ResidentRequestController::class, 'attach'])
        ->name('attachments.store')->can('attach', 'residentRequest');
});
Route::get('tasks/public', [ResidentRequestController::class, 'publicTasks'])
    ->name('tasks.public')->can('create', ResidentRequest::class);

// Quien trabaja en las tareas.
Route::prefix('tasks')->name('tasks.')->whereNumber('task')->group(function () {
    Route::get('/', [TaskController::class, 'index'])
        ->name('index')->can('viewAny', Task::class);
    Route::get('{task}', [TaskController::class, 'show'])
        ->name('show')->can('view', 'task');
    Route::put('{task}/status', [TaskController::class, 'status'])
        ->name('status')->can('changeStatus', 'task');
    Route::post('{task}/comments', [TaskController::class, 'comment'])
        ->name('comments.store')->can('comment', 'task');
    Route::post('{task}/attachments', [TaskController::class, 'attach'])
        ->name('attachments.store')->can('attach', 'task');
});
Route::get('task-attachments/{attachment}/download', [TaskController::class, 'download'])
    ->name('task-attachments.download')->can('view', 'attachment')->whereNumber('attachment');
Route::delete('task-attachments/{attachment}', [TaskController::class, 'destroyAttachment'])
    ->name('task-attachments.destroy')->can('delete', 'attachment')->whereNumber('attachment');
