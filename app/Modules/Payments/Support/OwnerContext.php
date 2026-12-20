<?php

declare(strict_types=1);

namespace App\Modules\Payments\Support;

use App\Modules\Payments\Models\PaymentIntent;
use App\Shared\Tenancy\TenantContext;
use Closure;

/**
 * V3: ejecuta un bloque en el contexto del dueño de un cobro: dentro de su condominio o, si es de la
 * plataforma, sin ninguno. Después restaura el que había.
 */
final class OwnerContext
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(PaymentIntent $intent, Closure $callback): mixed
    {
        if ($intent->condominium_id !== null) {
            return $this->tenant->run($intent->condominium_id, $callback);
        }

        $previous = $this->tenant->id();
        $this->tenant->forget();

        try {
            return $callback();
        } finally {
            if ($previous !== null) {
                $this->tenant->set($previous);
            }
        }
    }
}
