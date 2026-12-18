<?php

declare(strict_types=1);

namespace App\Modules\Community\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Community\Actions\MarkAnnouncementRead;
use App\Modules\Community\Http\Resources\AnnouncementResource;
use App\Modules\Community\Models\Announcement;
use App\Modules\Community\Support\Audience;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * I2: `GET /api/v1/announcements` (los publicados que le llegan al usuario, del más nuevo al más
 * viejo, con `read`) y `GET /api/v1/announcements/{id}` (abrirlo lo marca leído).
 */
#[Group('Comunidad', weight: 4)]
final class AnnouncementController extends Controller
{
    /**
     * Mis comunicados.
     */
    #[QueryParameter('cursor', description: 'El `meta.next_cursor` de la página anterior.', type: 'string')]
    #[QueryParameter('limit', description: 'Cantidad por página, de 1 a 100.', type: 'integer', default: 20)]
    public function index(Request $request): AnonymousResourceCollection
    {
        $userId = (int) $request->user()?->getAuthIdentifier();

        $announcements = Audience::publishedFor($userId)
            ->withExists(['reads as read' => fn ($query) => $query->where('user_id', $userId)])
            ->orderByDesc('published_at')->orderByDesc('id')
            ->cursorPaginate(max(1, min(100, (int) $request->query('limit', '20'))))
            ->withQueryString();

        return AnnouncementResource::collection($announcements);
    }

    /**
     * Un comunicado (queda leído).
     */
    public function show(Request $request, Announcement $announcement, MarkAnnouncementRead $mark): AnnouncementResource
    {
        $mark->handle($announcement, (int) $request->user()?->getAuthIdentifier());

        return AnnouncementResource::make($announcement);
    }
}
