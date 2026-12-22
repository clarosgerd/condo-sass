<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Reservations\Actions\CancelReservation;
use App\Modules\Reservations\Actions\CreateReservation;
use App\Modules\Reservations\Enums\ReservationStatus;
use App\Modules\Reservations\Http\Requests\ReservationRequest;
use App\Modules\Reservations\Http\Resources\AmenityResource;
use App\Modules\Reservations\Http\Resources\ReservationResource;
use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Reservations\Support\BusySlots;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * RS5 (RES-04): lo mismo que "Mis reservas" de la web. Las viviendas del usuario salen de `GET /units`.
 */
#[Group('Reservas', weight: 7)]
final class ReservationController extends Controller
{
    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly ListResidentUnits $residentUnits,
    ) {}

    /**
     * Áreas comunes que se pueden reservar, con sus reglas.
     */
    public function amenities(): AnonymousResourceCollection
    {
        return AmenityResource::collection(Amenity::query()->where('is_active', true)->orderBy('name')->get());
    }

    /**
     * Lo ocupado de un área en un día, sin de quién es.
     *
     * `open` dice si el área abre ese día de la semana e `in_range` si el día está entre hoy y la
     * anticipación máxima. La anticipación mínima, la duración y el límite mensual los revisa
     * `POST /reservations`.
     */
    #[QueryParameter('date', description: 'Día en la hora del condominio (AAAA-MM-DD). Por defecto, hoy.', type: 'string')]
    public function availability(Request $request, Amenity $amenity): JsonResponse
    {
        $timezone = $this->condominium->handle()['timezone'];
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $day = $request->filled('date') ? CarbonImmutable::createFromFormat('!Y-m-d', $request->string('date')->toString(), $timezone) : $today;
        abort_if($day === null, 422);

        return response()->json(['data' => [
            'date' => $day->toDateString(),
            'open' => $amenity->is_active && in_array($day->dayOfWeekIso, $amenity->days, true),
            'in_range' => $day->gte($today) && $day->lte($today->addDays($amenity->max_advance_days)),
            'opens_at' => $amenity->opensAt(),
            'closes_at' => $amenity->closesAt(),
            /** Tramos ocupados; `kind` es `reservation` o `block` (cerrada). "24:00" es la medianoche. */
            'busy' => BusySlots::of($amenity, $day->toDateString()),
        ]]);
    }

    /**
     * Las reservas de mis viviendas: las próximas (de la más cercana) o las anteriores y sin efecto.
     */
    #[QueryParameter('scope', description: '`upcoming` (pendientes y aprobadas que no terminaron) o `past`.', type: 'string', default: 'upcoming')]
    #[QueryParameter('cursor', description: 'El `meta.next_cursor` de la página anterior.', type: 'string')]
    #[QueryParameter('limit', description: 'Cantidad por página, de 1 a 100.', type: 'integer', default: 20)]
    public function index(Request $request): AnonymousResourceCollection
    {
        $units = array_column($this->residentUnits->handle((int) $request->user()?->getAuthIdentifier()), 'id');
        $past = $request->query('scope') === 'past';
        $query = Reservation::query()->with(['amenity:id,name', 'bookingCharge', 'balanceCharge', 'depositCharge'])->whereIn('unit_id', $units);
        $past
            ? $query->where(fn ($old) => $old->where('ends_at', '<=', now())->orWhereNotIn('status', ReservationStatus::holding()))->orderByDesc('starts_at')
            : $query->holding()->where('ends_at', '>', now())->orderBy('starts_at');

        return ReservationResource::collection($query->orderBy('id')->cursorPaginate(max(1, min(100, (int) $request->query('limit', '20'))))->withQueryString());
    }

    /**
     * Pedir una reserva para una vivienda mía.
     *
     * Queda `approved` si el área no requiere aprobación; si la requiere, `pending` y ocupa el horario
     * hasta que la administración responde. En un área que se cobra, lo que quedaría aprobado queda
     * `awaiting_payment`, con sus cargos en la cuenta de la vivienda, y se confirma solo cuando se paga
     * `amount_to_confirm`. Con deuda vencida, un área que se cobra responde 422 en `unit_id`. Las reglas del área se responden como 422 en `starts_at`.
     */
    public function store(ReservationRequest $request, CreateReservation $create): JsonResponse
    {
        [$start, $end] = $request->range();
        $reservation = $create->handle($request->amenity(), $request->integer('unit_id'), $start, $end, $request->input('note'), $request->user()?->id, false);

        return (new ReservationResource($reservation))->response()->setStatusCode(201);
    }

    /**
     * Cancelar una reserva que pedí, mientras no haya terminado. Libera el horario.
     */
    public function destroy(Request $request, Reservation $reservation, CancelReservation $cancel): ReservationResource
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']], [], ['reason' => __('motivo')]);
        $reason = trim((string) ($data['reason'] ?? ''));

        return new ReservationResource($cancel->handle($reservation, $request->user()?->id, $reason === '' ? null : $reason)->load('amenity:id,name'));
    }
}
