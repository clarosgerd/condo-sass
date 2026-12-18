<?php

use App\Http\Controllers\PwaController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

// J3: el manifest de la app instalable (el service worker es public/sw.js).
Route::get('manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');

// El inicio fija el condominio si el usuario tiene alguno, pero también lo ven el superadmin y
// quien todavía no tiene condominio.
Route::middleware(['auth', 'verified', 'condominium:optional'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
