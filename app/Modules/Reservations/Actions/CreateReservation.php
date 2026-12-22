<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Actions;

use App\Modules\Reservations\Enums\ReservationStatus;
use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Reservations\Support\ReservationNotices;
use App\Modules\Reservations\Support\ReservationRules;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * RS2 (RES-03): reserva un área para una vivienda. La de la administración queda aprobada; la de un
 * residente (RS4) queda pendiente si el área requiere aprobación, y entonces se le avisa a la
 * administración. RP1: en un área que se cobra, lo que se aprobaría queda esperando pago, con los montos
 * del área copiados en la reserva. La administración puede reservar sin cobro (una asamblea): queda
 * aprobada, con los montos en 0.
 *
 * Bloquea la fila del área mientras cuenta y guarda, así dos pedidos a la vez no pasan juntos el límite
 * mensual. Si igual se pisan con otra reserva, la restricción de la base lo rechaza y se responde con el
 * mismo mensaje.
 */
final class CreateReservation
{
    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly ReservationNotices $notices,
    ) {}

    public function handle(
        Amenity $amenity,
        int $unitId,
        CarbonImmutable $start,
        CarbonImmutable $end,
        ?string $note,
        ?int $requestedBy,
        bool $byAdministration,
        bool $noCharge = false,
    ): Reservation {
        $timezone = $this->condominium->handle()['timezone'];

        try {
            $reservation = DB::transaction(function () use ($amenity, $unitId, $start, $end, $note, $requestedBy, $byAdministration, $noCharge, $timezone): Reservation {
                $locked = Amenity::query()->whereKey($amenity->id)->lockForUpdate()->firstOrFail();
                $violations = ReservationRules::violations($locked, $start, $end, $unitId, $timezone, $byAdministration);

                if ($violations !== []) {
                    throw ValidationException::withMessages($violations);
                }

                $approved = $byAdministration || ! $locked->requires_approval;
                $free = $byAdministration && $noCharge;
                $status = match (true) {
                    ! $approved => ReservationStatus::Pending,
                    $locked->charges() && ! $free => ReservationStatus::AwaitingPayment,
                    default => ReservationStatus::Approved,
                };

                return Reservation::query()->create([
                    'amenity_id' => $locked->id,
                    'unit_id' => $unitId,
                    'starts_at' => $start->utc(),
                    'ends_at' => $end->utc(),
                    'status' => $status,
                    'note' => $note,
                    'requested_by' => $requestedBy,
                    'decided_by' => $byAdministration ? $requestedBy : null,
                    'decided_at' => $approved ? now() : null,
                    'by_administration' => $byAdministration,
                    'price' => $free ? 0 : $locked->price,
                    'booking_amount' => $free ? 0 : $locked->booking_amount,
                    'deposit' => $free ? 0 : $locked->deposit,
                    'balance_due_days' => $free ? 0 : $locked->balance_due_days,
                    'refund_notice_days' => $free ? 0 : $locked->refund_notice_days,
                    'no_charge' => $free && $locked->charges(),
                ])->setRelation('amenity', $locked);
            });
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23P01') {
                throw ValidationException::withMessages(['starts_at' => __(ReservationRules::TAKEN)]);
            }

            throw $exception;
        }

        match ($reservation->status) {
            ReservationStatus::Pending => $this->notices->requested($reservation),
            ReservationStatus::AwaitingPayment => $this->notices->awaitingPayment($reservation),
            default => null,
        };

        return $reservation;
    }
}
