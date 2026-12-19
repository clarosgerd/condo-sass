<?php

declare(strict_types=1);

namespace App\Shared\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Base de todo job que toca datos de un condominio (TenantAwareJob en 02-arquitectura.md).
 *
 *     final class GenerateMonthlyCharges extends TenantAwareJob
 *     {
 *         public function handle(): void { ... }
 *     }
 *
 *     GenerateMonthlyCharges::dispatch()->forTenant($condominium->id);
 *
 * Corre con el middleware RunInTenant: sin forTenant() el job falla cerrado y no se ejecuta. Si
 * un job necesita más middleware, los suma a los del padre: [...parent::middleware(), new X].
 *
 * Ojo con SerializesModels: el modelo se restaura sin scopes, pero sus relaciones cargadas se
 * vuelven a cargar ANTES de que el middleware fije el condominio y fallan cerrado. Pasar ids, o
 * modelos sin relaciones cargadas, y cargar lo que haga falta dentro de handle().
 */
abstract class TenantAwareJob implements ShouldQueue
{
    use Queueable;

    public ?int $condominiumId = null;

    public function forTenant(int $condominiumId): static
    {
        $this->condominiumId = $condominiumId;

        return $this;
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new RunInTenant];
    }
}
