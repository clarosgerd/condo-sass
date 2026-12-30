<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\AddVisitPhoto;
use App\Modules\Access\Actions\RemoveVisitPhoto;
use App\Modules\Access\Http\Requests\VisitPhotoRequest;
use App\Modules\Access\Http\Resources\VisitPhotoResource;
use App\Modules\Access\Models\Visit;
use App\Modules\Access\Models\VisitPhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * FV1 (ACC-16): las fotos de una visita desde la app del guardia (04-api-movil.md). Una visita
 * registrada sin conexión recibe sus fotos después de sincronizar, con el id que devolvió la
 * sincronización. Hasta dos por visita.
 */
final class GuardVisitPhotoController extends Controller
{
    public function index(Visit $visit): AnonymousResourceCollection
    {
        return VisitPhotoResource::collection($visit->photos);
    }

    /** Multipart: `photo` (JPG, PNG o WebP, hasta 5 MB) y `kind` (person, document o plate). */
    public function store(VisitPhotoRequest $request, Visit $visit, AddVisitPhoto $add): JsonResponse
    {
        $photo = $add->handle($visit, $request->photo(), $request->extension(), $request->kind(), (int) $request->user()?->getAuthIdentifier());

        return (new VisitPhotoResource($photo))->response()->setStatusCode(201);
    }

    public function destroy(Visit $visit, VisitPhoto $photo, RemoveVisitPhoto $remove): Response
    {
        $remove->handle($photo);

        return response()->noContent();
    }
}
