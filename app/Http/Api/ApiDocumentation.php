<?php

declare(strict_types=1);

namespace App\Http\Api;

use App\Models\User;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Support\Facades\Gate;

/**
 * D6: documentación OpenAPI de la API v1 en `/docs/api` (JSON en `/docs/api.json`), generada con
 * Scramble desde el código. Ajusta lo que Scramble no puede deducir:
 *
 * - el formato de error propio (`ApiErrorRenderer`) en lugar del de Laravel;
 * - el header `X-Condominium-Id` en las rutas con `condominium.api` (D4);
 * - el 404 de las rutas con id en la URL.
 *
 * Fuera de local solo la ve el superadmin.
 */
final class ApiDocumentation
{
    public const string ERROR_SCHEMA = 'ApiError';

    public static function register(): void
    {
        Gate::define('viewApiDocs', fn (?User $user): bool => $user?->is_superadmin === true);

        Scramble::configure()
            ->withOperationTransformers(self::documentOperation(...))
            ->withDocumentTransformers(self::documentErrors(...));
    }

    private static function documentOperation(Operation $operation, RouteInfo $routeInfo): void
    {
        $middleware = $routeInfo->route->gatherMiddleware();

        if (in_array('condominium.api', $middleware, true)) {
            $operation->addParameters([
                Parameter::make('X-Condominium-Id', 'header')
                    ->required(true)
                    ->setSchema(Schema::fromType(new IntegerType))
                    ->description('Condominio en el que se opera. Tiene que ser uno donde el usuario tenga membresía activa (ver `GET /me`); si falta o no corresponde, responde 403.'),
            ]);
        }

        $codes = array_map(fn (Response|Reference $response) => $response instanceof Response ? $response->code : null, $operation->responses ?? []);

        if ($routeInfo->route->parameterNames() !== [] && ! in_array(404, $codes, true)) {
            $operation->addResponse(Response::make(404)->setDescription('No existe o no es tuyo'));
        }
    }

    /** Todas las respuestas de error usan el formato de `ApiErrorRenderer`. */
    private static function documentErrors(OpenApi $openApi): void
    {
        $components = $openApi->components;
        $components->addSchema(self::ERROR_SCHEMA, Schema::fromType(self::errorType()));
        $error = new Reference('schemas', self::ERROR_SCHEMA, $components);

        $apply = function (Response $response) use ($error): void {
            if (is_int($response->code) && $response->code >= 400) {
                $response->content = [];
                $response->setContent('application/json', $error);
            }
        };

        foreach ($components->responses as $response) {
            if ($response instanceof Response) {
                $apply($response);
            }
        }

        foreach ($openApi->paths as $path) {
            foreach ($path->operations as $operation) {
                foreach ($operation->responses ?? [] as $response) {
                    if ($response instanceof Response) {
                        $apply($response);
                    }
                }
            }
        }
    }

    private static function errorType(): ObjectType
    {
        $fields = (new ObjectType)
            ->additionalProperties((new ArrayType)->setItems(new StringType))
            ->setDescription('Solo en `validation_failed`: mensajes por campo.');

        $error = (new ObjectType)
            ->addProperty('code', (new StringType)->setDescription('Código estable para la app: `unauthenticated`, `forbidden`, `not_found`, `validation_failed`, `conflict`, `rate_limited`, `upgrade_required`, `server_error` o uno propio del endpoint (por ejemplo `email_unverified`).'))
            ->addProperty('message', (new StringType)->setDescription('Mensaje para mostrar, en español.'))
            ->addProperty('fields', $fields)
            ->addProperty('request_id', (new StringType)->setDescription('Igual al header `X-Request-Id`; sirve para buscar el error en los logs.'))
            ->setRequired(['code', 'message', 'request_id']);

        return (new ObjectType)->addProperty('error', $error)->setRequired(['error']);
    }
}
