<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\HasOverdueDebt;
use App\Modules\Reservations\Actions\CancelReservation;
use App\Modules\Reservations\Actions\CreateReservation;
use App\Modules\Reservations\Enums\ReservationStatus;
use App\Modules\Reservations\Http\Requests\ReservationRequest;
use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Reservations\Support\BusySlots;
use App\Modules\Reservations\Support\PresentReservation;
use App\Modules\Reservations\Support\ReservationCharges;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListResidentUnits;
use App\Shared\Money\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RS4 (RES-04): "Mis reservas" del residente. Ve las áreas con sus reglas y las reservas de sus
 * viviendas vigentes; pide un horario y cancela lo que pidió. Del resto del condominio solo ve qué
 * horarios están ocupados, sin de quién son.
 */
final class MyReservationController extends Controller
{
    private const int PAST = 20;

    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly ListResidentUnits $residentUnits,
    ) {}

    public function index(Request $request, ReservationCharges $charges): Response
    {
        $userId = (int) $request->user()?->id;
        $timezone = $this->condominium->handle()['timezone'];
        $units = $this->residentUnits->handle($userId);
        $codes = array_column($units, null, 'id');
        $base = fn () => Reservation::query()->with(['amenity:id,name', 'requester:id,name'])->whereIn('unit_id', array_keys($codes));
        $present = fn (Reservation $reservation): array => [
            ...PresentReservation::reservation($reservation, $timezone, $codes),
            'can_cancel' => $can = $reservation->status->holds() && $reservation->ends_at->isFuture() && Gate::allows('cancelOwn', $reservation),
            // RP3: cuánto le devolverían y cuánto pierde si cancela ahora.
            'cancel_preview' => $can && $reservation->booking_charge_id !== null ? $charges->outcome($reservation, false) : null,
        ];

        return Inertia::render('condominium/my-reservations/index', [
            'amenities' => Amenity::query()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (Amenity $amenity): array => PresentReservation::amenity($amenity))->values(),
            'upcoming' => $base()->holding()->where('ends_at', '>', now())->orderBy('starts_at')->get()->map($present)->values(),
            'past' => $base()->where(fn ($query) => $query->where('ends_at', '<=', now())->orWhereNotIn('status', ReservationStatus::holding()))
                ->orderByDesc('starts_at')->limit(self::PAST)->get()->map($present)->values(),
        ]);
    }

    public function create(Request $request, HasOverdueDebt $overdue): Response
    {
        $timezone = $this->condominium->handle()['timezone'];
        $today = now($timezone)->toDateString();
        $amenities = Amenity::query()->where('is_active', true)->orderBy('name')->get();
        $selected = $amenities->firstWhere('id', $request->integer('area')) ?? $amenities->first();
        $date = $request->query('fecha');
        $date = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 && $date >= $today ? $date : $today;

        return Inertia::render('condominium/my-reservations/form', [
            'amenities' => $amenities->map(fn (Amenity $amenity): array => PresentReservation::amenity($amenity))->values(),
            'units' => $units = $this->residentUnits->handle((int) $request->user()?->id),
            // RP2: con deuda vencida no se reservan áreas que se cobran.
            'overdue_units' => $overdue->overdueUnits(array_column($units, 'id')),
            'today' => $today,
            'date' => $date,
            'amenity_id' => $selected?->id,
            // Lo ocupado ese día en esa área, sin vivienda ni nota.
            'busy' => $selected === null ? [] : BusySlots::of($selected, $date),
        ]);
    }

    public function store(ReservationRequest $request, CreateReservation $create): RedirectResponse
    {
        [$start, $end] = $request->range();
        $reservation = $create->handle($request->amenity(), $request->integer('unit_id'), $start, $end, $request->input('note'), $request->user()?->id, false);

        Inertia::flash('toast', ['type' => 'success', 'message' => match ($reservation->status) {
            ReservationStatus::Pending => __('Pedido enviado. El horario queda tomado y te avisamos cuando la administración responda.'),
            ReservationStatus::AwaitingPayment => __('Reserva hecha. Para confirmarla falta pagar :amount.', ['amount' => Money::format($reservation->amountToConfirm())]),
            default => __('Reserva confirmada.'),
        }]);

        return to_route('condominium.my-reservations.index');
    }

    public function cancel(Request $request, Reservation $reservation, CancelReservation $cancel): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']], [], ['reason' => __('motivo')]);
        $reason = trim((string) ($data['reason'] ?? ''));
        $cancelled = $cancel->handle($reservation, $request->user()?->id, $reason === '' ? null : $reason);

        Inertia::flash('toast', ['type' => 'success', 'message' => implode(' ', array_filter([
            __('Reserva cancelada.'),
            $cancelled->refunded_amount > 0 ? __('Te devolvemos :amount.', ['amount' => Money::format($cancelled->refunded_amount)]) : null,
            $cancelled->kept_amount > 0 ? __('Lo pagado de la reserva (:amount) no se devuelve.', ['amount' => Money::format($cancelled->kept_amount)]) : null,
        ]))]);

        return back();
    }
}
