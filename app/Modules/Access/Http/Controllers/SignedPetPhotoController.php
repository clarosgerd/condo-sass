<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Models\UnitPet;
use App\Modules\Access\Support\PrivatePhotos;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PV1 (ACC-20): la foto de una mascota para la app, por URL firmada. La API la da después de
 * verificar el permiso; la firma, que vence a los pocos minutos, es la autorización.
 */
final class SignedPetPhotoController extends Controller
{
    public const int MINUTES = 10;

    public static function url(UnitPet $pet): ?string
    {
        return $pet->photo_path === null ? null : URL::temporarySignedRoute('condominium.household.signed.photo', now()->addMinutes(self::MINUTES), [
            'condominium' => $pet->condominium_id, 'pet' => $pet->id, 'v' => $pet->updated_at?->getTimestamp(),
        ]);
    }

    public function photo(int $condominium, int $pet, TenantContext $tenant): StreamedResponse
    {
        return $tenant->run($condominium, fn (): StreamedResponse => PrivatePhotos::stream(UnitPet::query()->findOrFail($pet)->photo_path));
    }
}
