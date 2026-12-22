<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Actions;

use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Models\Charge;
use App\Modules\Reservations\Enums\ReservationStatus;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Reservations\Support\ReservationNotices;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * RES-09: los recordatorios de reservas del condominio activo, una vez por reserva. Corre cada mañana.
 *
 * - Uso: a quien la pidió, las aprobadas y las que esperan pago que se usan mañana, con lo que falta pagar
 *   (saldo y garantía; o lo de confirmar, si espera pago).
 *   Si mañana se usa una que sigue esperando pago, también a la administración (no vence sola).
 * - Pago: a quien la pidió, el saldo y la garantía sin pagar que vencen hoy o mañana, mientras falte para
 *   el uso. Si ese día ya salió el recordatorio del uso (que dice lo que falta), no se repite.
 *
 * Lo que reservó la administración no avisa a nadie.
 */
final class SendReservationReminders
{
    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly ReservationNotices $notices,
    ) {}

    /** @return array{use: int, payment: int} cuántos recordatorios de cada tipo */
    public function handle(): array
    {
        $timezone = $this->condominium->handle()['timezone'];
        $tomorrow = CarbonImmutable::now($timezone)->startOfDay()->addDay();
        $base = fn () => Reservation::query()->with(['amenity:id,name', 'bookingCharge', 'balanceCharge', 'depositCharge'])
            ->where('by_administration', false)->whereNotNull('requested_by')->orderBy('starts_at')->orderBy('id');

        /** @var Collection<int, Reservation> $use */
        $use = $base()->whereIn('status', [ReservationStatus::Approved, ReservationStatus::AwaitingPayment])
            ->whereNull('reminded_at')
            ->where('starts_at', '>=', $tomorrow->utc())->where('starts_at', '<', $tomorrow->addDay()->utc())
            ->get();

        foreach ($use as $reservation) {
            $reservation->forceFill(['reminded_at' => now(), 'payment_reminded_at' => $reservation->payment_reminded_at ?? now()])->saveQuietly();
            $this->notices->reminder($reservation, $reservation->status === ReservationStatus::AwaitingPayment
                ? $this->unpaid([$reservation->bookingCharge])
                : $this->unpaid([$reservation->balanceCharge, $reservation->depositCharge]));
        }

        /** @var Collection<int, Reservation> $payment */
        $payment = $base()->where('status', ReservationStatus::Approved)
            ->whereNull('payment_reminded_at')->where('starts_at', '>', now())
            ->where(fn ($query) => $query
                ->whereHas('balanceCharge', fn ($charge) => $this->dueSoon($charge, $tomorrow))
                ->orWhereHas('depositCharge', fn ($charge) => $this->dueSoon($charge, $tomorrow)))
            ->get();

        $paymentCount = 0;

        foreach ($payment as $reservation) {
            $reservation->forceFill(['payment_reminded_at' => now()])->saveQuietly();
            $dates = array_map(fn (Charge $charge) => $charge->due_date, array_filter([$reservation->balanceCharge, $reservation->depositCharge], fn (?Charge $charge): bool => $charge !== null && $this->open($charge)));

            // La consulta ya pidió un cargo abierto; si se pagó entre tanto, no hay nada que recordar.
            if ($dates !== []) {
                $this->notices->paymentDue($reservation, $this->unpaid([$reservation->balanceCharge, $reservation->depositCharge]), min($dates));
                $paymentCount++;
            }
        }

        return ['use' => $use->count(), 'payment' => $paymentCount];
    }

    /**
     * @param  Builder<Charge>  $charge
     */
    private function dueSoon($charge, CarbonImmutable $tomorrow): void
    {
        $charge->whereIn('status', [ChargeStatus::Pending, ChargeStatus::Partial])->where('due_date', '<=', $tomorrow->toDateString());
    }

    private function open(Charge $charge): bool
    {
        return in_array($charge->status, [ChargeStatus::Pending, ChargeStatus::Partial], true);
    }

    /**
     * Lo que falta pagar de esos cargos, en centavos (la garantía puede ser también la que confirma: cuenta una vez).
     *
     * @param  list<Charge|null>  $charges
     */
    private function unpaid(array $charges): int
    {
        $charges = array_filter($charges, fn (?Charge $charge): bool => $charge !== null && $this->open($charge));
        $unique = [];

        foreach ($charges as $charge) {
            $unique[$charge->id] = $charge->amount - $charge->paid_amount;
        }

        return array_sum($unique);
    }
}
