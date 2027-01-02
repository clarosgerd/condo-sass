<?php

use App\Http\Api\ApiErrorRenderer;
use App\Http\Api\AssignRequestId;
use App\Http\Middleware\BlockDemoAccountChanges;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Modules\Tenancy\Http\Middleware\ResolveApiCondominium;
use App\Modules\Tenancy\Http\Middleware\ResolveCondominium;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // El condominio activo se fija antes de resolver los modelos de la ruta ({unit}…) y de `can:`:
        // los modelos de un condominio solo se encuentran dentro de su contexto.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveCondominium::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveApiCondominium::class);

        // D3: id de petición en la API (logs y errores).
        $middleware->api(prepend: [AssignRequestId::class]);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            // LP2: las cuentas de la Demo no cambian la cuenta.
            BlockDemoAccountChanges::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // D3: errores de /api con el formato de 04-api-movil.md.
        ApiErrorRenderer::register($exceptions);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
