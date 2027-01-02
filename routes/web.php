<?php

use App\Http\Controllers\LandingController;
use App\Http\Controllers\PwaController;
use App\Modules\Reports\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

// LP1: la página comercial, en Blade (sin JS, para el buscador).
Route::get('/', LandingController::class)->name('home');

// J3: el manifest de la app instalable (el service worker es public/sw.js).
Route::get('manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');

// El inicio fija el condominio si el usuario tiene alguno, pero también lo ven el superadmin y
// quien todavía no tiene condominio.
Route::middleware(['auth', 'verified', 'condominium:optional'])->group(function () {
    // RE1: con los indicadores del condominio activo y el resumen de los demás.
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

require __DIR__.'/settings.php';
