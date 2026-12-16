<?php

declare(strict_types=1);

use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Http\Controllers\CondominiumSettingsController;
use App\Modules\Tenancy\Http\Controllers\Platform\CondominiumController;
use App\Modules\Tenancy\Http\Controllers\Platform\OrganizationController;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use Illuminate\Support\Facades\Route;

/*
 * Rutas web del módulo Tenancy. Todas llevan `can:` (B6): lo verifica RoutesAuthorizationTest.
 */

// Plataforma (superadmin): administradoras y condominios. No usa condominio activo.
Route::middleware(['auth', 'verified'])->prefix('plataforma')->name('platform.')->group(function () {
    Route::get('organizaciones', [OrganizationController::class, 'index'])
        ->name('organizations.index')->can('viewAny', Organization::class);
    Route::get('organizaciones/crear', [OrganizationController::class, 'create'])
        ->name('organizations.create')->can('create', Organization::class);
    Route::post('organizaciones', [OrganizationController::class, 'store'])
        ->name('organizations.store')->can('create', Organization::class);
    Route::get('organizaciones/{organization}/editar', [OrganizationController::class, 'edit'])
        ->name('organizations.edit')->can('update', 'organization');
    Route::put('organizaciones/{organization}', [OrganizationController::class, 'update'])
        ->name('organizations.update')->can('update', 'organization');
    Route::post('organizaciones/{organization}/suspender', [OrganizationController::class, 'suspend'])
        ->name('organizations.suspend')->can('update', 'organization');
    Route::post('organizaciones/{organization}/activar', [OrganizationController::class, 'activate'])
        ->name('organizations.activate')->can('update', 'organization');

    Route::get('organizaciones/{organization}/condominios/crear', [CondominiumController::class, 'create'])
        ->name('condominiums.create')->can('create', Condominium::class);
    Route::post('organizaciones/{organization}/condominios', [CondominiumController::class, 'store'])
        ->name('condominiums.store')->can('create', Condominium::class);
    Route::get('condominios/{condominium}/editar', [CondominiumController::class, 'edit'])
        ->name('condominiums.edit')->can('update', 'condominium');
    Route::put('condominios/{condominium}', [CondominiumController::class, 'update'])
        ->name('condominiums.update')->can('update', 'condominium');
});

// Dentro del condominio activo.
Route::middleware(['auth', 'verified', 'condominium'])->group(function () {
    Route::get('condominio/ajustes', [CondominiumSettingsController::class, 'edit'])
        ->name('condominium.settings.edit')->can(Permission::CondominiumUpdate->value);
    Route::put('condominio/ajustes', [CondominiumSettingsController::class, 'update'])
        ->name('condominium.settings.update')->can(Permission::CondominiumUpdate->value);
});
