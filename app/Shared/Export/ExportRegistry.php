<?php

declare(strict_types=1);

namespace App\Shared\Export;

use App\Models\User;
use Closure;
use InvalidArgumentException;

/**
 * J1: las exportaciones que ofrece cada módulo. El provider del módulo registra un tipo con quién
 * lo puede pedir (la misma habilidad que su listado) y cómo armarlo desde los parámetros de la URL.
 * El job de la cola lo vuelve a armar con esos parámetros, así no se serializan consultas.
 *
 *     $registry->register('billing.payments',
 *         fn (User $user) => $user->can('viewAny', Payment::class),
 *         fn (array $params) => new PaymentList(Request::create('/', 'GET', $params)));
 */
final class ExportRegistry
{
    /** @var array<string, array{authorize: Closure(User): bool, make: Closure(array<string, mixed>): Exportable}> */
    private array $types = [];

    /**
     * @param  Closure(User): bool  $authorize
     * @param  Closure(array<string, mixed>): Exportable  $make
     */
    public function register(string $type, Closure $authorize, Closure $make): void
    {
        $this->types[$type] = ['authorize' => $authorize, 'make' => $make];
    }

    public function has(string $type): bool
    {
        return isset($this->types[$type]);
    }

    public function allows(string $type, User $user): bool
    {
        return $this->has($type) && ($this->types[$type]['authorize'])($user);
    }

    /** Si puede pedir alguna exportación (en el condominio activo). */
    public function allowsAny(User $user): bool
    {
        foreach ($this->types as $type) {
            if (($type['authorize'])($user)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function make(string $type, array $params): Exportable
    {
        if (! $this->has($type)) {
            throw new InvalidArgumentException("Exportación desconocida: {$type}");
        }

        return ($this->types[$type]['make'])($params);
    }
}
