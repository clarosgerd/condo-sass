<?php

declare(strict_types=1);

namespace App\Modules\Payments\Support;

use App\Modules\Payments\Models\PaymentIntent;
use Closure;
use InvalidArgumentException;

/**
 * W1: qué se paga con cada cobro, en palabras del módulo que lo pidió. Lo registra su provider por
 * `purpose`; así la pantalla del QR es una sola y Payments no sabe de expensas ni de planes.
 */
final class PaymentPurposes
{
    /** @var array<string, Closure(int, array<string, mixed>): array{title: string, back_url: string, payment_id: int|null, receipt_url: string|null}> */
    private array $purposes = [];

    /**
     * @param  Closure(int, array<string, mixed>): array{title: string, back_url: string, payment_id: int|null, receipt_url: string|null}  $describe  recibe el id del cobro y su `subject`
     */
    public function register(string $purpose, Closure $describe): void
    {
        $this->purposes[$purpose] = $describe;
    }

    /**
     * @return array{title: string, back_url: string, payment_id: int|null, receipt_url: string|null}
     */
    public function describe(PaymentIntent $intent): array
    {
        $describe = $this->purposes[$intent->purpose] ?? throw new InvalidArgumentException("Cobro desconocido: {$intent->purpose}");

        return $describe($intent->id, $intent->subject);
    }
}
