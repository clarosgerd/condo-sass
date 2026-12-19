<?php

declare(strict_types=1);

namespace App\Shared\Navigation;

use Closure;

/**
 * Un ítem del menú: apunta a una ruta con nombre. Se muestra solo si esa ruta dejaría entrar al
 * usuario (ver Navigation).
 */
final readonly class NavigationItem
{
    /**
     * @param  string|Closure(): string  $title  un Closure si depende del condominio (p. ej. "Departamentos")
     * @param  string  $icon  nombre del ícono en el frente (resources/js/lib/nav-icons.ts)
     */
    public function __construct(
        public string $section,
        public string|Closure $title,
        public string $route,
        public string $icon,
        public int $order = 100,
    ) {}

    public function title(): string
    {
        return is_string($this->title) ? $this->title : ($this->title)();
    }
}
