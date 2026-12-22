<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Support;

use App\Models\User;
use App\Modules\Reservations\Enums\DepositOutcome;
use App\Modules\Reservations\Enums\ReservationStatus;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Reservations\Notifications\ReservationNotice;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListMembersWithPermission;
use App\Modules\Tenancy\Authorization\Permission;
use App\Shared\Money\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * @internal RS4 (RES-04, RES-05): a quién se le avisa y con qué palabras. Nadie recibe aviso de lo que
 * hizo él mismo, ni quien ya dejó el condominio. A la administración se le dice la vivienda, no quién
 * pidió. RP1: avisos de las reservas que esperan pago.
 */
final class ReservationNotices
{
    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly DescribeUnits $units,
        private readonly ListMembersWithPermission $members,
    ) {}

    /** A la administración: un residente pidió un horario que espera aprobación. */
    public function requested(Reservation $reservation): void
    {
        $this->send($this->managers(), $reservation->requested_by, __('pedido de reserva'), [
            __(':unit pidió :when.', ['unit' => $this->unit($reservation), 'when' => $this->when($reservation)]),
            $reservation->note === null ? null : __('Nota: «:note»', ['note' => mb_strimwidth($reservation->note, 0, 300, '…')]),
            __('El horario queda tomado hasta que lo apruebes o lo rechaces.'),
        ], __('Ver los pedidos'), route('condominium.reservations.index', ['status' => ReservationStatus::Pending->value]));
    }

    /** A quien la pidió: la aprobaron (RP1: quizá falta pagar) o la rechazaron. */
    public function decided(Reservation $reservation, ?int $actorId): void
    {
        $approved = $reservation->status !== ReservationStatus::Rejected;

        $this->send($this->requester($reservation), $actorId, $approved ? __('aprobaron tu reserva') : __('no aprobaron tu reserva'), [
            __('La administración :verb :when.', ['verb' => $approved ? __('aprobó') : __('rechazó'), 'when' => $this->when($reservation)]),
            $reservation->status === ReservationStatus::AwaitingPayment ? $this->toPay($reservation) : null,
            $reservation->decision_note === null ? null : __('Motivo: :reason', ['reason' => $reservation->decision_note]),
        ], __('Ver mis reservas'), route('condominium.my-reservations.index'));
    }

    /** RP1, a la administración: un residente reservó un área que se cobra y falta el pago. */
    public function awaitingPayment(Reservation $reservation): void
    {
        if ($reservation->by_administration) {
            return;
        }

        $this->send($this->managers(), $reservation->requested_by, __('reserva esperando pago'), [
            __(':unit reservó :when.', ['unit' => $this->unit($reservation), 'when' => $this->when($reservation)]),
            __('Para confirmarla falta el pago de :amount.', ['amount' => Money::format($reservation->amountToConfirm())]),
            __('El horario queda tomado hasta que confirmes el pago o la canceles.'),
        ], __('Ver las que esperan pago'), route('condominium.reservations.index', ['status' => ReservationStatus::AwaitingPayment->value]));
    }

    /** RP1, a quien la pidió: la administración recibió el pago y la reserva quedó confirmada. */
    public function paymentConfirmed(Reservation $reservation, ?int $actorId): void
    {
        if ($reservation->by_administration) {
            return;
        }

        $this->send($this->requester($reservation), $actorId, __('confirmaron tu reserva'), [
            __('La administración recibió el pago de :when.', ['when' => $this->when($reservation)]),
            __('La reserva está confirmada.'),
        ], __('Ver mis reservas'), route('condominium.my-reservations.index'));
    }

    /**
     * RES-09: el día antes del uso, a quien la pidió, con lo que falta pagar. Si todavía espera el pago,
     * también a la administración.
     */
    public function reminder(Reservation $reservation, int $unpaid): void
    {
        $awaiting = $reservation->status === ReservationStatus::AwaitingPayment;
        $this->send($this->requester($reservation), null, __('mañana tenés una reserva'), [
            __('Te recordamos: :when.', ['when' => $this->when($reservation)]),
            $unpaid > 0 ? ($awaiting
                ? __('Todavía falta pagar :amount para confirmarla.', ['amount' => Money::format($unpaid)])
                : __('Falta pagar :amount del saldo y la garantía.', ['amount' => Money::format($unpaid)])) : null,
        ], __('Ver mis reservas'), route('condominium.my-reservations.index'));

        if ($awaiting) {
            $this->send($this->managers(), null, __('una reserva de mañana sigue esperando pago'), [
                __(':unit tiene :when.', ['unit' => $this->unit($reservation), 'when' => $this->when($reservation)]),
                __('No vence sola: si no pagan, podés cancelarla.'),
            ], __('Ver las reservas'), route('condominium.reservations.index', ['status' => 'awaiting_payment']));
        }
    }

    /** RES-09: el saldo o la garantía de la reserva vencen pronto y no están pagados. */
    public function paymentDue(Reservation $reservation, int $unpaid, \DateTimeInterface $dueDate): void
    {
        $this->send($this->requester($reservation), null, __('vence el pago de tu reserva'), [
            __('Reserva de :when.', ['when' => $this->when($reservation)]),
            __('El :date vence el saldo y la garantía: faltan :amount.', ['date' => $dueDate->format('d/m/Y'), 'amount' => Money::format($unpaid)]),
        ], __('Ir a Mis pagos'), route('condominium.billing.my-payments.index'));
    }

    /** RP4: la administración cerró la garantía: se la devuelve o la retuvo, con el motivo. */
    public function depositClosed(Reservation $reservation, ?int $actorId, int $amount): void
    {
        if ($reservation->by_administration) {
            return;
        }

        $kept = $reservation->deposit_outcome === DepositOutcome::Kept;
        $this->send($this->requester($reservation), $actorId, $kept ? __('retuvieron la garantía de tu reserva') : __('te devuelven la garantía'), [
            __('Reserva de :when.', ['when' => $this->when($reservation)]),
            $kept
                ? __('La administración retuvo la garantía de :amount.', ['amount' => Money::format($amount)])
                : ($amount > 0 ? __('Te devolvemos la garantía de :amount.', ['amount' => Money::format($amount)]) : __('La garantía quedó cerrada; no había nada pagado.')),
            $kept && $reservation->deposit_note !== null ? __('Motivo: :reason', ['reason' => $reservation->deposit_note]) : null,
        ], __('Ver mis reservas'), route('condominium.my-reservations.index'));
    }

    /** RP1: "Para confirmarla falta pagar Bs. 200,00. Te avisamos cuando la administración lo reciba." */
    private function toPay(Reservation $reservation): string
    {
        return __('Para confirmarla falta pagar :amount. Te avisamos cuando la administración lo reciba.', ['amount' => Money::format($reservation->amountToConfirm())]);
    }

    /**
     * Una cancelación de lo que pidió un residente: si la cancela él, a la administración; si la
     * cancela la administración, a él. Lo que reservó la administración no avisa a nadie.
     */
    public function cancelled(Reservation $reservation, ?int $actorId): void
    {
        if ($reservation->by_administration) {
            return;
        }

        if ($actorId !== null && $actorId === $reservation->requested_by) {
            $refund = $reservation->refunded_amount > 0;
            $this->send($this->managers(), $actorId, __('cancelaron una reserva'), [
                __(':unit canceló :when.', ['unit' => $this->unit($reservation), 'when' => $this->when($reservation)]),
                __('El horario quedó libre.'),
                $refund ? __('Quedaron :amount a favor de :unit para devolver: registrá el reintegro desde su abono.', ['amount' => Money::format($reservation->refunded_amount), 'unit' => $this->unit($reservation)]) : null,
                $reservation->kept_amount > 0 ? __('Lo pagado de la reserva (:amount) queda para el condominio: canceló con menos de :days días de anticipación.', ['amount' => Money::format($reservation->kept_amount), 'days' => $reservation->refund_notice_days]) : null,
            ], $refund ? __('Ver sus abonos') : __('Ver las reservas'), $refund
                ? route('condominium.billing.payments.index', ['unit' => $reservation->unit_id])
                : route('condominium.reservations.index'));

            return;
        }

        $this->send($this->requester($reservation), $actorId, __('cancelaron tu reserva'), [
            __('La administración canceló :when.', ['when' => $this->when($reservation)]),
            $reservation->decision_note === null ? null : __('Motivo: :reason', ['reason' => $reservation->decision_note]),
            $reservation->refunded_amount > 0 ? __('Te devolvemos :amount.', ['amount' => Money::format($reservation->refunded_amount)]) : null,
        ], __('Ver mis reservas'), route('condominium.my-reservations.index'));
    }

    /** "el Salón de eventos el 26/12/2026, de 18:00 a 23:00", en la hora del condominio. */
    private function when(Reservation $reservation): string
    {
        $timezone = $this->condominium->handle()['timezone'];
        $start = $reservation->starts_at->toImmutable()->setTimezone($timezone);
        $end = $reservation->ends_at->toImmutable()->setTimezone($timezone);

        return __(':amenity el :date, de :start a :end', [
            'amenity' => $reservation->amenity->name,
            'date' => $start->format('d/m/Y'),
            'start' => $start->format('H:i'),
            'end' => $end->format('H:i') === '00:00' ? '24:00' : $end->format('H:i'),
        ]);
    }

    private function unit(Reservation $reservation): string
    {
        return $this->units->handle([$reservation->unit_id])[$reservation->unit_id]['code'] ?? __('Una vivienda');
    }

    /**
     * @param  Collection<int, User>  $recipients
     * @param  array<int, mixed>  $lines
     */
    private function send(Collection $recipients, ?int $actorId, string $title, array $lines, string $action, string $url): void
    {
        $recipients = $recipients->unique('id')->reject(fn (User $user): bool => $user->id === $actorId);

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new ReservationNotice($this->condominium->handle()['name'], $title, array_values(array_filter($lines, is_string(...))), $action, $url));
        }
    }

    /**
     * @return Collection<int, User>
     */
    private function managers(): Collection
    {
        return $this->members->handle(Permission::ReservationsManage)->get()->toBase();
    }

    /**
     * @return Collection<int, User>
     */
    private function requester(Reservation $reservation): Collection
    {
        return $reservation->requested_by === null ? collect() : $this->members->handle(Permission::ReservationsRequest)->whereKey($reservation->requested_by)->get()->toBase();
    }
}
