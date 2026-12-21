<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Database\Seeders;

use App\Modules\Reservations\Actions\SaveAmenity;
use App\Modules\Reservations\Models\Amenity;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * RS1: áreas de ejemplo en cada condominio, sin foto. Se puede correr de nuevo: si el área ya está, no
 * la toca.
 */
final class ReservationsDemoSeeder extends Seeder
{
    public function run(RunForEachCondominium $forEach, SaveAmenity $save): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Los datos de ejemplo no se cargan en producción.');
        }

        $forEach->handle(function () use ($save): void {
            foreach ($this->amenities() as $data) {
                if (! Amenity::query()->where('name', $data['name'])->exists()) {
                    $save->handle(null, $data);
                }
            }
        });
    }

    /**
     * @return list<array{name: string, description: string|null, is_active: bool, days: list<int>, opens_at: string|null, closes_at: string|null, min_minutes: int, max_minutes: int, min_notice_hours: int, max_advance_days: int, monthly_limit: int|null, requires_approval: bool}>
     */
    private function amenities(): array
    {
        return [
            [
                'name' => 'Salón de eventos', 'description' => 'Para 40 personas, con cocina. Se entrega limpio hasta las 10 del día siguiente.',
                'is_active' => true, 'days' => [1, 2, 3, 4, 5, 6, 7], 'opens_at' => '10:00', 'closes_at' => '23:00',
                'min_minutes' => 120, 'max_minutes' => 480, 'min_notice_hours' => 48, 'max_advance_days' => 90,
                'monthly_limit' => 2, 'requires_approval' => true,
            ],
            [
                'name' => 'Parrillero', 'description' => 'Dos parrillas y mesas para 12.',
                'is_active' => true, 'days' => [5, 6, 7], 'opens_at' => '11:00', 'closes_at' => '22:00',
                'min_minutes' => 120, 'max_minutes' => 300, 'min_notice_hours' => 24, 'max_advance_days' => 30,
                'monthly_limit' => 4, 'requires_approval' => false,
            ],
            [
                'name' => 'Cancha de fútbol', 'description' => null,
                'is_active' => true, 'days' => [1, 2, 3, 4, 5, 6, 7], 'opens_at' => '07:00', 'closes_at' => '21:00',
                'min_minutes' => 60, 'max_minutes' => 120, 'min_notice_hours' => 0, 'max_advance_days' => 14,
                'monthly_limit' => null, 'requires_approval' => false,
            ],
        ];
    }
}
