<?php

declare(strict_types=1);

namespace App\Modules\Payments\Models\Concerns;

use App\Shared\Tenancy\CondominiumScope;
use App\Shared\Tenancy\TenantContext;
use App\Shared\Tenancy\TenantMismatchException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * V1: registros de un condominio o de la plataforma. Reemplaza a BelongsToCondominium, que no admite
 * los de la plataforma, y falla cerrado igual: una consulta común pide un condominio activo y nunca
 * trae los de la plataforma. Para esos hay que pedirlos con `platform()`.
 */
trait HasPaymentOwner
{
    protected static function bootHasPaymentOwner(): void
    {
        static::addGlobalScope(new CondominiumScope);

        static::creating(function (Model $model): void {
            $current = $model->getAttribute('condominium_id');

            if ($model->getAttribute('is_platform') === true) {
                if ($current !== null) {
                    throw new LogicException('Un registro de la plataforma no lleva condominio.');
                }

                return;
            }

            $active = app(TenantContext::class)->idOrFail();

            if ($current !== null && (int) $current !== $active) {
                throw new TenantMismatchException($active, (int) $current);
            }

            $model->setAttribute('condominium_id', $active);
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty(['condominium_id', 'is_platform'])) {
                throw new LogicException('Un registro de cobro no cambia de dueño.');
            }
        });
    }

    /**
     * Los de la plataforma.
     *
     * @return Builder<static>
     */
    public static function platform(): Builder
    {
        return static::query()->withoutGlobalScope(CondominiumScope::class)->where('is_platform', true);
    }

    /**
     * Los de cualquier dueño. Solo para procesar avisos y consultas, que llegan sin condominio activo.
     *
     * @return Builder<static>
     */
    public static function anyOwner(): Builder
    {
        return static::query()->withoutGlobalScope(CondominiumScope::class);
    }
}
