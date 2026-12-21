<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reservations\Actions\CancelReservation;
use App\Modules\Reservations\Actions\CreateReservation;
use App\Modules\Reservations\Http\Requests\ReservationRequest;
use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Reservations\Support\PresentReservation;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListActiveUnits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RS2 (RES-03): las próximas reservas, y la administración reserva y cancela. El calendario y los
 * filtros llegan en RS3.
 */
final class ReservationController extends Controller
{
    private const int LIMIT = 200;

    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    public function index(Request $request, DescribeUnits $units): Response
    {
        $timezone = $this->condominium->handle()['timezone'];
        $reservations = Reservation::query()->holding()->where('ends_at', '>', now())
            ->with(['amenity:id,name', 'requester:id,name'])
            ->orderBy('starts_at')->limit(self::LIMIT)->get();
        $described = $units->handle(array_values(array_unique($reservations->map(fn (Reservation $reservation): int => $reservation->unit_id)->all())));

        return Inertia::render('condominium/reservations/index', [
            'reservations' => $reservations->map(fn (Reservation $reservation): array => PresentReservation::reservation($reservation, $timezone, $described))->values(),
            'can' => ['manage' => $request->user()?->can('create', Reservation::class) ?? false],
        ]);
    }

    public function create(Request $request, ListActiveUnits $units): Response
    {
        return Inertia::render('condominium/reservations/form', [
            'amenities' => Amenity::query()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (Amenity $amenity): array => [
                    'id' => $amenity->id,
                    'name' => $amenity->name,
                    'schedule' => $amenity->scheduleLabel(),
                    'min_minutes' => $amenity->min_minutes,
                    'max_minutes' => $amenity->max_minutes,
                ])->values(),
            'units' => $units->handle(),
            'today' => now($this->condominium->handle()['timezone'])->toDateString(),
            'amenity_id' => $request->integer('area') ?: null,
        ]);
    }

    public function store(ReservationRequest $request, CreateReservation $create): RedirectResponse
    {
        [$start, $end] = $request->range();
        $create->handle($request->amenity(), $request->integer('unit_id'), $start, $end, $request->input('note'), $request->user()?->id, true);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reserva hecha.')]);

        return to_route('condominium.reservations.index');
    }

    public function cancel(Request $request, Reservation $reservation, CancelReservation $cancel): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']], [], ['reason' => __('motivo')]);
        $reason = trim((string) ($data['reason'] ?? ''));
        $cancel->handle($reservation, $request->user()?->id, $reason === '' ? null : $reason);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reserva cancelada. El horario quedó libre.')]);

        return back();
    }
}
