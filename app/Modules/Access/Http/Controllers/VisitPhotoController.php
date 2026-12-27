<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\AddVisitPhoto;
use App\Modules\Access\Actions\RemoveVisitPhoto;
use App\Modules\Access\Actions\SaveAccessSettings;
use App\Modules\Access\Http\Requests\AccessSettingsRequest;
use App\Modules\Access\Http\Requests\VisitPhotoRequest;
use App\Modules\Access\Models\Visit;
use App\Modules\Access\Models\VisitPhoto;
use App\Modules\Access\Support\VisitPhotos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FV1 (ACC-16): las fotos de una visita, desde portería y la bitácora, y el plazo en que se borran.
 * La autorización va en cada ruta (`can:`).
 */
final class VisitPhotoController extends Controller
{
    public function store(VisitPhotoRequest $request, Visit $visit, AddVisitPhoto $add): RedirectResponse
    {
        $add->handle($visit, $request->photo(), $request->extension(), $request->kind(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Foto guardada.')]);

        return back();
    }

    public function show(Visit $visit, VisitPhoto $photo): StreamedResponse
    {
        return VisitPhotos::stream($photo);
    }

    public function destroy(Visit $visit, VisitPhoto $photo, RemoveVisitPhoto $remove): RedirectResponse
    {
        $remove->handle($photo);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Foto borrada.')]);

        return back();
    }

    public function settings(AccessSettingsRequest $request, SaveAccessSettings $save): RedirectResponse
    {
        $save->handle(['visit_photo_days' => $request->integer('visit_photo_days')]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Plazo de las fotos guardado.')]);

        return back();
    }

    /**
     * Las fotos de una visita para la web (photos cargado), o null si quien mira no puede verlas.
     *
     * @return list<array{id: int, kind: string, kind_label: string, url: string}>|null
     */
    public static function present(Visit $visit): ?array
    {
        if (! Gate::allows('photos', $visit)) {
            return null;
        }

        return array_values(array_map(fn (VisitPhoto $photo): array => [
            'id' => $photo->id,
            'kind' => $photo->kind->value,
            'kind_label' => $photo->kind->label(),
            'url' => route('condominium.access.visits.photos.show', ['visit' => $visit->id, 'photo' => $photo->id]),
        ], $visit->photos->all()));
    }
}
