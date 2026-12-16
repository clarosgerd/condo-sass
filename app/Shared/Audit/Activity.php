<?php

declare(strict_types=1);

namespace App\Shared\Audit;

use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Models\Activity as SpatieActivity;

/**
 * Actividad auditada (C9). Lleva el condominio al que pertenece (nulo para la plataforma).
 *
 * No usa BelongsToCondominium a propósito: también se registra fuera de un condominio (superadmin,
 * comandos). Se lee siempre con inActiveCondominium(), que falla cerrado sin condominio activo.
 *
 * @property int|null $condominium_id
 */
class Activity extends SpatieActivity
{
    /**
     * @param  Builder<static>  $query
     */
    public function scopeInActiveCondominium(Builder $query): void
    {
        $query->where($this->qualifyColumn('condominium_id'), app(TenantContext::class)->idOrFail());
    }
}
