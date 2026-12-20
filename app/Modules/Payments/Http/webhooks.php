<?php

declare(strict_types=1);

use App\Modules\Payments\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

// V3: fuera de `web` (sin sesión ni CSRF). Autentica el controlador, con las credenciales de la cuenta.
Route::post('webhooks/pagos/{provider}', WebhookController::class)->name('payments.webhook');
