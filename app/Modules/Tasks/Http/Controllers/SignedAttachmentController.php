<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tasks\Models\TaskAttachment;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * T4: un archivo de una tarea o de una solicitud para la app, por URL firmada, como los documentos
 * (I3). La API la da después de verificar el permiso; la firma, que vence a los pocos minutos, es la
 * autorización.
 */
final class SignedAttachmentController extends Controller
{
    public const int MINUTES = 10;

    /**
     * @return array{url: string, expires_at: string}
     */
    public static function url(TaskAttachment $attachment): array
    {
        $expires = now()->addMinutes(self::MINUTES);

        return [
            'url' => URL::temporarySignedRoute('condominium.tasks.signed.attachment', $expires, ['condominium' => $attachment->condominium_id, 'attachment' => $attachment->id]),
            'expires_at' => $expires->toIso8601String(),
        ];
    }

    public function attachment(int $condominium, int $attachment, TenantContext $tenant): StreamedResponse
    {
        return $tenant->run($condominium, fn (): StreamedResponse => TaskEntryController::file(TaskAttachment::query()->findOrFail($attachment)));
    }
}
