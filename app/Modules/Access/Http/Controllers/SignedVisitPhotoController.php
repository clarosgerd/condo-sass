<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Models\VisitPhoto;
use App\Modules\Access\Support\VisitPhotos;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FV1 (ACC-16): la foto de una visita para la app del guardia, por URL firmada. La API la da después
 * de verificar el permiso; la firma, que vence a los pocos minutos, es la autorización.
 */
final class SignedVisitPhotoController extends Controller
{
    public const int MINUTES = 10;

    public static function url(VisitPhoto $photo): string
    {
        return URL::temporarySignedRoute('condominium.access.signed.photo', now()->addMinutes(self::MINUTES), [
            'condominium' => $photo->condominium_id, 'photo' => $photo->id,
        ]);
    }

    public function photo(int $condominium, int $photo, TenantContext $tenant): StreamedResponse
    {
        return $tenant->run($condominium, fn (): StreamedResponse => VisitPhotos::stream(VisitPhoto::query()->findOrFail($photo)));
    }
}
