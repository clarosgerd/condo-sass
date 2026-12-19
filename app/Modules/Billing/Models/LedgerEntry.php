<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Modules\Billing\Enums\LedgerDirection;
use App\Modules\Billing\Enums\LedgerSource;
use App\Modules\Billing\Exceptions\LedgerEntryImmutable;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * F1: asiento del libro de cobranza. Solo se inserta (con Actions\PostLedgerEntry o
 * Actions\ReverseLedgerEntry); editarlo o borrarlo lanza LedgerEntryImmutable, y la base lo rechaza
 * igual con un trigger.
 *
 * No usa Audited: el libro ya es el registro. Lo que se audita es la operación que lo genera (el
 * cargo, el abono o el reintegro).
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $unit_id
 * @property int $account_id
 * @property LedgerDirection $direction
 * @property int $amount centavos, siempre positivo
 * @property LedgerSource $source_type
 * @property int $source_id
 * @property int|null $reversal_of
 * @property string|null $description
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable|null $created_at
 * @property-read Account $account
 * @property-read LedgerEntry|null $reversed
 * @property-read LedgerEntry|null $reversal
 */
class LedgerEntry extends Model
{
    use BelongsToCondominium;

    public const UPDATED_AT = null;

    protected $fillable = ['unit_id', 'account_id', 'direction', 'amount', 'source_type', 'source_id', 'reversal_of', 'description', 'occurred_at'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LedgerEntryImmutable);
        static::deleting(fn () => throw new LedgerEntryImmutable);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direction' => LedgerDirection::class,
            'amount' => 'integer',
            'source_type' => LedgerSource::class,
            'source_id' => 'integer',
            'occurred_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * El asiento que este anula.
     *
     * @return BelongsTo<LedgerEntry, $this>
     */
    public function reversed(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of');
    }

    /**
     * El contra-asiento que anula a este, si existe.
     *
     * @return HasOne<LedgerEntry, $this>
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of');
    }

    /** Importe con signo, visto desde la vivienda: positivo si suma deuda. */
    public function signedAmount(): int
    {
        return $this->direction === LedgerDirection::Debit ? $this->amount : -$this->amount;
    }
}
