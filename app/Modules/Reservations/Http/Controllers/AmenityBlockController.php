<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reservations\Actions\CreateAmenityBlock;
use App\Modules\Reservations\Actions\DeleteAmenityBlock;
use App\Modules\Reservations\Http\Requests\AmenityBlockRequest;
use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Models\AmenityBlock;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Reservations\Support\PresentReservation;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RS2 (RES-07): bloqueos de un área. Al lado, las reservas vigentes que caen dentro de algún bloqueo,
 * para que la administración las cancele o las deje.
 */
final class AmenityBlockController extends Controller
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    public function index(Amenity $amenity, DescribeUnits $units): Response
    {
        $timezone = $this->condominium->handle()['timezone'];
        $blocks = AmenityBlock::query()->where('amenity_id', $amenity->id)->where('ends_at', '>', now())->orderBy('starts_at')->get();
        $affected = Reservation::query()->holding()->where('amenity_id', $amenity->id)->where('ends_at', '>', now())
            ->where(function ($query) use ($blocks): void {
                $query->whereRaw('false');
                foreach ($blocks as $block) {
                    $query->orWhere(fn ($inside) => $inside->overlapping($block->starts_at, $block->ends_at));
                }
            })
            ->with(['amenity:id,name', 'requester:id,name'])->orderBy('starts_at')->get();
        $described = $units->handle(array_values(array_unique($affected->map(fn (Reservation $reservation): int => $reservation->unit_id)->all())));

        return Inertia::render('condominium/reservations/blocks', [
            'amenity' => ['id' => $amenity->id, 'name' => $amenity->name, 'schedule' => $amenity->scheduleLabel()],
            'blocks' => $blocks->map(fn (AmenityBlock $block): array => PresentReservation::block($block, $timezone))->values(),
            'affected' => $affected->map(fn (Reservation $reservation): array => PresentReservation::reservation($reservation, $timezone, $described))->values(),
            'today' => now($timezone)->toDateString(),
        ]);
    }

    public function store(AmenityBlockRequest $request, Amenity $amenity, CreateAmenityBlock $create): RedirectResponse
    {
        [$start, $end] = $request->range();
        ['affected' => $affected] = $create->handle($amenity, $start, $end, $request->string('reason')->toString(), $request->user()?->id);

        Inertia::flash('toast', $affected === 0
            ? ['type' => 'success', 'message' => __('Bloqueo guardado.')]
            : ['type' => 'warning', 'message' => trans_choice('Bloqueo guardado. Toca :count reserva ya hecha: revisala abajo.|Bloqueo guardado. Toca :count reservas ya hechas: revisalas abajo.', $affected, ['count' => $affected])]);

        return to_route('condominium.reservations.blocks.index', $amenity);
    }

    public function destroy(Amenity $amenity, AmenityBlock $block, DeleteAmenityBlock $delete): RedirectResponse
    {
        $delete->handle($block);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Bloqueo quitado.')]);

        return to_route('condominium.reservations.blocks.index', $amenity);
    }
}
