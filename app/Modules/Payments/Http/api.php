<?php

declare(strict_types=1);

use App\Modules\Payments\Http\Controllers\Api\IntentController;
use Illuminate\Support\Facades\Route;

// W1: API v1 de los cobros por QR, dentro del condominio de `X-Condominium-Id`.
Route::get('payment-intents/{intent}', [IntentController::class, 'show'])
    ->name('payment-intents.show')->can('viewOwn', 'intent')->whereNumber('intent');
Route::delete('payment-intents/{intent}', [IntentController::class, 'cancel'])
    ->name('payment-intents.cancel')->can('viewOwn', 'intent')->whereNumber('intent');
