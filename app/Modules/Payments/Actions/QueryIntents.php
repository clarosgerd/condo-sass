<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Models\PaymentIntent;
use Illuminate\Database\Eloquent\Builder;

/**
 * W2: los cobros del condominio activo o, con `platform`, los de la plataforma, para un fin, para el listado del módulo que los pidió.
 */
final class QueryIntents
{
    /**
     * @return Builder<PaymentIntent>
     */
    public function handle(string $purpose, bool $platform = false): Builder
    {
        return ($platform ? PaymentIntent::platform() : PaymentIntent::query())->where('purpose', $purpose);
    }
}
