<?php

declare(strict_types=1);

namespace App\Modules\Community\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Community\Models\Document;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * I3: descarga de un documento para la app móvil por URL firmada, como los PDF de cobranza (I1). La
 * API la da después de verificar el permiso; la firma, que vence a los pocos minutos, es la
 * autorización de la descarga. El condominio va en la URL porque la ruta no pasa por su middleware.
 */
final class SignedDocumentController extends Controller
{
    public const int MINUTES = 10;

    /**
     * @return array{url: string, expires_at: string}
     */
    public static function url(Document $document): array
    {
        $expires = now()->addMinutes(self::MINUTES);

        return [
            'url' => URL::temporarySignedRoute('condominium.community.signed.document', $expires, ['condominium' => $document->condominium_id, 'document' => $document->id]),
            'expires_at' => $expires->toIso8601String(),
        ];
    }

    public function document(int $condominium, int $document, TenantContext $tenant): StreamedResponse
    {
        return $tenant->run($condominium, fn (): StreamedResponse => DocumentController::file(Document::query()->findOrFail($document)));
    }
}
