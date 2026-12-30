<?php

declare(strict_types=1);

use App\Modules\Billing\Http\Controllers\Api\ChargeController;
use App\Modules\Billing\Http\Controllers\Api\PaymentController;
use App\Modules\Billing\Http\Controllers\Api\PaymentRequestController;
use App\Modules\Billing\Http\Controllers\Api\QrPaymentController;
use App\Modules\Billing\Http\Controllers\Api\RecommendedSupplierController;
use App\Modules\Billing\Http\Controllers\Api\UnitStatementController;
use App\Modules\Billing\Models\PaymentRequest;
use App\Modules\Billing\Models\Supplier;
use App\Modules\Billing\Policies\ResidentAccessPolicy;
use Illuminate\Support\Facades\Route;

/*
 * I1: API v1 del residente (04-api-movil.md §5). Las carga el provider con prefijo `api/v1` y
 * ['api', 'auth:sanctum', 'throttle:api', 'condominium.api']: todo es del condominio de
 * `X-Condominium-Id` y solo de las unidades del usuario. Todas llevan `can:`.
 */
Route::get('units/{unit}/statement', [UnitStatementController::class, 'show'])
    ->name('units.statement')->can(ResidentAccessPolicy::OWN_UNIT, 'unit')->whereNumber('unit');
Route::get('units/{unit}/statement/pdf', [UnitStatementController::class, 'pdf'])
    ->name('units.statement.pdf')->can(ResidentAccessPolicy::OWN_UNIT, 'unit')->whereNumber('unit');
// W1: pagar por QR.
Route::get('units/{unit}/qr', [QrPaymentController::class, 'show'])
    ->name('units.qr')->can(ResidentAccessPolicy::OWN_UNIT, 'unit')->whereNumber('unit');
Route::post('units/{unit}/qr', [QrPaymentController::class, 'store'])
    ->middleware('throttle:10,1')->name('units.qr.store')->can(ResidentAccessPolicy::OWN_UNIT, 'unit')->whereNumber('unit');

Route::get('charges', [ChargeController::class, 'index'])
    ->name('charges.index')->can(ResidentAccessPolicy::RESIDENT);

Route::get('payments', [PaymentController::class, 'index'])
    ->name('payments.index')->can(ResidentAccessPolicy::RESIDENT);
Route::get('payments/{payment}/receipt', [PaymentController::class, 'receipt'])
    ->name('payments.receipt')->can('viewOwn', 'payment')->whereNumber('payment');

Route::get('payment-requests', [PaymentRequestController::class, 'index'])
    ->name('payment-requests.index')->can('submit', PaymentRequest::class);
Route::post('payment-requests', [PaymentRequestController::class, 'store'])
    ->name('payment-requests.store')->can('submit', PaymentRequest::class);
Route::get('bank-account', [PaymentRequestController::class, 'bankAccount'])
    ->name('bank-account.show')->can(ResidentAccessPolicy::RESIDENT);

// SD1 (ACC-21): los proveedores recomendados.
Route::get('suppliers/recommended', [RecommendedSupplierController::class, 'index'])
    ->name('suppliers.recommended')->can('viewDirectory', Supplier::class);
