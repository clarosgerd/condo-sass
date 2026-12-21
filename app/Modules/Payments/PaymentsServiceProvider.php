<?php

declare(strict_types=1);

namespace App\Modules\Payments;

use App\Modules\Payments\Console\CheckIntentsCommand;
use App\Modules\Payments\Models\PaymentAccount;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Policies\PaymentAccountPolicy;
use App\Modules\Payments\Policies\PaymentIntentPolicy;
use App\Modules\Payments\Support\PaymentPurposes;
use App\Shared\Navigation\Navigation;
use App\Shared\Navigation\NavigationItem;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Módulo Payments: cobro por QR (15-fase-1b-backlog.md). No sabe de expensas ni de planes: cobra un
 * monto y avisa con PaymentConfirmed. V1: cuentas y cobros. V2: simulador. V3: avisos y confirmación. W1: la
 * pantalla del QR.
 */
final class PaymentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PaymentPurposes::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Gate::policy(PaymentIntent::class, PaymentIntentPolicy::class);
        Gate::policy(PaymentAccount::class, PaymentAccountPolicy::class);

        // X2: un cobro de la plataforma, que la consulta común nunca trae.
        Route::bind('platformIntent', fn (string $id): PaymentIntent => PaymentIntent::platform()->findOrFail((int) $id));

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(__DIR__.'/Http/routes.php');
            Route::middleware(['api', 'auth:sanctum', 'throttle:api', 'condominium.api'])
                ->prefix('api/v1')->name('api.v1.')
                ->group(__DIR__.'/Http/api.php');
            Route::middleware(['api', 'throttle:120,1'])->group(__DIR__.'/Http/webhooks.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([CheckIntentsCommand::class]);
        }

        // Y2: la cuenta SIP de la plataforma, para cobrar los planes.
        $this->app->make(Navigation::class)->add(new NavigationItem('platform', __('Cobro por QR'), 'platform.payment-account.edit', 'credit-card', order: 40));
    }
}
