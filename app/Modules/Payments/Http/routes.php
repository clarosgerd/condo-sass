<?php

declare(strict_types=1);

use App\Modules\Payments\Http\Controllers\IntentController;
use App\Modules\Payments\Http\Controllers\PaymentAccountController;
use App\Modules\Payments\Models\PaymentAccount;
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

// Y2: la cuenta de cobro por QR del condominio y la de la plataforma.
Route::middleware(['auth', 'verified', 'condominium'])->prefix('condominio/cobro-qr')->name('condominium.payment-account.')->group(function () {
    Route::get('/', [PaymentAccountController::class, 'edit'])->name('edit')->can('manage', PaymentAccount::class);
    Route::put('/', [PaymentAccountController::class, 'store'])->name('store')->can('manage', PaymentAccount::class);
    Route::post('probar', [PaymentAccountController::class, 'test'])->name('test')->can('manage', PaymentAccount::class);
    Route::delete('/', [PaymentAccountController::class, 'destroy'])->name('destroy')->can('manage', PaymentAccount::class);
});
Route::middleware(['auth', 'verified'])->prefix('plataforma/cobro-qr')->name('platform.payment-account.')->group(function () {
    Route::get('/', [PaymentAccountController::class, 'edit'])->name('edit')->can('managePlatform', PaymentAccount::class);
    Route::put('/', [PaymentAccountController::class, 'store'])->name('store')->can('managePlatform', PaymentAccount::class);
    Route::post('probar', [PaymentAccountController::class, 'test'])->name('test')->can('managePlatform', PaymentAccount::class);
    Route::delete('/', [PaymentAccountController::class, 'destroy'])->name('destroy')->can('managePlatform', PaymentAccount::class);
});

// X2: los de la plataforma, para quien paga el plan de su administradora. Sin condominio obligatorio.
Route::middleware(['auth', 'verified', 'condominium:optional'])->prefix('mi-administradora/pagos-qr')->name('organization.payments.')
    ->whereNumber('platformIntent')->group(function () {
        Route::get('{platformIntent}', [IntentController::class, 'show'])
            ->name('show')->can('viewOwn', 'platformIntent');
        Route::delete('{platformIntent}', [IntentController::class, 'cancel'])
            ->name('cancel')->can('viewOwn', 'platformIntent');
        Route::post('{platformIntent}/simular', [IntentController::class, 'simulate'])
            ->name('simulate')->can('simulate', 'platformIntent');
    });
