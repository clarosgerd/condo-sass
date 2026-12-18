<?php

declare(strict_types=1);

use App\Modules\Community\Http\Controllers\AnnouncementController;
use App\Modules\Community\Models\Announcement;
use Illuminate\Support\Facades\Route;

/*
 * Rutas web del módulo Community. Todas llevan `can:` (B6) y van dentro del condominio activo.
 */

Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio/comunicados')->name('condominium.community.announcements.')->group(function () {
    // I2: comunicados. La administración los escribe y publica; los demás leen los de su audiencia.
    Route::get('/', [AnnouncementController::class, 'index'])
        ->name('index')->can('viewAny', Announcement::class);
    Route::get('crear', [AnnouncementController::class, 'create'])
        ->name('create')->can('manage', Announcement::class);
    Route::post('/', [AnnouncementController::class, 'store'])
        ->name('store')->can('manage', Announcement::class);
    Route::get('{announcement}', [AnnouncementController::class, 'show'])
        ->name('show')->can('view', 'announcement')->whereNumber('announcement');
    Route::get('{announcement}/editar', [AnnouncementController::class, 'edit'])
        ->name('edit')->can('update', 'announcement')->whereNumber('announcement');
    Route::put('{announcement}', [AnnouncementController::class, 'update'])
        ->name('update')->can('update', 'announcement')->whereNumber('announcement');
    Route::post('{announcement}/publicar', [AnnouncementController::class, 'publish'])
        ->name('publish')->can('publish', 'announcement')->whereNumber('announcement');
    Route::delete('{announcement}', [AnnouncementController::class, 'destroy'])
        ->name('destroy')->can('delete', 'announcement')->whereNumber('announcement');
});
