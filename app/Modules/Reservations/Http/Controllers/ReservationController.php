<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reservations\Actions\CancelReservation;
use App\Modules\Reservations\Actions\CloseReservationDeposit;
use App\Modules\Reservations\Actions\ConfirmReservationPayment;
use App\Modules\Reservations\Actions\CreateReservation;
use App\Modules\Reservations\Actions\DecideReservation;
use App\Modules\Reservations\Enums\DepositOutcome;
use App\Modules\Reservations\Enums\ReservationStatus;
use App\Modules\Reservations\Http\Requests\ReservationRequest;
use App\Modules\Reservations\Models\Amenity;
use App\Modules\Reservations\Models\Reservation;
use App\Modules\Reservations\Support\PresentReservation;
use App\Modules\Reservations\Support\ReservationCharges;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListActiveUnits;
use App\Shared\Http\Listing;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RS2 (RES-03): la administración reserva y cancela. RS3 (RES-02): la lista con filtros por estado,
 * área, vivienda y fechas (días en la hora del condominio). RS4 (RES-05): aprueba o rechaza los pedidos
 * de los residentes. RP1: confirma el pago de las que lo esperan.
 */
final class ReservationController extends Controller
{
    /** @var list<string> */
    private const array STATUSES = ['upcoming', 'pending', 'awaiting_payment', 'approved', 'rejected', 'cancelled', 'deposit'];

    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    public function index(Request $request, DescribeUnits $units, ListActiveUnits $activeUnits, ReservationCharges $charges): Response
    {
        $timezone = $this->condominium->handle()['timezone'];
        $listing = Listing::fromRequest($request, ['starts_at' => 'starts_at'], defaultSort: 'starts_at');
        $status = in_array($request->query('status'), [...self::STATUSES, 'all'], true) ? (string) $request->query('status') : 'upcoming';
        $amenityId = $request->integer('area') ?: null;
        $unitId = $request->integer('unit') ?: null;
        $from = $this->day($request->query('from'), $timezone);
        $to = $this->day($request->query('to'), $timezone);

        $query = Reservation::query()->with(['amenity:id,name', 'requester:id,name'])
            ->when($status === 'upcoming', fn ($query) => $query->holding()->where('ends_at', '>', now()))
            // RP4: "Garantías por cerrar": ya usadas, con la garantía abierta.
            ->when($status === 'deposit', fn ($query) => $query->depositPending())
            ->when(in_array($status, self::STATUSES, true) && ! in_array($status, ['upcoming', 'deposit'], true), fn ($query) => $query->where('status', $status))
            ->when($amenityId !== null, fn ($query) => $query->where('amenity_id', $amenityId))
            ->when($unitId !== null, fn ($query) => $query->where('unit_id', $unitId))
            ->when($from !== null, fn ($query) => $query->where('starts_at', '>=', $from?->utc()))
            ->when($to !== null, fn ($query) => $query->where('starts_at', '<', $to?->addDay()->utc()));
        $listing->search($query, ['note']);
        $listing->sort($query)->orderBy('id');
        $page = $listing->paginate($query);
        $described = $units->handle(array_values(array_unique($page->getCollection()->map(fn (Reservation $reservation): int => $reservation->unit_id)->all())));

        return Inertia::render('condominium/reservations/index', [
            'reservations' => $page->through(fn (Reservation $reservation): array => [
                ...PresentReservation::reservation($reservation, $timezone, $described),
                // RP3: cancelar desde la administración devuelve todo lo pagado.
                'cancel_preview' => $reservation->status->holds() && $reservation->booking_charge_id !== null ? $charges->outcome($reservation, true) : null,
            ]),
            'filters' => [
                ...$listing->filters(),
                'status' => $status,
                'area' => $amenityId,
                'unit' => $unitId,
                'from' => $from?->toDateString(),
                'to' => $to?->toDateString(),
            ],
            'amenities' => Amenity::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (Amenity $amenity): array => ['value' => $amenity->id, 'label' => $amenity->name])->values(),
            'units' => array_map(fn (array $unit): array => ['value' => $unit['id'], 'label' => $unit['code']], $activeUnits->handle()),
            'statuses' => [
                ['value' => 'upcoming', 'label' => __('Próximas')],
                ...array_map(fn (ReservationStatus $status): array => ['value' => $status->value, 'label' => $status->label()], ReservationStatus::cases()),
                ['value' => 'deposit', 'label' => __('Garantías por cerrar')],
                ['value' => 'all', 'label' => __('Todas')],
            ],
            'pending' => Reservation::awaitingDecision(),
            'awaiting_payment' => Reservation::awaitingPayment(),
            'deposits_to_close' => Reservation::depositsToClose(),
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
                    'charges' => $amenity->charges(),
                ])->values(),
            'units' => $units->handle(),
            'today' => now($this->condominium->handle()['timezone'])->toDateString(),
            'date' => $this->day($request->query('fecha'), $this->condominium->handle()['timezone'])?->toDateString(),
            'amenity_id' => $request->integer('area') ?: null,
        ]);
    }

    public function store(ReservationRequest $request, CreateReservation $create): RedirectResponse
    {
        [$start, $end] = $request->range();
        $reservation = $create->handle($request->amenity(), $request->integer('unit_id'), $start, $end, $request->input('note'), $request->user()?->id, true, $request->boolean('no_charge'));

        Inertia::flash('toast', ['type' => 'success', 'message' => match (true) {
            $reservation->status === ReservationStatus::AwaitingPayment => __('Reserva hecha. Queda esperando el pago de :amount.', ['amount' => Money::format($reservation->amountToConfirm())]),
            $reservation->no_charge => __('Reserva hecha, sin cobro.'),
            default => __('Reserva hecha.'),
        }]);

        return to_route('condominium.reservations.index');
    }

    private function day(mixed $value, string $timezone): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $day = CarbonImmutable::createFromFormat('!Y-m-d', $value, $timezone);

        return $day === null || $day->toDateString() !== $value ? null : $day;
    }

    public function cancel(Request $request, Reservation $reservation, CancelReservation $cancel): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']], [], ['reason' => __('motivo')]);
        $reason = trim((string) ($data['reason'] ?? ''));
        $cancelled = $cancel->handle($reservation, $request->user()?->id, $reason === '' ? null : $reason);
        $unit = app(DescribeUnits::class)->handle([$cancelled->unit_id])[$cancelled->unit_id]['code'] ?? '';

        Inertia::flash('toast', ['type' => 'success', 'message' => $cancelled->refunded_amount > 0
            ? __('Reserva cancelada. Quedaron :amount a favor de :unit: registrá el reintegro desde su abono.', ['amount' => Money::format($cancelled->refunded_amount), 'unit' => $unit])
            : __('Reserva cancelada. El horario quedó libre.')]);

        return back();
    }

    public function approve(Request $request, Reservation $reservation, DecideReservation $decide): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']], [], ['note' => __('nota')]);
        $note = trim((string) ($data['note'] ?? ''));
        $decide->handle($reservation, true, $request->user()?->id, $note === '' ? null : $note);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Pedido aprobado. Le avisamos al residente.')]);

        return back();
    }

    /** RP4: cerrar la garantía después del uso: devolverla o retenerla entera, con motivo. */
    public function closeDeposit(Request $request, Reservation $reservation, CloseReservationDeposit $close, DescribeUnits $units): RedirectResponse
    {
        $data = $request->validate([
            'outcome' => ['required', Rule::enum(DepositOutcome::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], ['outcome' => __('qué hacer con la garantía'), 'note' => __('motivo')]);
        $outcome = DepositOutcome::from($data['outcome']);
        $closed = $close->handle($reservation, $outcome, $data['note'] ?? null, $request->user()?->id);
        $unit = $units->handle([$reservation->unit_id])[$reservation->unit_id]['code'] ?? '';

        Inertia::flash('toast', ['type' => 'success', 'message' => match (true) {
            $outcome === DepositOutcome::Kept => __('Garantía retenida.'),
            $closed['amount'] > 0 => __('Garantía devuelta. Quedaron :amount a favor de :unit: registrá el reintegro desde su abono.', ['amount' => Money::format($closed['amount']), 'unit' => $unit]),
            default => __('Garantía cerrada. No estaba pagada: se anuló el cargo.'),
        }]);

        return back();
    }

    public function confirmPayment(Request $request, Reservation $reservation, ConfirmReservationPayment $confirm): RedirectResponse
    {
        $confirm->handle($reservation, $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Pago confirmado. La reserva quedó aprobada.')]);

        return back();
    }

    public function reject(Request $request, Reservation $reservation, DecideReservation $decide): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']], [], ['note' => __('motivo')]);
        $decide->handle($reservation, false, $request->user()?->id, trim((string) $data['note']));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Pedido rechazado. El horario quedó libre y le avisamos al residente.')]);

        return back();
    }
}
