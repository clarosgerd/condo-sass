<?php

declare(strict_types=1);

namespace App\Http\Api;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * D3: todos los errores de /api salen con el mismo formato (04-api-movil.md §4):
 *
 *     { "error": { "code": "validation_failed", "message": "…", "fields": {…}, "request_id": "…" } }
 */
final class ApiErrorRenderer
{
    /** Código por estado HTTP cuando la excepción no trae uno propio. */
    private const array CODES = [
        400 => 'bad_request',
        401 => 'unauthenticated',
        403 => 'forbidden',
        404 => 'not_found',
        405 => 'method_not_allowed',
        409 => 'conflict',
        419 => 'unauthenticated',
        422 => 'validation_failed',
        426 => 'upgrade_required',
        429 => 'rate_limited',
    ];

    public static function register(Exceptions $exceptions): void
    {
        $exceptions->render(function (Throwable $exception, Request $request): ?JsonResponse {
            return $request->is('api/*') ? self::render($exception) : null;
        });
    }

    public static function render(Throwable $exception): JsonResponse
    {
        [$status, $code, $message, $fields, $headers] = match (true) {
            $exception instanceof ApiException => [$exception->status, $exception->errorCode, $exception->getMessage(), null, []],
            $exception instanceof ValidationException => [422, 'validation_failed', __('Los datos enviados no son válidos.'), $exception->errors(), []],
            $exception instanceof AuthenticationException => [401, 'unauthenticated', __('Tenés que iniciar sesión.'), null, []],
            $exception instanceof AuthorizationException => [403, 'forbidden', __('No tenés permiso para hacer esto.'), null, []],
            $exception instanceof ModelNotFoundException => [404, 'not_found', __('No se encontró.'), null, []],
            $exception instanceof ThrottleRequestsException => [429, 'rate_limited', __('Demasiados intentos. Esperá un momento.'), null, $exception->getHeaders()],
            $exception instanceof HttpExceptionInterface => self::fromHttp($exception),
            default => [500, 'server_error', __('Ocurrió un error. Intentá de nuevo.'), null, []],
        };

        $error = ['code' => $code, 'message' => $message];

        if ($fields !== null) {
            $error['fields'] = $fields;
        }

        $error['request_id'] = Context::get('request_id') ?? (string) Str::ulid();

        if ($status >= 500 && config('app.debug')) {
            $error['debug'] = $exception->getMessage();
        }

        return new JsonResponse(['error' => $error], $status, $headers);
    }

    /**
     * @return array{0: int, 1: string, 2: string, 3: null, 4: array<string, string>}
     */
    private static function fromHttp(HttpExceptionInterface $exception): array
    {
        $status = $exception->getStatusCode();
        $message = $exception->getMessage();

        if ($message === '') {
            $message = match ($status) {
                403 => __('No tenés permiso para hacer esto.'),
                404 => __('No se encontró.'),
                default => __('No se pudo completar la operación.'),
            };
        }

        /** @var array<string, string> $headers */
        $headers = $exception->getHeaders();

        return [$status, self::CODES[$status] ?? ($status >= 500 ? 'server_error' : 'error'), $message, null, $headers];
    }
}
