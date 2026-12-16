<?php

declare(strict_types=1);

namespace App\Shared\Audit;

use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Actions\LogActivityAction as SpatieLogActivityAction;

/**
 * Completa cada actividad antes de guardarla: su condominio y, si el registro es Audited, cómo se
 * llama (tipo y nombre) en ese momento. Configurada en config/activitylog.php.
 */
class LogActivityAction extends SpatieLogActivityAction
{
    protected function beforeActivityLogged(Model $activity): void
    {
        parent::beforeActivityLogged($activity);

        $subject = $activity->getRelationValue('subject');
        $current = $activity->getAttribute('properties');
        $properties = $current instanceof Collection ? $current->all() : (is_array($current) ? $current : []);

        if ($subject instanceof Model && method_exists($subject, 'auditLabel') && method_exists($subject, 'auditType')) {
            $properties = [...$properties, 'type' => $subject->auditType(), 'label' => $subject->auditLabel()];
        }

        $condominiumId = $activity->getAttribute('condominium_id');

        if ($condominiumId === null) {
            $condominiumId = $subject instanceof Model && method_exists($subject, 'auditCondominiumId')
                ? $subject->auditCondominiumId()
                : app(TenantContext::class)->id();
        }

        $activity->setAttribute('condominium_id', $condominiumId);
        $activity->setAttribute('properties', $properties);
    }
}
