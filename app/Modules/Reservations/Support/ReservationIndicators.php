<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Support;

use App\Modules\Reservations\Models\Reservation;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Shared\Dashboard\Indicator;
use Carbon\CarbonImmutable;

/**
 * RE1 (REP-01): las reservas para el panel: las de hoy y lo que espera a la administración (pedidos,
 * pagos por confirmar y garantías por cerrar), con las mismas cuentas que los avisos de la lista.
 */
final class ReservationIndicators
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    /** @return list<Indicator> */
    public function handle(): array
    {
        $today = CarbonImmutable::now($this->condominium->handle()['timezone'])->startOfDay();
        $todayCount = Reservation::query()->holding()
            ->where('starts_at', '>=', $today->utc())->where('starts_at', '<', $today->addDay()->utc())->count();
        $pending = Reservation::awaitingDecision();
        $payment = Reservation::awaitingPayment();
        $deposits = Reservation::depositsToClose();
        $tone = fn (int $count): string => $count > 0 ? 'warning' : 'neutral';
        $list = fn (string $status): string => route('condominium.reservations.index', ['status' => $status]);

        return [
            new Indicator('reservations_today', 'today', __('Reservas de hoy'), $todayCount, 'count', null,
                route('condominium.reservations.index', ['status' => 'all', 'from' => $today->toDateString(), 'to' => $today->toDateString()]), order: 50),
            new Indicator('reservation_requests', 'pending', __('Pedidos de reserva'), $pending, 'count', null, $list('pending'), $tone($pending), order: 80),
            new Indicator('reservations_awaiting_payment', 'pending', __('Reservas esperando pago'), $payment, 'count', null, $list('awaiting_payment'), $tone($payment), order: 85),
            new Indicator('deposits_to_close', 'pending', __('Garantías por cerrar'), $deposits, 'count', null, $list('deposit'), $tone($deposits), order: 90),
        ];
    }
}
