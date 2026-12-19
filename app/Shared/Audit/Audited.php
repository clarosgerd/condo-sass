<?php

declare(strict_types=1);

namespace App\Shared\Audit;

use App\Shared\Tenancy\TenantContext;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Registra alta, cambios y baja del modelo en la auditoría (C9): solo los campos asignables que
 * cambiaron, sin entradas vacías. El modelo dice cómo se llama en la auditoría (auditType) y qué
 * registro es (auditLabel); se guarda en la actividad, así se lee aunque el registro se borre.
 *
 * Para no registrar un campo asignable (un secreto, por ejemplo), el modelo define
 * `protected array $auditExcept = [...]`.
 */
trait Audited
{
    use LogsActivity;

    abstract public function auditType(): string;

    abstract public function auditLabel(): string;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logExcept(property_exists($this, 'auditExcept') ? $this->auditExcept : [])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('audit');
    }

    /** Condominio de la actividad: el del registro o, si no tiene, el activo. */
    public function auditCondominiumId(): ?int
    {
        $own = $this->getAttribute('condominium_id');

        return $own !== null ? (int) $own : app(TenantContext::class)->id();
    }
}
