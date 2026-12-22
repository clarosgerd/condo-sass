<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Models;

use App\Models\User;
use App\Modules\Billing\Models\Charge;
use App\Modules\Reservations\Enums\DepositOutcome;
use App\Modules\Reservations\Enums\ReservationStatus;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * RS2 (RES-03): una reserva de un área para una vivienda, en [starts_at, ends_at).
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $amenity_id
 * @property int $unit_id
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property ReservationStatus $status
 * @property string|null $note
 * @property int|null $requested_by
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property bool $by_administration
 * @property int $price
 * @property int $booking_amount
 * @property int $deposit
 * @property int $balance_due_days
 * @property int $refund_notice_days
 * @property int|null $payment_confirmed_by
 * @property Carbon|null $payment_confirmed_at
 * @property bool $no_charge
 * @property int|null $booking_charge_id
 * @property int|null $balance_charge_id
 * @property int|null $deposit_charge_id
 * @property int $refunded_amount
 * @property int $kept_amount
 * @property DepositOutcome|null $deposit_outcome
 * @property string|null $deposit_note
 * @property int|null $deposit_closed_by
 * @property Carbon|null $deposit_closed_at
 * @property Carbon|null $reminded_at
 * @property Carbon|null $payment_reminded_at
 * @property-read Charge|null $bookingCharge
 * @property-read Charge|null $balanceCharge
 * @property-read Charge|null $depositCharge
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Amenity $amenity
 * @property-read User|null $requester
 */
final class Reservation extends Model
{
    use Audited, BelongsToCondominium;

    /** Los mismos valores que pone la base, para que una reserva recién creada los tenga. */
    protected $attributes = ['refunded_amount' => 0, 'kept_amount' => 0];

    protected $fillable = [
        'amenity_id', 'unit_id', 'starts_at', 'ends_at', 'status', 'note', 'requested_by', 'decided_by',
        'decided_at', 'decision_note', 'by_administration', 'price', 'booking_amount', 'deposit',
        'balance_due_days', 'refund_notice_days', 'payment_confirmed_by', 'payment_confirmed_at', 'no_charge', 'refunded_amount', 'kept_amount',
        'deposit_outcome', 'deposit_note', 'deposit_closed_by', 'deposit_closed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'decided_at' => 'datetime',
            'by_administration' => 'boolean',
            'price' => 'integer',
            'booking_amount' => 'integer',
            'deposit' => 'integer',
            'balance_due_days' => 'integer',
            'refund_notice_days' => 'integer',
            'payment_confirmed_at' => 'datetime',
            'no_charge' => 'boolean',
            'refunded_amount' => 'integer',
            'kept_amount' => 'integer',
            'deposit_outcome' => DepositOutcome::class,
            'deposit_closed_at' => 'datetime',
            'reminded_at' => 'datetime',
            'payment_reminded_at' => 'datetime',
            'status' => ReservationStatus::class,
        ];
    }

    /** @return BelongsTo<Amenity, $this> */
    public function amenity(): BelongsTo
    {
        return $this->belongsTo(Amenity::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<Charge, $this> */
    public function bookingCharge(): BelongsTo
    {
        return $this->belongsTo(Charge::class, 'booking_charge_id');
    }

    /** @return BelongsTo<Charge, $this> */
    public function balanceCharge(): BelongsTo
    {
        return $this->belongsTo(Charge::class, 'balance_charge_id');
    }

    /** @return BelongsTo<Charge, $this> */
    public function depositCharge(): BelongsTo
    {
        return $this->belongsTo(Charge::class, 'deposit_charge_id');
    }

    /** RP1: tiene algo para pagar (uso o garantía). */
    public function charges(): bool
    {
        return $this->price > 0 || $this->deposit > 0;
    }

    /** RP1: lo que se paga para confirmarla: la reserva del precio, o la garantía si el uso es gratis. */
    public function amountToConfirm(): int
    {
        return $this->price > 0 ? $this->booking_amount : $this->deposit;
    }

    /** RP1: las que esperan el pago y todavía no terminaron. */
    public static function awaitingPayment(): int
    {
        return self::query()->where('status', ReservationStatus::AwaitingPayment)->where('ends_at', '>', now())->count();
    }

    /** RP4: la garantía se cierra después del uso, en una reserva aprobada que la tiene. */
    public function depositToClose(): bool
    {
        return $this->status === ReservationStatus::Approved && $this->deposit_charge_id !== null
            && $this->deposit_outcome === null && ! $this->ends_at->isFuture();
    }

    /** RP4: cuántas garantías esperan que la administración las cierre. */
    public static function depositsToClose(): int
    {
        return self::query()->depositPending()->count();
    }

    /**
     * RP4: las que ya se usaron y tienen la garantía sin cerrar.
     *
     * @param  Builder<self>  $query
     */
    public function scopeDepositPending(Builder $query): void
    {
        $query->where('status', ReservationStatus::Approved)->whereNotNull('deposit_charge_id')
            ->whereNull('deposit_outcome')->where('ends_at', '<=', now());
    }

    /** RS4: los pedidos que esperan respuesta de la administración y todavía no empezaron. */
    public static function awaitingDecision(): int
    {
        return self::query()->where('status', ReservationStatus::Pending)->where('starts_at', '>', now())->count();
    }

    /**
     * Las que ocupan el horario (pendientes, esperando pago y aprobadas).
     *
     * @param  Builder<self>  $query
     */
    public function scopeHolding(Builder $query): void
    {
        $query->whereIn('status', ReservationStatus::holding());
    }

    /**
     * Las que se cruzan con [start, end).
     *
     * @param  Builder<self>  $query
     */
    public function scopeOverlapping(Builder $query, \DateTimeInterface $start, \DateTimeInterface $end): void
    {
        $query->where('starts_at', '<', $end)->where('ends_at', '>', $start);
    }

    public function auditType(): string
    {
        return __('Reserva');
    }

    public function auditLabel(): string
    {
        return $this->amenity->name.' · '.$this->starts_at->toDateString();
    }
}
