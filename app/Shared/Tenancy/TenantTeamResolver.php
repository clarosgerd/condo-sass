<?php

declare(strict_types=1);

namespace App\Shared\Tenancy;

use Illuminate\Database\Eloquent\Model;
use LogicException;
use Spatie\Permission\Contracts\PermissionsTeamResolver;

/**
 * El "team" de spatie/laravel-permission es el condominio activo de TenantContext: una sola fuente
 * de verdad, así la web, los jobs y los comandos ven los mismos roles sin sincronizar nada.
 *
 * Cambiar el team por fuera de TenantContext no se permite: se usa TenantContext::run().
 */
final class TenantTeamResolver implements PermissionsTeamResolver
{
    public function getPermissionsTeamId(): ?int
    {
        return app(TenantContext::class)->id();
    }

    public function setPermissionsTeamId(int|string|Model|null $id): void
    {
        $id = $id instanceof Model ? $id->getKey() : $id;

        if ($id !== null && (int) $id === app(TenantContext::class)->id()) {
            return;
        }

        if ($id === null && ! app(TenantContext::class)->has()) {
            return;
        }

        throw new LogicException(__('El condominio de los permisos sale de TenantContext: usá TenantContext::run().'));
    }
}
