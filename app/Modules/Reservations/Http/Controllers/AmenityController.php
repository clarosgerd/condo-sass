<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reservations\Actions\SaveAmenity;
use App\Modules\Reservations\Http\Requests\AmenityRequest;
use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Support\AmenityPhotos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * RS1 (RES-01, RES-06): las áreas comunes y sus reglas.
 */
final class AmenityController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('condominium/reservations/amenities', [
            'amenities' => Amenity::query()->orderByDesc('is_active')->orderBy('name')->get()
                ->map(fn (Amenity $amenity): array => $this->present($amenity))->values(),
            'can' => ['manage' => $request->user()?->can('create', Amenity::class) ?? false],
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(AmenityRequest $request, SaveAmenity $save): RedirectResponse
    {
        $save->handle(null, $request->amenityData(), $request->photo(), $request->photoExtension());

        return $this->back(__('Área creada.'));
    }

    public function edit(Amenity $amenity): Response
    {
        return $this->form($amenity);
    }

    public function update(AmenityRequest $request, Amenity $amenity, SaveAmenity $save): RedirectResponse
    {
        $save->handle($amenity, $request->amenityData(), $request->photo(), $request->photoExtension(), $request->boolean('remove_photo'));

        return $this->back(__('Área guardada.'));
    }

    public function photo(Amenity $amenity): StreamedResponse
    {
        return AmenityPhotos::stream($amenity);
    }

    private function form(?Amenity $amenity): Response
    {
        return Inertia::render('condominium/reservations/amenity-form', [
            'amenity' => $amenity === null ? null : $this->present($amenity),
            'mimes' => AmenityPhotos::MIMES,
            'max_kb' => AmenityPhotos::MAX_KB,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Amenity $amenity): array
    {
        return [
            'id' => $amenity->id,
            'name' => $amenity->name,
            'description' => $amenity->description,
            'photo_url' => $amenity->photo_path === null ? null : route('condominium.reservations.amenities.photo', [$amenity, 'v' => $amenity->updated_at?->getTimestamp()]),
            'is_active' => $amenity->is_active,
            'days' => $amenity->days,
            'opens_at' => $amenity->opensAt(),
            'closes_at' => $amenity->closesAt(),
            'min_minutes' => $amenity->min_minutes,
            'max_minutes' => $amenity->max_minutes,
            'min_notice_hours' => $amenity->min_notice_hours,
            'max_advance_days' => $amenity->max_advance_days,
            'monthly_limit' => $amenity->monthly_limit,
            'requires_approval' => $amenity->requires_approval,
            'schedule' => $amenity->scheduleLabel(),
        ];
    }

    private function back(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('condominium.reservations.amenities.index');
    }
}
