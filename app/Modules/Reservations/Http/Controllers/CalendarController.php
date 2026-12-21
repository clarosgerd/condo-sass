<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reservations\Actions\BuildReservationCalendar;
use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Models\Reservation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RS3 (RES-02): el calendario de un área. ?area=id&vista=day|week|month&fecha=AAAA-MM-DD.
 */
final class CalendarController extends Controller
{
    public function show(Request $request, BuildReservationCalendar $calendar): Response
    {
        $amenities = Amenity::query()->orderByDesc('is_active')->orderBy('name')->get();
        $selected = $amenities->firstWhere('id', $request->integer('area')) ?? $amenities->first();
        $view = in_array($request->query('vista'), BuildReservationCalendar::VIEWS, true) ? (string) $request->query('vista') : 'week';
        $date = $request->query('fecha');

        return Inertia::render('condominium/reservations/calendar', [
            'amenities' => $amenities->map(fn (Amenity $amenity): array => [
                'id' => $amenity->id,
                'name' => $amenity->name,
                'is_active' => $amenity->is_active,
                'schedule' => $amenity->scheduleLabel(),
                'photo_url' => $amenity->photo_path === null ? null : route('condominium.reservations.amenities.photo', [$amenity, 'v' => $amenity->updated_at?->getTimestamp()]),
            ])->values(),
            'amenity_id' => $selected?->id,
            'calendar' => $selected === null ? null : $calendar->handle($selected, $view, is_string($date) ? $date : null),
            'pending' => Reservation::awaitingDecision(),
            'can' => ['manage' => $request->user()?->can('create', Reservation::class) ?? false],
        ]);
    }
}
