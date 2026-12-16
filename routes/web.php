<?php

use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

// El inicio fija el condominio si el usuario tiene alguno, pero también lo ven el superadmin y
// quien todavía no tiene condominio.
Route::middleware(['auth', 'verified', 'condominium:optional'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
