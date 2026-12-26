<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Access\Actions\PostLostFound;
use App\Modules\Access\Actions\RemoveLostFound;
use App\Modules\Access\Actions\ResolveLostFound;
use App\Modules\Access\Enums\LostFoundKind;
use App\Modules\Access\Enums\LostFoundSubject;
use App\Modules\Access\Http\Requests\LostFoundRequest;
use App\Modules\Access\Http\Requests\ResolveLostFoundRequest;
use App\Modules\Access\Models\LostFoundPost;
use App\Modules\Access\Support\LostFoundBoard;
use App\Modules\Access\Support\LostFoundPhotos;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * LF1 (ACC-19): el tablón de perdidos y encontrados. La autorización va en cada ruta (`can:`).
 */
final class LostFoundController extends Controller
{
    public function index(Request $request, LostFoundBoard $board, ListResidentUnits $units): Response
    {
        $user = $request->user();
        assert($user instanceof User);
        $kind = LostFoundKind::tryFrom((string) $request->query('tipo'));

        return Inertia::render('condominium/lost-found/index', [
            'posts' => $board->present(LostFoundBoard::query($kind)->get(), $user, fn (LostFoundPost $post): string => route('condominium.lost-found.photo', ['lostFoundPost' => $post->id, 'v' => $post->updated_at?->getTimestamp()])),
            'kind' => $kind?->value,
            'kinds' => LostFoundKind::options(),
            'subjects' => LostFoundSubject::options(),
            'units' => array_map(fn (array $unit): array => ['value' => (string) $unit['id'], 'label' => $unit['code']], $units->handle($user->id)),
            'resolved_days' => LostFoundBoard::RESOLVED_DAYS,
            'photo_max_kb' => LostFoundPhotos::MAX_KB,
            'can' => ['create' => Gate::allows('create', LostFoundPost::class)],
        ]);
    }

    public function store(LostFoundRequest $request, PostLostFound $post): RedirectResponse
    {
        $saved = $post->handle((int) $request->user()?->id, $request->postData(), $request->photo(), $request->photoExtension());

        Inertia::flash('toast', ['type' => 'success', 'message' => $saved->subject === LostFoundSubject::Child
            ? __('Aviso publicado. Le avisamos a todo el condominio.')
            : __('Aviso publicado en el tablón.')]);

        return to_route('condominium.lost-found.index');
    }

    public function resolve(ResolveLostFoundRequest $request, LostFoundPost $lostFoundPost, ResolveLostFound $resolve): RedirectResponse
    {
        $resolve->handle($lostFoundPost, (int) $request->user()?->id, $request->resolution());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Marcado como resuelto.')]);

        return back(fallback: route('condominium.lost-found.index'));
    }

    public function destroy(Request $request, LostFoundPost $lostFoundPost, RemoveLostFound $remove): RedirectResponse
    {
        $remove->handle($lostFoundPost, (int) $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Aviso sacado del tablón.')]);

        return back(fallback: route('condominium.lost-found.index'));
    }

    public function photo(LostFoundPost $lostFoundPost): StreamedResponse
    {
        return LostFoundPhotos::stream($lostFoundPost);
    }
}
