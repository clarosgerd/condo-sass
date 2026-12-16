<?php

declare(strict_types=1);

namespace App\Shared\Tenancy;

use Illuminate\Database\Eloquent\Model;

/**
 * Trait para todo modelo de negocio con columna `condominium_id`.
 *
 * - Aplica CondominiumScope a todas las consultas.
 * - Al crear exige un condominio activo (falla cerrado, aunque el registro ya traiga un
 *   `condominium_id`): seeders, comandos y tests crean dentro de TenantContext::run().
 * - Asigna el condominio activo, y rechaza el guardado si el registro trae otro distinto.
 * - Al actualizar, rechaza cambiar `condominium_id`.
 *
 * `condominium_id` NO va en $fillable, para que una asignación masiva no pueda cambiarlo.
 */
trait BelongsToCondominium
{
    protected static function bootBelongsToCondominium(): void
    {
        static::addGlobalScope(new CondominiumScope);

        static::creating(function (Model $model): void {
            $active = app(TenantContext::class)->idOrFail();
            $current = $model->getAttribute('condominium_id');

            if ($current === null) {
                $model->setAttribute('condominium_id', $active);

                return;
            }

            if ((int) $current !== $active) {
                throw new TenantMismatchException($active, (int) $current);
            }
        });

        // Un registro no se muda de condominio.
        static::updating(function (Model $model): void {
            if ($model->isDirty('condominium_id')) {
                throw new TenantMismatchException((int) $model->getOriginal('condominium_id'), (int) $model->getAttribute('condominium_id'));
            }
        });
    }
}
