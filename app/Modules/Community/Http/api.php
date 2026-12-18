<?php

declare(strict_types=1);

use App\Modules\Community\Http\Controllers\Api\AnnouncementController;
use App\Modules\Community\Models\Announcement;
use Illuminate\Support\Facades\Route;

/*
 * I2: API v1 de Community (04-api-movil §5: `GET /announcements`). Dentro del condominio de
 * `X-Condominium-Id`; todas llevan `can:`.
 */
Route::get('announcements', [AnnouncementController::class, 'index'])
    ->name('announcements.index')->can('viewAny', Announcement::class);
Route::get('announcements/{announcement}', [AnnouncementController::class, 'show'])
    ->name('announcements.show')->can('view', 'announcement')->whereNumber('announcement');
