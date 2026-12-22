<?php

declare(strict_types=1);

namespace App\Modules\Payments\Contracts;

use App\Modules\Payments\Exceptions\ProviderUnavailable;
use App\Modules\Payments\Models\PaymentAccount;
use App\Modules\Payments\Models\PaymentIntent;
use App\Modules\Payments\Support\CreatedQr;
use App\Modules\Payments\Support\RemoteStatus;

/**
 * V1: lo que tiene que saber hacer un servicio de cobro por QR. Siempre recibe la cuenta: no hay una
 * por defecto.
 */
interface PaymentProvider
{
    /**
     * Genera el QR de un cobro, con el monto fijo.
     *
     * @throws ProviderUnavailable
     */
    public function create(PaymentAccount $account, PaymentIntent $intent): CreatedQr;

    /**
     * En qué está el cobro. Es lo único que confirma un pago; el aviso solo dice que hay que mirar.
     *
     * @throws ProviderUnavailable
     */
    public function status(PaymentAccount $account, PaymentIntent $intent): RemoteStatus;

    /**
     * Deja el QR sin efecto.
     *
     * @throws ProviderUnavailable
     */
    public function cancel(PaymentAccount $account, PaymentIntent $intent): void;

    /**
     * La referencia del cobro que trae un aviso.
     *
     * @param  array<array-key, mixed>  $body
     */
    public function referenceFrom(array $body): ?string;

    /** Si las credenciales de un aviso son las de la cuenta. */
    public function authenticates(PaymentAccount $account, ?string $user, ?string $password): bool;

    /**
     * Lo que espera como respuesta a un aviso recibido.
     *
     * @return array<string, string>
     */
    public function acknowledgement(): array;
}
