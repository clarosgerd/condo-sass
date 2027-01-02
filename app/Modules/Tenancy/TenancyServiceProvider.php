<?php

declare(strict_types=1);

namespace App\Modules\Tenancy;

use App\Modules\Payments\Events\PaymentConfirmed;
use App\Modules\Payments\Events\PaymentNeedsReview;
use App\Modules\Payments\Support\PaymentPurposes;
use App\Modules\Tenancy\Actions\StartSubscriptionPayment;
use App\Modules\Tenancy\Authorization\TenantAuthorization;
use App\Modules\Tenancy\Console\ApplyPlanChangesCommand;
use App\Modules\Tenancy\Console\CondominiumSummaryCommand;
use App\Modules\Tenancy\Console\CreateSuperadminCommand;
use App\Modules\Tenancy\Console\ExpireSignupRequestsCommand;
use App\Modules\Tenancy\Console\ResetDemoCommand;
use App\Modules\Tenancy\Http\Middleware\ResolveApiCondominium;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use App\Modules\Tenancy\Listeners\NotifySubscriptionPaymentInReview;
use App\Modules\Tenancy\Listeners\RegisterQrSubscriptionPayment;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\SubscriptionPayment;
use App\Modules\Tenancy\Models\Unit;
use App\Modules\Tenancy\Models\UnitResident;
use App\Modules\Tenancy\Models\UserInvitation;
use App\Modules\Tenancy\Policies\CondominiumPolicy;
use App\Modules\Tenancy\Policies\OrganizationPolicy;
use App\Modules\Tenancy\Policies\PlanPolicy;
use App\Modules\Tenancy\Policies\UnitPolicy;
use App\Modules\Tenancy\Policies\UnitResidentPolicy;
use App\Modules\Tenancy\Policies\UserInvitationPolicy;
use App\Modules\Tenancy\Support\PlanFeatures;
use App\Shared\Navigation\Navigation;
use App\Shared\Navigation\NavigationItem;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Módulo Tenancy: administradoras, condominios, viviendas, membresías e invitaciones.
 * Cada módulo tiene su provider, registrado en bootstrap/providers.php.
 */
final class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Una instancia por petición o job: el worker la reinicia entre jobs.
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(TenantAuthorization::class);
    }

    public function boot(Router $router): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        // LP2: «Probá la demo» cuenta por IP: cada clic inicia sesión, así que contar por usuario no frena.
        RateLimiter::for('demo-login', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        Gate::policy(Organization::class, OrganizationPolicy::class);
        Gate::policy(Plan::class, PlanPolicy::class);
        Gate::policy(Condominium::class, CondominiumPolicy::class);
        Gate::policy(Unit::class, UnitPolicy::class);
        Gate::policy(UnitResident::class, UnitResidentPolicy::class);
        Gate::policy(UserInvitation::class, UserInvitationPolicy::class);

        // SP4: una habilidad por función del plan (`plan.utilities`), según el condominio activo.
        foreach (array_keys(Plan::FEATURES) as $feature) {
            Gate::define(PlanFeatures::ability($feature), fn (): bool => PlanFeatures::allows($feature));
        }

        // X2: el pago del plan por QR.
        Event::listen(PaymentConfirmed::class, RegisterQrSubscriptionPayment::class);
        Event::listen(PaymentNeedsReview::class, NotifySubscriptionPaymentInReview::class);
        $this->app->make(PaymentPurposes::class)->register(StartSubscriptionPayment::PURPOSE, fn (int $intentId, array $subject): array => [
            'title' => __('Plan de :organization', ['organization' => (string) Organization::query()->whereKey((int) $subject['organization_id'])->value('name')]),
            'back_url' => route('organization.show', (int) $subject['organization_id'], absolute: false),
            'payment_id' => SubscriptionPayment::query()->where('payment_intent_id', $intentId)->first()?->id,
            'receipt_url' => null,
        ]);

        // El enlace de la invitación trae el token; se busca por su hash en cualquier condominio.
        Route::bind('invitationToken', fn (string $token): UserInvitation => UserInvitation::findByToken($token) ?? abort(404));

        // Las rutas de negocio de la web van con ['auth', 'condominium'].
        $router->aliasMiddleware('condominium', ResolveCondominium::class);
        // D4: en la API, el condominio viene en X-Condominium-Id.
        $router->aliasMiddleware('condominium.api', ResolveApiCondominium::class);

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(__DIR__.'/Http/routes.php');
            Route::middleware(['api', 'auth:sanctum', 'throttle:api', 'condominium.api'])
                ->prefix('api/v1')->name('api.v1.')
                ->group(__DIR__.'/Http/api.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([ApplyPlanChangesCommand::class, CondominiumSummaryCommand::class, CreateSuperadminCommand::class, ExpireSignupRequestsCommand::class, ResetDemoCommand::class]);
        }

        $this->registerNavigation();
    }

    /**
     * D1: ítems del menú del módulo. Cada uno se muestra solo si su ruta deja entrar.
     */
    private function registerNavigation(): void
    {
        $navigation = $this->app->make(Navigation::class);
        $active = fn (): ?Condominium => ($id = app(TenantContext::class)->id()) === null
            ? null
            : Condominium::query()->find($id);

        $navigation->section('condominium', fn (): ?string => $active()?->name, order: 10);

        $navigation->add(new NavigationItem(
            'condominium',
            fn (): string => ucfirst($active()?->unitLabelPlural() ?? __('viviendas')),
            'condominium.units.index',
            'door-open',
            order: 10,
        ));
        $navigation->add(new NavigationItem('condominium', __('Residentes'), 'condominium.residents.index', 'users', order: 20));

        $navigation->add(new NavigationItem('administration', __('Invitaciones'), 'condominium.invitations.index', 'mail-plus', order: 10));
        $navigation->add(new NavigationItem('administration', __('Auditoría'), 'condominium.audit.index', 'history', order: 20));
        $navigation->add(new NavigationItem('administration', __('Ajustes del condominio'), 'condominium.settings.edit', 'settings', order: 30));

        $navigation->section('organization', __('Administradora'), order: 80);
        $navigation->add(new NavigationItem('organization', __('Primeros pasos'), 'organization.guide.index', 'list-checks', order: 5));
        $navigation->add(new NavigationItem('organization', __('Plan y pagos'), 'organization.index', 'credit-card', order: 10));
        $navigation->add(new NavigationItem('platform', __('Tablero'), 'platform.dashboard', 'bar-chart', order: 1));
        $navigation->add(new NavigationItem('platform', __('Solicitudes'), 'platform.signups.index', 'inbox', order: 5));
        $navigation->add(new NavigationItem('platform', __('Administradoras'), 'platform.organizations.index', 'building', order: 10));
        $navigation->add(new NavigationItem('platform', __('Planes'), 'platform.plans.index', 'layers', order: 20));
        $navigation->add(new NavigationItem('platform', __('Facturación'), 'platform.subscriptions.index', 'receipt', order: 30));
    }
}
