<?php

declare(strict_types=1);

namespace App\Modules\Community\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Community\Enums\DocumentCategory;
use App\Modules\Community\Http\Controllers\SignedDocumentController;
use App\Modules\Community\Http\Resources\DocumentResource;
use App\Modules\Community\Models\Document;
use App\Modules\Community\Support\DocumentVisibility;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * I3: `GET /api/v1/documents` (los que ve el usuario, del más nuevo al más viejo) y
 * `GET /api/v1/documents/{id}/download` (URL firmada del archivo, vence a los 10 minutos).
 */
#[Group('Comunidad', weight: 4)]
final class DocumentController extends Controller
{
    /**
     * Documentos del condominio.
     */
    #[QueryParameter('category', description: 'rules, minutes, financial u other.', type: 'string')]
    #[QueryParameter('cursor', description: 'El `meta.next_cursor` de la página anterior.', type: 'string')]
    #[QueryParameter('limit', description: 'Cantidad por página, de 1 a 100.', type: 'integer', default: 20)]
    public function index(Request $request): AnonymousResourceCollection
    {
        $category = DocumentCategory::tryFrom((string) $request->query('category', ''));
        $query = Gate::allows('manage', Document::class)
            ? Document::query()
            : DocumentVisibility::visibleTo((int) $request->user()?->getAuthIdentifier());

        $documents = $query
            ->when($category !== null, fn ($query) => $query->where('category', $category))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->cursorPaginate(max(1, min(100, (int) $request->query('limit', '20'))))
            ->withQueryString();

        return DocumentResource::collection($documents);
    }

    /**
     * Bajar un documento (URL firmada).
     */
    public function download(Document $document): JsonResponse
    {
        return response()->json(['data' => SignedDocumentController::url($document)]);
    }
}
