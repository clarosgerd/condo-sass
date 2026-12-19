<?php

declare(strict_types=1);

namespace App\Shared\Navigation;

use App\Shared\Tenancy\TenantContext;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * D1: menú lateral. Cada módulo registra sus secciones e ítems en su provider; acá se arma el menú
 * de un usuario.
 *
 * La visibilidad sale de la ruta de cada ítem, no de una lista aparte: si la ruta pide condominio
 * activo (`condominium`) y no lo hay, o si su `can:` no le da permiso, el ítem no aparece. Así el
 * menú no ofrece pantallas que respondan 403.
 */
final class Navigation
{
    /** @var array<string, array{label: string|Closure(): ?string, order: int}> */
    private array $sections = [];

    /** @var list<NavigationItem> */
    private array $items = [];

    public function __construct(private readonly Router $router) {}

    /**
     * @param  string|Closure(): ?string  $label  un Closure si depende del condominio; null oculta el título
     */
    public function section(string $key, string|Closure $label, int $order = 100): void
    {
        $this->sections[$key] = ['label' => $label, 'order' => $order];
    }

    public function add(NavigationItem $item): void
    {
        $this->items[] = $item;
    }

    /**
     * @return list<array{key: string, label: string|null, items: list<array{title: string, href: string, icon: string}>}>
     */
    public function for(Authenticatable $user): array
    {
        $result = [];

        foreach ($this->sortedSections() as $key => $section) {
            $items = array_values(array_filter(
                $this->items,
                fn (NavigationItem $item) => $item->section === $key && $this->visible($item, $user),
            ));

            if ($items === []) {
                continue;
            }

            usort($items, fn (NavigationItem $a, NavigationItem $b) => $a->order <=> $b->order);
            $label = $section['label'];

            $result[] = [
                'key' => $key,
                'label' => is_string($label) ? $label : $label(),
                'items' => array_map(fn (NavigationItem $item) => [
                    'title' => $item->title(),
                    'href' => route($item->route, absolute: false),
                    'icon' => $item->icon,
                ], $items),
            ];
        }

        return $result;
    }

    /**
     * @return array<string, array{label: string|Closure(): ?string, order: int}>
     */
    private function sortedSections(): array
    {
        $sections = $this->sections;
        uasort($sections, fn (array $a, array $b) => $a['order'] <=> $b['order']);

        return $sections;
    }

    private function visible(NavigationItem $item, Authenticatable $user): bool
    {
        $route = $this->router->getRoutes()->getByName($item->route);

        if (! $route instanceof Route) {
            return false;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }

            if ($middleware === 'condominium' && ! app(TenantContext::class)->has()) {
                return false;
            }

            if (Str::startsWith($middleware, 'can:') && ! $this->allows($user, Str::after($middleware, 'can:'))) {
                return false;
            }
        }

        return true;
    }

    /**
     * `can:habilidad,Clase` como lo evalúa la ruta. Un argumento que no es una clase sería un
     * parámetro de la ruta (un registro): esas rutas no van en el menú.
     */
    private function allows(Authenticatable $user, string $definition): bool
    {
        [$ability, $arguments] = array_pad(explode(',', $definition, 2), 2, null);
        $arguments = $arguments === null ? [] : explode(',', $arguments);

        foreach ($arguments as $argument) {
            if (! class_exists($argument)) {
                return false;
            }
        }

        return Gate::forUser($user)->allows((string) $ability, $arguments);
    }
}
