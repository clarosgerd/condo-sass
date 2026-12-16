<?php

declare(strict_types=1);

namespace App\Shared\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Filtra toda consulta por el condominio activo.
 *
 * Falla cerrado: sin condominio activo lanza NoTenantContextException,
 * nunca devuelve "todas las filas".
 *
 * Para operaciones que cruzan condominios (superadmin, reportes de plataforma)
 * se usa de forma explícita ->withoutGlobalScopes() o
 * ->withoutGlobalScope(CondominiumScope::class), y debe quedar auditado.
 *
 * @implements Scope<Model>
 */
final class CondominiumScope implements Scope
{
    /**
     * @param  Builder<covariant Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $builder->where(
            $model->qualifyColumn('condominium_id'),
            app(TenantContext::class)->idOrFail()
        );
    }
}
