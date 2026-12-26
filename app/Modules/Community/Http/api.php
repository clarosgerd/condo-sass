<?php

declare(strict_types=1);

use App\Modules\Community\Http\Controllers\Api\AnnouncementController;
use App\Modules\Community\Http\Controllers\Api\DocumentController;
use App\Modules\Community\Http\Controllers\Api\PollController;
use App\Modules\Community\Models\Announcement;
use App\Modules\Community\Models\Document;
use App\Modules\Community\Models\Poll;
use Illuminate\Support\Facades\Route;

/*
 * I2, I3: API v1 de Community (04-api-movil §5: `GET /announcements` y `GET /documents`). Dentro del condominio de
 * `X-Condominium-Id`; todas llevan `can:`.
 */
Route::get('announcements', [AnnouncementController::class, 'index'])
    ->name('announcements.index')->can('viewAny', Announcement::class);
Route::get('announcements/{announcement}', [AnnouncementController::class, 'show'])
    ->name('announcements.show')->can('view', 'announcement')->whereNumber('announcement');
Route::get('documents', [DocumentController::class, 'index'])
    ->name('documents.index')->can('viewAny', Document::class);
Route::get('documents/{document}/download', [DocumentController::class, 'download'])
    ->name('documents.download')->can('view', 'document')->whereNumber('document');

// VT1 (COM-03): votaciones (04-api-movil: `GET /polls` y `POST /polls/{id}/vote`).
Route::get('polls', [PollController::class, 'index'])
    ->name('polls.index')->can('viewAny', Poll::class);
Route::get('polls/{poll}', [PollController::class, 'show'])
    ->name('polls.show')->can('view', 'poll')->whereNumber('poll');
Route::post('polls/{poll}/vote', [PollController::class, 'vote'])
    ->middleware('throttle:30,1')->name('polls.vote')->can('vote', 'poll')->whereNumber('poll');
