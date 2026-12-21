<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Actions;

use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Support\AmenityPhotos;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use SplFileInfo;
use Throwable;

/**
 * RS1 (RES-01, RES-06): crea o edita un área con sus reglas. Con una foto nueva, la anterior se borra
 * después de guardar; si la fila no se guarda, la foto nueva se borra y la anterior queda.
 */
final class SaveAmenity
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * $extension es la de la foto ya validada (jpg, png, webp).
     *
     * @param  array{name: string, description: string|null, is_active: bool, days: list<int>, opens_at: string|null, closes_at: string|null, min_minutes: int, max_minutes: int, min_notice_hours: int, max_advance_days: int, monthly_limit: int|null, requires_approval: bool, price: int, booking_amount: int, deposit: int, balance_due_days: int, refund_notice_days: int}  $data
     */
    public function handle(?Amenity $amenity, array $data, ?SplFileInfo $photo = null, string $extension = 'jpg', bool $removePhoto = false): Amenity
    {
        $amenity ??= new Amenity;
        $previous = $amenity->photo_path;
        $stored = $photo === null ? null : AmenityPhotos::store($photo, $extension, $this->tenant->idOrFail());

        try {
            DB::transaction(function () use ($amenity, $data, $stored, $removePhoto): void {
                $amenity->fill($data);

                if ($stored !== null) {
                    $amenity->photo_path = $stored;
                } elseif ($removePhoto) {
                    $amenity->photo_path = null;
                }

                $amenity->save();
            });
        } catch (Throwable $exception) {
            AmenityPhotos::delete($stored);

            throw $exception;
        }

        if ($previous !== null && $previous !== $amenity->photo_path) {
            AmenityPhotos::delete($previous);
        }

        return $amenity;
    }
}
