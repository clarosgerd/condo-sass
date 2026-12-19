<?php

declare(strict_types=1);

use App\Modules\Community\Http\Controllers\Api\AnnouncementController;
use App\Modules\Community\Http\Controllers\Api\DocumentController;
use App\Modules\Community\Models\Announcement;
use App\Modules\Community\Models\Document;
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
