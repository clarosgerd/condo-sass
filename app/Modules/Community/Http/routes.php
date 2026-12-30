<?php

declare(strict_types=1);

use App\Modules\Community\Http\Controllers\AnnouncementController;
use App\Modules\Community\Http\Controllers\DocumentController;
use App\Modules\Community\Http\Controllers\MeetingController;
use App\Modules\Community\Http\Controllers\MessageTemplateController;
use App\Modules\Community\Http\Controllers\PollController;
use App\Modules\Community\Http\Controllers\SignedDocumentController;
use App\Modules\Community\Models\Announcement;
use App\Modules\Community\Models\Document;
use App\Modules\Community\Models\Meeting;
use App\Modules\Community\Models\MessageTemplate;
use App\Modules\Community\Models\Poll;
use Illuminate\Support\Facades\Route;

/*
 * Rutas web del módulo Community. Todas llevan `can:` (B6) y van dentro del condominio activo, salvo
 * la descarga firmada de la app.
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

Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio/documentos')->name('condominium.community.documents.')->group(function () {
    // I3: documentos. La administración los sube; los demás ven y bajan los de sus roles.
    Route::get('/', [DocumentController::class, 'index'])
        ->name('index')->can('viewAny', Document::class);
    Route::get('subir', [DocumentController::class, 'create'])
        ->name('create')->can('manage', Document::class);
    Route::post('/', [DocumentController::class, 'store'])
        ->name('store')->can('manage', Document::class);
    Route::get('{document}/editar', [DocumentController::class, 'edit'])
        ->name('edit')->can('update', 'document')->whereNumber('document');
    // Llega como POST con _method=PUT: un PUT multipart no trae el archivo en PHP.
    Route::put('{document}', [DocumentController::class, 'update'])
        ->name('update')->can('update', 'document')->whereNumber('document');
    Route::delete('{document}', [DocumentController::class, 'destroy'])
        ->name('destroy')->can('delete', 'document')->whereNumber('document');
    Route::get('{document}/descargar', [DocumentController::class, 'download'])
        ->name('download')->can('view', 'document')->whereNumber('document');
});

// Mensajes comunes para WhatsApp: los usa y los edita la administración.
Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio/mensajes')->name('condominium.community.messages.')->group(function () {
    Route::get('/', [MessageTemplateController::class, 'index'])
        ->name('index')->can('viewAny', MessageTemplate::class);
    Route::post('/', [MessageTemplateController::class, 'store'])
        ->name('store')->can('create', MessageTemplate::class);
    Route::put('{messageTemplate}', [MessageTemplateController::class, 'update'])
        ->name('update')->can('update', 'messageTemplate')->whereNumber('messageTemplate');
    Route::delete('{messageTemplate}', [MessageTemplateController::class, 'destroy'])
        ->name('destroy')->can('delete', 'messageTemplate')->whereNumber('messageTemplate');
});

// I3: descarga para la app por URL firmada. Sin sesión: la firma (que da la API tras verificar el permiso) es la autorización.
Route::middleware('signed')->prefix('comunidad/documentos')->name('condominium.community.signed.')->group(function () {
    Route::get('{condominium}/{document}', [SignedDocumentController::class, 'document'])
        ->name('document')->whereNumber(['condominium', 'document']);
});

Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio/votaciones')->name('condominium.community.polls.')->group(function () {
    // VT1 (COM-03): votaciones. La administración y el directorio las arman; los residentes votan.
    Route::get('/', [PollController::class, 'index'])
        ->name('index')->can('viewAny', Poll::class);
    Route::get('crear', [PollController::class, 'create'])
        ->name('create')->can('create', Poll::class);
    Route::post('/', [PollController::class, 'store'])
        ->name('store')->can('create', Poll::class);
    Route::get('{poll}', [PollController::class, 'show'])
        ->name('show')->can('view', 'poll')->whereNumber('poll');
    Route::get('{poll}/editar', [PollController::class, 'edit'])
        ->name('edit')->can('update', 'poll')->whereNumber('poll');
    Route::put('{poll}', [PollController::class, 'update'])
        ->name('update')->can('update', 'poll')->whereNumber('poll');
    Route::post('{poll}/abrir', [PollController::class, 'open'])
        ->name('open')->can('open', 'poll')->whereNumber('poll');
    Route::post('{poll}/cerrar', [PollController::class, 'close'])
        ->name('close')->can('close', 'poll')->whereNumber('poll');
    Route::post('{poll}/cancelar', [PollController::class, 'cancel'])
        ->name('cancel')->can('cancel', 'poll')->whereNumber('poll');
    Route::post('{poll}/votar', [PollController::class, 'vote'])
        ->middleware('throttle:30,1')->name('vote')->can('vote', 'poll')->whereNumber('poll');
});

Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio/reuniones')->name('condominium.community.meetings.')->group(function () {
    // MT1 (COM-04): reuniones. La administración y el directorio las convocan y escriben el acta; los residentes entran.
    Route::get('/', [MeetingController::class, 'index'])
        ->name('index')->can('viewAny', Meeting::class);
    Route::get('crear', [MeetingController::class, 'create'])
        ->name('create')->can('create', Meeting::class);
    Route::post('/', [MeetingController::class, 'store'])
        ->name('store')->can('create', Meeting::class);
    Route::get('{meeting}', [MeetingController::class, 'show'])
        ->name('show')->can('view', 'meeting')->whereNumber('meeting');
    Route::get('{meeting}/editar', [MeetingController::class, 'edit'])
        ->name('edit')->can('update', 'meeting')->whereNumber('meeting');
    Route::put('{meeting}', [MeetingController::class, 'update'])
        ->name('update')->can('update', 'meeting')->whereNumber('meeting');
    Route::post('{meeting}/convocar', [MeetingController::class, 'call'])
        ->name('call')->can('call', 'meeting')->whereNumber('meeting');
    Route::post('{meeting}/cancelar', [MeetingController::class, 'cancel'])
        ->name('cancel')->can('cancel', 'meeting')->whereNumber('meeting');
    Route::post('{meeting}/unirme', [MeetingController::class, 'join'])
        ->middleware('throttle:30,1')->name('join')->can('join', 'meeting')->whereNumber('meeting');
    Route::post('{meeting}/asistencia', [MeetingController::class, 'mark'])
        ->name('attendance.store')->can('attendance', 'meeting')->whereNumber('meeting');
    Route::delete('{meeting}/asistencia/{attendance}', [MeetingController::class, 'unmark'])
        ->name('attendance.destroy')->can('attendance', 'meeting')->whereNumber(['meeting', 'attendance']);
    Route::post('{meeting}/acta', [MeetingController::class, 'close'])
        ->name('close')->can('close', 'meeting')->whereNumber('meeting');
});
