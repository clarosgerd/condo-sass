<?php

declare(strict_types=1);

use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Http\Controllers\AuditController;
use App\Modules\Tenancy\Http\Controllers\CondominiumSettingsController;
use App\Modules\Tenancy\Http\Controllers\CondominiumSwitchController;
use App\Modules\Tenancy\Http\Controllers\DemoLoginController;
use App\Modules\Tenancy\Http\Controllers\InvitationAcceptanceController;
use App\Modules\Tenancy\Http\Controllers\InvitationController;
use App\Modules\Tenancy\Http\Controllers\OrganizationAccountController;
use App\Modules\Tenancy\Http\Controllers\OrganizationCondominiumController;
use App\Modules\Tenancy\Http\Controllers\OrganizationGuideController;
use App\Modules\Tenancy\Http\Controllers\OrganizationSignupController;
use App\Modules\Tenancy\Http\Controllers\PlanChangeController;
use App\Modules\Tenancy\Http\Controllers\Platform\CondominiumController;
use App\Modules\Tenancy\Http\Controllers\Platform\DashboardController;
use App\Modules\Tenancy\Http\Controllers\Platform\OrganizationController;
use App\Modules\Tenancy\Http\Controllers\Platform\OrganizationManagerController;
use App\Modules\Tenancy\Http\Controllers\Platform\PlanController;
use App\Modules\Tenancy\Http\Controllers\Platform\SignupRequestController;
use App\Modules\Tenancy\Http\Controllers\Platform\SubscriptionController;
use App\Modules\Tenancy\Http\Controllers\Platform\SubscriptionReviewController;
use App\Modules\Tenancy\Http\Controllers\ResidentController;
use App\Modules\Tenancy\Http\Controllers\SubscriptionReceiptController;
use App\Modules\Tenancy\Http\Controllers\UnitController;
use App\Modules\Tenancy\Http\Controllers\UnitImportController;
use App\Modules\Tenancy\Http\Controllers\UnitResidentController;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Modules\Tenancy\Models\UserInvitation;
use App\Modules\Tenancy\Support\PublicDemo;
use Illuminate\Support\Facades\Route;

/*
 * Rutas web del módulo Tenancy. Todas llevan `can:` (B6): lo verifica RoutesAuthorizationTest.
 * Excepción: las públicas de la invitación, donde el token del enlace es la autorización.
 */

// C7: la persona invitada abre el enlace.
// LP2: «Probá la demo» de la página comercial: entra con un clic a la cuenta Demo del rol.
Route::post('demo/{role}', DemoLoginController::class)
    ->name('demo.login')->middleware('throttle:demo-login')->whereIn('role', array_keys(PublicDemo::ROLES));

Route::middleware('throttle:30,1')->group(function () {
    Route::get('invitaciones/{invitationToken}', [InvitationAcceptanceController::class, 'show'])
        ->name('invitations.show');
    Route::post('invitaciones/{invitationToken}/registrarme', [InvitationAcceptanceController::class, 'register'])
        ->middleware('guest')->name('invitations.register');
    Route::post('invitaciones/{invitationToken}/aceptar', [InvitationAcceptanceController::class, 'accept'])
        ->middleware('auth')->name('invitations.accept')->can('accept', 'invitationToken');
});

// X3: el registro público de una administradora.
Route::middleware('guest')->group(function () {
    Route::get('registro', [OrganizationSignupController::class, 'create'])->name('signup.create');
    Route::post('registro', [OrganizationSignupController::class, 'store'])->name('signup.store')->middleware('throttle:5,10');
});

// Plataforma (superadmin): administradoras y condominios. No usa condominio activo.
Route::middleware(['auth', 'verified'])->prefix('plataforma')->name('platform.')->group(function () {
    // PL3: el tablero de consolidación (finanzas, morosidad por condominio, crecimiento).
    Route::get('/', [DashboardController::class, 'index'])
        ->name('dashboard')->can('bill', Organization::class);
    Route::get('tablero/excel', [DashboardController::class, 'export'])
        ->name('overview-excel')->can('bill', Organization::class);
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
    // X4: la bandeja de solicitudes de registro.
    Route::get('solicitudes', [SignupRequestController::class, 'index'])
        ->name('signups.index')->can('bill', Organization::class);
    Route::post('organizaciones/{organization}/rechazar', [SignupRequestController::class, 'reject'])
        ->name('organizations.reject')->can('update', 'organization');

    // X1: responsables de la administradora. scopeBindings: el responsable tiene que ser de ella.
    Route::post('organizaciones/{organization}/responsables', [OrganizationManagerController::class, 'store'])
        ->name('organizations.managers.store')->can('update', 'organization');
    Route::delete('organizaciones/{organization}/responsables/{manager}', [OrganizationManagerController::class, 'destroy'])
        ->name('organizations.managers.destroy')->can('update', 'organization')->scopeBindings();

    // D8: planes por cantidad de viviendas.
    Route::get('planes', [PlanController::class, 'index'])
        ->name('plans.index')->can('viewAny', Plan::class);
    Route::get('planes/crear', [PlanController::class, 'create'])
        ->name('plans.create')->can('create', Plan::class);
    Route::post('planes', [PlanController::class, 'store'])
        ->name('plans.store')->can('create', Plan::class);
    Route::get('planes/{plan}/editar', [PlanController::class, 'edit'])
        ->name('plans.edit')->can('update', 'plan');
    Route::put('planes/{plan}', [PlanController::class, 'update'])
        ->name('plans.update')->can('update', 'plan');
    Route::delete('planes/{plan}', [PlanController::class, 'destroy'])
        ->name('plans.destroy')->can('delete', 'plan');

    // J4: facturación de la plataforma a las administradoras.
    Route::get('facturacion', [SubscriptionController::class, 'index'])
        ->name('subscriptions.index')->can('bill', Organization::class);
    Route::post('facturacion/generar', [SubscriptionController::class, 'generate'])
        ->name('subscriptions.generate')->can('bill', Organization::class);
    Route::get('facturacion/{organization}', [SubscriptionController::class, 'show'])
        ->name('subscriptions.show')->can('bill', Organization::class);
    // X2: pagos por QR que no se registraron solos.
    Route::post('facturacion/{organization}/pagos-qr/{platformIntent}/aplicar', [SubscriptionReviewController::class, 'apply'])
        ->name('subscriptions.reviews.apply')->can('bill', Organization::class)->whereNumber('platformIntent');
    Route::post('facturacion/{organization}/pagos-qr/{platformIntent}/devolver', [SubscriptionReviewController::class, 'refund'])
        ->name('subscriptions.reviews.refund')->can('bill', Organization::class)->whereNumber('platformIntent');
    Route::post('facturacion/{organization}/pagos-qr/{platformIntent}/devuelto', [SubscriptionReviewController::class, 'refunded'])
        ->name('subscriptions.reviews.refunded')->can('bill', Organization::class)->whereNumber('platformIntent');
    // X3: comprobantes de transferencias.
    Route::get('facturacion/{organization}/comprobantes/{receipt}', [SubscriptionReceiptController::class, 'download'])
        ->name('subscriptions.receipts.show')->can('bill', Organization::class)->scopeBindings();
    Route::post('facturacion/{organization}/comprobantes/{receipt}/aprobar', [SubscriptionReceiptController::class, 'approve'])
        ->name('subscriptions.receipts.approve')->can('bill', Organization::class)->scopeBindings();
    Route::post('facturacion/{organization}/comprobantes/{receipt}/rechazar', [SubscriptionReceiptController::class, 'reject'])
        ->name('subscriptions.receipts.reject')->can('bill', Organization::class)->scopeBindings();
    Route::post('facturacion/{organization}/cobros', [SubscriptionController::class, 'storeCharge'])
        ->name('subscriptions.charges.store')->can('bill', Organization::class);
    Route::post('facturacion/{organization}/pagos', [SubscriptionController::class, 'storePayment'])
        ->name('subscriptions.payments.store')->can('bill', Organization::class);
    Route::post('facturacion/{organization}/cobros/{subscriptionCharge}/anular', [SubscriptionController::class, 'voidCharge'])
        ->name('subscriptions.charges.void')->can('bill', Organization::class)->scopeBindings();
    Route::post('facturacion/{organization}/pagos/{subscriptionPayment}/anular', [SubscriptionController::class, 'voidPayment'])
        ->name('subscriptions.payments.void')->can('bill', Organization::class)->scopeBindings();

    Route::get('organizaciones/{organization}/condominios/crear', [CondominiumController::class, 'create'])
        ->name('condominiums.create')->can('create', Condominium::class);
    Route::post('organizaciones/{organization}/condominios', [CondominiumController::class, 'store'])
        ->name('condominiums.store')->can('create', Condominium::class);
    Route::get('condominios/{condominium}/editar', [CondominiumController::class, 'edit'])
        ->name('condominiums.edit')->can('update', 'condominium');
    Route::put('condominios/{condominium}', [CondominiumController::class, 'update'])
        ->name('condominiums.update')->can('update', 'condominium');
});

// X1 y X2: la cuenta de la administradora con la plataforma, para quien responde por ella. El condominio
// es opcional: si tiene uno, el menú lo conserva.
Route::middleware(['auth', 'verified', 'condominium:optional'])->prefix('mi-administradora')->name('organization.')->group(function () {
    Route::get('/', [OrganizationAccountController::class, 'index'])
        ->name('index')->can('manageAny', Organization::class);
    Route::get('{organization}', [OrganizationAccountController::class, 'show'])
        ->name('show')->can('manage', 'organization')->whereNumber('organization');
    Route::post('{organization}/pagar', [OrganizationAccountController::class, 'pay'])
        ->name('pay')->can('manage', 'organization')->whereNumber('organization');
    // X3: transferencias con comprobante.
    Route::post('{organization}/comprobantes', [SubscriptionReceiptController::class, 'store'])
        ->name('receipts.store')->can('manage', 'organization')->whereNumber('organization');
    Route::get('{organization}/comprobantes/{receipt}', [SubscriptionReceiptController::class, 'download'])
        ->name('receipts.show')->can('manage', 'organization')->whereNumber('organization')->scopeBindings();
    // X6: cambiar de plan desde el mes siguiente.
    Route::post('{organization}/cambio-de-plan', [PlanChangeController::class, 'store'])
        ->name('plan-change.store')->can('manage', 'organization')->whereNumber('organization');
    Route::delete('{organization}/cambio-de-plan', [PlanChangeController::class, 'destroy'])
        ->name('plan-change.destroy')->can('manage', 'organization')->whereNumber('organization');
    // X5: primeros pasos y condominios propios.
    Route::get('primeros-pasos', [OrganizationGuideController::class, 'index'])
        ->name('guide.index')->can('manageAny', Organization::class);
    Route::get('{organization}/primeros-pasos', [OrganizationGuideController::class, 'show'])
        ->name('guide')->can('manage', 'organization')->whereNumber('organization');
    Route::get('{organization}/condominios/crear', [OrganizationCondominiumController::class, 'create'])
        ->name('condominiums.create')->can('createCondominium', 'organization')->whereNumber('organization');
    Route::post('{organization}/condominios', [OrganizationCondominiumController::class, 'store'])
        ->name('condominiums.store')->can('createCondominium', 'organization')->whereNumber('organization');
});

// B4: cambiar de condominio. No usa el condominio activo: lo cambia.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('condominio/cambiar/{condominium}', CondominiumSwitchController::class)
        ->name('condominium.switch')->can('switchTo', 'condominium');
});

// Dentro del condominio activo.
Route::middleware(['auth', 'verified', 'condominium'])->group(function () {
    // C3: viviendas.
    Route::get('condominio/viviendas', [UnitController::class, 'index'])
        ->name('condominium.units.index')->can('viewAny', Unit::class);
    Route::get('condominio/viviendas/crear', [UnitController::class, 'create'])
        ->name('condominium.units.create')->can('create', Unit::class);
    Route::post('condominio/viviendas', [UnitController::class, 'store'])
        ->name('condominium.units.store')->can('create', Unit::class);
    // C5/C6: importar desde Excel. Antes de {unit}, para que "importar" no se lea como vivienda.
    Route::get('condominio/viviendas/importar', [UnitImportController::class, 'show'])
        ->name('condominium.units.import')->can('import', Unit::class);
    Route::get('condominio/viviendas/importar/plantilla', [UnitImportController::class, 'template'])
        ->name('condominium.units.import.template')->can('import', Unit::class);
    Route::post('condominio/viviendas/importar', [UnitImportController::class, 'store'])
        ->name('condominium.units.import.store')->can('import', Unit::class);
    Route::get('condominio/viviendas/importar/errores/{report}', [UnitImportController::class, 'errors'])
        ->name('condominium.units.import.errors')->can('import', Unit::class)->whereUuid('report');
    Route::get('condominio/viviendas/{unit}', [UnitController::class, 'show'])
        ->name('condominium.units.show')->can('view', 'unit');
    Route::get('condominio/viviendas/{unit}/editar', [UnitController::class, 'edit'])
        ->name('condominium.units.edit')->can('update', 'unit');
    Route::put('condominio/viviendas/{unit}', [UnitController::class, 'update'])
        ->name('condominium.units.update')->can('update', 'unit');
    Route::delete('condominio/viviendas/{unit}', [UnitController::class, 'destroy'])
        ->name('condominium.units.destroy')->can('delete', 'unit');

    // C7: invitaciones.
    Route::get('condominio/invitaciones', [InvitationController::class, 'index'])
        ->name('condominium.invitations.index')->can('viewAny', UserInvitation::class);
    Route::post('condominio/invitaciones', [InvitationController::class, 'store'])
        ->name('condominium.invitations.store')->can('create', UserInvitation::class);
    Route::post('condominio/invitaciones/{invitation}/reenviar', [InvitationController::class, 'resend'])
        ->name('condominium.invitations.resend')->can('update', 'invitation');
    Route::delete('condominio/invitaciones/{invitation}', [InvitationController::class, 'destroy'])
        ->name('condominium.invitations.destroy')->can('delete', 'invitation');

    // C8: todos los residentes del condominio.
    Route::get('condominio/residentes', [ResidentController::class, 'index'])
        ->name('condominium.residents.index')->can('viewAny', UnitResident::class);

    // C9: auditoría del condominio.
    Route::get('condominio/auditoria', [AuditController::class, 'index'])
        ->name('condominium.audit.index')->can(Permission::AuditView->value);

    // C4: residentes de una vivienda. scopeBindings: el residente tiene que ser de esa vivienda.
    Route::scopeBindings()->group(function () {
        Route::get('condominio/viviendas/{unit}/residentes/agregar', [UnitResidentController::class, 'create'])
            ->name('condominium.residents.create')->can('addResident', 'unit');
        Route::post('condominio/viviendas/{unit}/residentes', [UnitResidentController::class, 'store'])
            ->name('condominium.residents.store')->can('addResident', 'unit');
        Route::get('condominio/viviendas/{unit}/residentes/{resident}/editar', [UnitResidentController::class, 'edit'])
            ->name('condominium.residents.edit')->can('update', 'resident');
        Route::put('condominio/viviendas/{unit}/residentes/{resident}', [UnitResidentController::class, 'update'])
            ->name('condominium.residents.update')->can('update', 'resident');
        Route::delete('condominio/viviendas/{unit}/residentes/{resident}', [UnitResidentController::class, 'destroy'])
            ->name('condominium.residents.destroy')->can('delete', 'resident');
    });

    Route::get('condominio/ajustes', [CondominiumSettingsController::class, 'edit'])
        ->name('condominium.settings.edit')->can(Permission::CondominiumUpdate->value);
    Route::put('condominio/ajustes', [CondominiumSettingsController::class, 'update'])
        ->name('condominium.settings.update')->can(Permission::CondominiumUpdate->value);
});
