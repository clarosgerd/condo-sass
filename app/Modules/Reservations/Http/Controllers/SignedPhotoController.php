<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Support\AmenityPhotos;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * RS5: la foto de un área para la app, por URL firmada. La API la da después de verificar el permiso;
 * la firma, que vence a los pocos minutos, es la autorización (igual que los adjuntos de tareas).
 */
final class SignedPhotoController extends Controller
{
    public const int MINUTES = 10;

    public static function url(Amenity $amenity): ?string
    {
        return $amenity->photo_path === null ? null : URL::temporarySignedRoute('condominium.reservations.signed.photo', now()->addMinutes(self::MINUTES), [
            'condominium' => $amenity->condominium_id, 'amenity' => $amenity->id, 'v' => $amenity->updated_at?->getTimestamp(),
        ]);
    }

    public function photo(int $condominium, int $amenity, TenantContext $tenant): StreamedResponse
    {
        return $tenant->run($condominium, fn (): StreamedResponse => AmenityPhotos::stream(Amenity::query()->findOrFail($amenity)));
    }
}
