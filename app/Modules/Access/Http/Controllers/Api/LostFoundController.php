<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Access\Actions\PostLostFound;
use App\Modules\Access\Actions\RemoveLostFound;
use App\Modules\Access\Actions\ResolveLostFound;
use App\Modules\Access\Enums\LostFoundKind;
use App\Modules\Access\Http\Controllers\SignedLostFoundPhotoController;
use App\Modules\Access\Http\Requests\LostFoundRequest;
use App\Modules\Access\Http\Requests\ResolveLostFoundRequest;
use App\Modules\Access\Models\LostFoundPost;
use App\Modules\Access\Support\LostFoundBoard;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * LF1 (ACC-19): perdidos y encontrados desde la app. La foto va por URL firmada, que vence a los 10
 * minutos.
 */
#[Group('Perdidos y encontrados', weight: 4)]
final class LostFoundController extends Controller
{
    /**
     * El tablón: los publicados y los resueltos en los últimos 7 días, hasta 100.
     *
     * `user` (quien publicó) va solo para portería y la administración. `unit`, solo si quien publicó
     * eligió mostrarla.
     */
    #[QueryParameter('kind', description: '`lost` o `found`; sin él, los dos.', type: 'string')]
    public function index(Request $request, LostFoundBoard $board): JsonResponse
    {
        return response()->json(['data' => $this->present($board, LostFoundBoard::query(LostFoundKind::tryFrom((string) $request->query('kind')))->get(), $request)]);
    }

    /**
     * Publicar un aviso (multipart, con `photo` opcional). Si es un menor, avisa a todo el condominio.
     */
    public function store(LostFoundRequest $request, PostLostFound $post, LostFoundBoard $board): JsonResponse
    {
        $saved = $post->handle((int) $request->user()?->getAuthIdentifier(), $request->postData(), $request->photo(), $request->photoExtension(), $request->photoToCopy());

        return response()->json(['data' => $this->present($board, [$saved->load('user:id,name')], $request)[0]], 201);
    }

    /**
     * Marcarlo como resuelto, con una nota opcional.
     */
    public function resolve(ResolveLostFoundRequest $request, LostFoundPost $lostFoundPost, ResolveLostFound $resolve, LostFoundBoard $board): JsonResponse
    {
        $resolved = $resolve->handle($lostFoundPost, (int) $request->user()?->getAuthIdentifier(), $request->resolution());

        return response()->json(['data' => $this->present($board, [$resolved->load('user:id,name')], $request)[0]]);
    }

    /**
     * Sacarlo del tablón. La foto se borra.
     */
    public function destroy(Request $request, LostFoundPost $lostFoundPost, RemoveLostFound $remove): Response
    {
        $remove->handle($lostFoundPost, (int) $request->user()?->getAuthIdentifier());

        return response()->noContent();
    }

    /**
     * @param  iterable<LostFoundPost>  $posts
     * @return list<array<string, mixed>>
     */
    private function present(LostFoundBoard $board, iterable $posts, Request $request): array
    {
        $user = $request->user();
        assert($user instanceof User);

        return $board->present($posts, $user, fn (LostFoundPost $post): ?string => SignedLostFoundPhotoController::url($post));
    }
}
