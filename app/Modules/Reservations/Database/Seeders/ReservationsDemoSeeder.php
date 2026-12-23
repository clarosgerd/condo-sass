<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Database\Seeders;

use App\Modules\Reservations\Actions\CreateAmenityBlock;
use App\Modules\Reservations\Actions\CreateReservation;
use App\Modules\Reservations\Actions\SaveAmenity;
use App\Modules\Reservations\Enums\ReservationStatus;
use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Models\AmenityBlock;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * RS1 y RS2: áreas de ejemplo en cada condominio, sin foto, con algunas reservas de la semana que viene y
 * un bloqueo. RS4: un pedido de residente para el salón, que espera aprobación. RP1: el salón y el
 * parrillero se cobran; las reservas de la administración en ellos quedan esperando pago. Se puede correr
 * de nuevo: si el área ya está, no la toca (salvo ponerle precio a una de la demo que sigue gratis);
 * reservas y bloqueo se cargan solo si el condominio no tiene ninguna.
 */
final class ReservationsDemoSeeder extends Seeder
{
    public function run(RunForEachCondominium $forEach, SaveAmenity $save, CreateReservation $reserve, CreateAmenityBlock $block, ListBillableUnits $units, DescribeActiveCondominium $condominium): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Los datos de ejemplo no se cargan en producción.');
        }

        $forEach->handle(function () use ($save, $reserve, $block, $units, $condominium): void {
            foreach ($this->amenities() as $data) {
                $existing = Amenity::query()->where('name', $data['name'])->first();

                if ($existing === null) {
                    $save->handle(null, $data);
                } elseif ($existing->price === 0 && $existing->deposit === 0 && ($data['price'] > 0 || $data['deposit'] > 0)) {
                    // RP1: las áreas de demo cargadas antes de los precios.
                    $existing->fill(array_intersect_key($data, array_flip(['price', 'booking_amount', 'deposit', 'balance_due_days', 'refund_notice_days'])))->save();
                }
            }

            // RP2: las reservas pagas generan cargos: solo viviendas que los reciben.
            $unitIds = array_column($units->handle(), 'id');

            if (count($unitIds) < 2 || Reservation::query()->exists() || AmenityBlock::query()->exists()) {
                return;
            }

            // El sábado que viene, en la hora del condominio: dos reservas y el salón bloqueado el domingo.
            $saturday = CarbonImmutable::now($condominium->handle()['timezone'])->next(CarbonImmutable::SATURDAY);
            $salon = Amenity::query()->where('name', 'Salón de eventos')->sole();
            $grill = Amenity::query()->where('name', 'Parrillero')->sole();
            $reserve->handle($salon, $unitIds[0], $saturday->setTime(18, 0), $saturday->setTime(23, 0), __('Cumpleaños'), null, true);
            $reserve->handle($grill, $unitIds[1], $saturday->setTime(12, 0), $saturday->setTime(16, 0), null, null, true);
            $block->handle($salon, $saturday->addDay()->startOfDay(), $saturday->addDays(2)->startOfDay(), __('Mantenimiento del piso'), null);

            // Directo, sin CreateReservation: la demo no manda avisos a la administración.
            Reservation::query()->create([
                'amenity_id' => $salon->id,
                'unit_id' => $unitIds[1],
                'starts_at' => $saturday->addWeek()->setTime(19, 0)->utc(),
                'ends_at' => $saturday->addWeek()->setTime(23, 0)->utc(),
                'status' => ReservationStatus::Pending,
                'note' => __('Aniversario, 25 invitados'),
                'by_administration' => false,
                'price' => $salon->price,
                'booking_amount' => $salon->booking_amount,
                'deposit' => $salon->deposit,
                'balance_due_days' => $salon->balance_due_days,
                'refund_notice_days' => $salon->refund_notice_days,
            ]);

            // RE5: uso pasado para el reporte, sin cargos: la cancha, que es gratis y sin límite por mes (así no
            // le quita cupo a la demo del salón).
            $today = CarbonImmutable::now($condominium->handle()['timezone'])->startOfDay();
            $court = Amenity::query()->where('name', 'Cancha de fútbol')->sole();

            foreach ([3, 6, 10, 13, 17, 20] as $i => $daysAgo) {
                $from = $today->subDays($daysAgo)->setTime(18, 0);
                Reservation::query()->create([
                    'amenity_id' => $court->id, 'unit_id' => $unitIds[$i % 2], 'status' => ReservationStatus::Approved,
                    'starts_at' => $from->utc(), 'ends_at' => $from->addHours($i % 3 === 0 ? 2 : 1)->utc(), 'decided_at' => $from->utc(),
                ]);
            }
        });
    }

    /**
     * @return list<array{name: string, description: string|null, is_active: bool, days: list<int>, opens_at: string|null, closes_at: string|null, min_minutes: int, max_minutes: int, min_notice_hours: int, max_advance_days: int, monthly_limit: int|null, requires_approval: bool, price: int, booking_amount: int, deposit: int, balance_due_days: int, refund_notice_days: int}>
     */
    private function amenities(): array
    {
        return [
            [
                'name' => 'Salón de eventos', 'description' => 'Para 40 personas, con cocina. Se entrega limpio hasta las 10 del día siguiente.',
                'is_active' => true, 'days' => [1, 2, 3, 4, 5, 6, 7], 'opens_at' => '10:00', 'closes_at' => '23:00',
                'min_minutes' => 120, 'max_minutes' => 480, 'min_notice_hours' => 48, 'max_advance_days' => 90,
                'monthly_limit' => 2, 'requires_approval' => true,
                'price' => 50000, 'booking_amount' => 20000, 'deposit' => 30000, 'balance_due_days' => 3, 'refund_notice_days' => 7,
            ],
            [
                'name' => 'Parrillero', 'description' => 'Dos parrillas y mesas para 12.',
                'is_active' => true, 'days' => [5, 6, 7], 'opens_at' => '11:00', 'closes_at' => '22:00',
                'min_minutes' => 120, 'max_minutes' => 300, 'min_notice_hours' => 24, 'max_advance_days' => 30,
                'monthly_limit' => 4, 'requires_approval' => false,
                'price' => 10000, 'booking_amount' => 10000, 'deposit' => 10000, 'balance_due_days' => 1, 'refund_notice_days' => 2,
            ],
            [
                'name' => 'Cancha de fútbol', 'description' => null,
                'is_active' => true, 'days' => [1, 2, 3, 4, 5, 6, 7], 'opens_at' => '07:00', 'closes_at' => '21:00',
                'min_minutes' => 60, 'max_minutes' => 120, 'min_notice_hours' => 0, 'max_advance_days' => 14,
                'monthly_limit' => null, 'requires_approval' => false,
                'price' => 0, 'booking_amount' => 0, 'deposit' => 0, 'balance_due_days' => 0, 'refund_notice_days' => 0,
            ],
        ];
    }
}
