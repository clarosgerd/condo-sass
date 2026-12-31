<?php

declare(strict_types=1);

use App\Modules\Support\Http\Controllers\Platform\SupportTicketController as PlatformSupportTicketController;
use App\Modules\Support\Http\Controllers\SupportTicketController;
use App\Modules\Support\Http\Controllers\UserGuideController;
use App\Modules\Support\Models\SupportTicket;
use Illuminate\Support\Facades\Route;

/*
 * SP1 (PLT-08): soporte. Todas llevan `can:` (B6). La administradora entra con o sin condominio activo; si
 * tiene uno, el pedido guarda desde cuál escribió.
 */
Route::middleware(['auth', 'verified', 'condominium:optional'])->prefix('soporte')->name('support.')->group(function () {
    Route::get('/', [SupportTicketController::class, 'index'])
        ->name('index')->can('viewAny', SupportTicket::class);
    Route::get('nuevo', [SupportTicketController::class, 'create'])
        ->name('create')->can('create', SupportTicket::class);
    Route::post('/', [SupportTicketController::class, 'store'])
        ->name('store')->can('create', SupportTicket::class)->middleware('throttle:10,10');
    Route::get('{ticket}', [SupportTicketController::class, 'show'])
        ->name('show')->can('view', 'ticket')->whereNumber('ticket');
    Route::post('{ticket}/mensajes', [SupportTicketController::class, 'reply'])
        ->name('reply')->can('reply', 'ticket')->whereNumber('ticket')->middleware('throttle:30,10');
    Route::get('{ticket}/adjuntos/{attachment}', [SupportTicketController::class, 'attachment'])
        ->name('attachments.show')->can('view', 'ticket')->whereNumber(['ticket', 'attachment']);
});

Route::middleware(['auth', 'verified'])->prefix('plataforma/soporte')->name('platform.support.')->group(function () {
    Route::get('/', [PlatformSupportTicketController::class, 'index'])
        ->name('index')->can('platform', SupportTicket::class);
    Route::get('{ticket}', [PlatformSupportTicketController::class, 'show'])
        ->name('show')->can('platform', SupportTicket::class)->whereNumber('ticket');
    Route::post('{ticket}/mensajes', [PlatformSupportTicketController::class, 'reply'])
        ->name('reply')->can('platform', SupportTicket::class)->whereNumber('ticket');
    Route::put('{ticket}', [PlatformSupportTicketController::class, 'update'])
        ->name('update')->can('platform', SupportTicket::class)->whereNumber('ticket');
    Route::get('{ticket}/adjuntos/{attachment}', [PlatformSupportTicketController::class, 'attachment'])
        ->name('attachments.show')->can('platform', SupportTicket::class)->whereNumber(['ticket', 'attachment']);
});

/*
 * GU1: las guías de uso (docs/guia-*.md) para el panel de ayuda. Cualquier usuario con sesión: la clase elige
 * qué guías le tocan según su rol en el condominio activo.
 */
Route::middleware(['auth', 'verified', 'condominium:optional'])->get('ayuda/guias', UserGuideController::class)
    ->name('help.guides');
