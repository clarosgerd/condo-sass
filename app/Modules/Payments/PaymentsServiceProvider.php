<?php

declare(strict_types=1);

namespace App\Modules\Payments;

use App\Modules\Payments\Console\CheckIntentsCommand;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Módulo Payments: cobro por QR (15-fase-1b-backlog.md). No sabe de expensas ni de planes: cobra un
 * monto y avisa con PaymentConfirmed. V1: cuentas y cobros. V2: simulador. V3: avisos y confirmación.
 */
final class PaymentsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        if (! $this->app->routesAreCached()) {
            Route::middleware(['api', 'throttle:120,1'])->group(__DIR__.'/Http/webhooks.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([CheckIntentsCommand::class]);
        }
    }
}
