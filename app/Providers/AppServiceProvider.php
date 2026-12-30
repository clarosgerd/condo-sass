<?php

namespace App\Providers;

use App\Http\Api\ApiDocumentation;
use App\Notifications\Push\FcmSender;
use App\Notifications\Push\NullPushSender;
use App\Notifications\Push\PushSender;
use App\Shared\Dashboard\Dashboard;
use App\Shared\Navigation\Navigation;
use App\Shared\Navigation\NavigationItem;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(Navigation::class);
        // RE1: los indicadores del panel, que registra cada módulo.
        $this->app->singleton(Dashboard::class);

        // J2: push por FCM solo si hay credenciales de la cuenta de servicio; si no, solo correo.
        $this->app->singleton(PushSender::class, function (): PushSender {
            $path = config('services.fcm.credentials');
            $credentials = FcmSender::credentials(is_string($path) ? $path : null);

            return $credentials === null ? new NullPushSender : new FcmSender($credentials);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureNavigation();
        $this->configureRateLimiting();
        $this->configureMail();
        ApiDocumentation::register();
    }

    /**
     * SP3: las cuentas de ejemplo son del dominio reservado `.test` (la Demo corre también en
     * producción). Un correo que solo va a direcciones `.test` no sale; con el mailer `log` o
     * `array` de desarrollo sí, para poder verlo.
     */
    protected function configureMail(): void
    {
        Event::listen(MessageSending::class, function (MessageSending $event): ?bool {
            if (in_array(config('mail.default'), ['log', 'array'], true)) {
                return null;
            }

            $recipients = [...$event->message->getTo(), ...$event->message->getCc(), ...$event->message->getBcc()];
            $reserved = array_filter($recipients, fn ($address): bool => str_ends_with(mb_strtolower($address->getAddress()), '.test'));

            return $recipients !== [] && count($reserved) === count($recipients) ? false : null;
        });
    }

    /**
     * D3: límites de la API. El login, por IP y por cuenta; el resto, por usuario.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api-login', fn (Request $request) => [
            Limit::perMinute(10)->by('ip:'.$request->ip()),
            Limit::perMinute(5)->by('email:'.mb_strtolower(trim((string) $request->input('email')))),
        ]);

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
    }

    /**
     * D1: secciones comunes del menú. Cada módulo suma las suyas en su provider.
     */
    protected function configureNavigation(): void
    {
        $navigation = $this->app->make(Navigation::class);
        $navigation->section('general', __('General'), order: 0);
        $navigation->section('administration', __('Administración'), order: 50);
        $navigation->section('platform', __('Plataforma'), order: 90);

        $navigation->add(new NavigationItem('general', __('Panel'), 'dashboard', 'layout-grid', order: 0));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
