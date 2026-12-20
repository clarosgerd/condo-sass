<?php

declare(strict_types=1);

use App\Modules\Payments\Http\Controllers\IntentController;
use Illuminate\Support\Facades\Route;

// W1: los cobros por QR de quien entra.
Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio/pagos-qr')->name('condominium.payments.')
    ->whereNumber('intent')->group(function () {
        Route::get('{intent}', [IntentController::class, 'show'])
            ->name('show')->can('viewOwn', 'intent');
        Route::delete('{intent}', [IntentController::class, 'cancel'])
            ->name('cancel')->can('viewOwn', 'intent');
        // V2: solo con un cobro simulado.
        Route::post('{intent}/simular', [IntentController::class, 'simulate'])
            ->name('simulate')->can('simulate', 'intent');
    });
