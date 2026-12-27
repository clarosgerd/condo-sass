<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Routing\Route as RouteObject;
use Illuminate\Support\Facades\Route;

/*
 * D6: documentación OpenAPI de la API v1 en /docs/api.
 */

function superadmin(): User
{
    return User::factory()->create(['is_superadmin' => true]);
}

function apiSpec(): array
{
    return test()->actingAs(superadmin())->getJson('/docs/api.json')->assertOk()->json();
}

it('fuera de local solo la ve el superadmin', function () {
    $this->get('/docs/api')->assertForbidden();
    $this->getJson('/docs/api.json')->assertForbidden();

    $this->actingAs(User::factory()->create())->getJson('/docs/api.json')->assertForbidden();

    $this->actingAs(superadmin())->get('/docs/api')->assertOk()->assertSee('API de Condominios');
});

it('documenta todas las rutas de la API v1', function () {
    $paths = apiSpec()['paths'];

    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RouteObject $route) => str_starts_with($route->uri(), 'api/v1/'));

    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        $path = '/'.substr($route->uri(), strlen('api/v1/'));
        $method = strtolower(collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first());

        expect($paths)->toHaveKey($path)
            ->and($paths[$path])->toHaveKey($method);
    }
});

it('la base es /api/v1 con token Bearer y el login es público', function () {
    $spec = apiSpec();

    expect($spec['servers'][0]['url'])->toEndWith('/api/v1')
        ->and($spec['components']['securitySchemes'])->toContain(['type' => 'http', 'scheme' => 'bearer'])
        ->and($spec['paths']['/auth/login']['post']['security'])->toBe([])
        ->and($spec['paths']['/me']['get'])->not->toHaveKey('security');
});

it('pide X-Condominium-Id solo en las rutas de los módulos', function () {
    $headers = fn (array $operation) => collect($operation['parameters'] ?? [])->where('in', 'header')->pluck('name')->all();
    $paths = apiSpec()['paths'];

    expect($headers($paths['/units']['get']))->toBe(['X-Condominium-Id'])
        ->and($headers($paths['/me']['get']))->toBe([])
        ->and($headers($paths['/devices']['post']))->toBe([]);
});

it('los errores usan el formato de la API y no el de Laravel', function () {
    $spec = apiSpec();
    $error = $spec['components']['schemas']['ApiError'];

    expect($error['required'])->toBe(['error'])
        ->and(array_keys($error['properties']['error']['properties']))->toBe(['code', 'message', 'fields', 'request_id']);

    // Pares [estado, respuesta]: flatMap y merge renumeran las claves numéricas y se pierde el estado.
    $responses = collect($spec['paths'])
        ->flatMap(fn (array $operations) => collect($operations)->flatMap(fn (array $op) => collect($op['responses'])->map(fn (array $response, int|string $status) => [$status, $response])->values()))
        ->merge(collect($spec['components']['responses'] ?? [])->map(fn (array $response) => ['error', $response])->values());

    foreach ($responses as [$status, $response]) {
        if (isset($response['$ref']) || ($status !== 'error' && (int) $status < 400)) {
            continue;
        }

        expect($response['content']['application/json']['schema'])->toBe(['$ref' => '#/components/schemas/ApiError']);
    }

    expect($spec['paths']['/devices/{device}']['delete']['responses'])->toHaveKey('404')
        ->and($spec['paths']['/auth/login']['post']['responses'])->toHaveKey('403');
});

it('los recursos quedan tipados para generar el cliente de la app', function () {
    $schemas = apiSpec()['components']['schemas'];

    $membership = $schemas['MeResource']['properties']['memberships']['items'];

    expect($membership['properties']['condominium']['required'])->toContain('id', 'timezone', 'currency')
        ->and($membership['properties']['units']['items']['properties'])->toHaveKeys(['id', 'code', 'relation'])
        ->and($schemas['DeviceResource']['properties']['platform']['enum'])->toBe(['android', 'ios', 'web']);
});
