<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Models\User;
use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Enums\LedgerSource;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * F2 (BIL-03): lo que debe una vivienda por una cuenta en un período. El monto se copia de la
 * tarifa al generarse: cambiar la tarifa después no lo altera. Cada cargo tiene su débito en el libro.
 *
 * La vivienda va por id: Billing no lee la tabla de Tenancy (los datos para mostrarla salen de
 * Tenancy\Actions\DescribeUnits).
 *
 * @property int $id
 * @property int $condominium_id
 * @property int|null $charge_batch_id null en los cargos individuales (F3: multa, cargo especial)
 * @property int $unit_id
 * @property int $account_id
 * @property CarbonImmutable $period primer día del mes
 * @property string $concept
 * @property int $amount centavos
 * @property CarbonImmutable $due_date
 * @property ChargeStatus $status
 * @property bool $extraordinary PL1: salió de una emisión extraordinaria
 * @property int $paid_amount centavos cobrados (F5; lo mueven los abonos de G1)
 * @property CarbonImmutable|null $voided_at F3
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Account $account
 * @property-read ChargeBatch|null $batch
 * @property-read User|null $voider
 * @property-read MeterReading|null $reading SP5: la lectura que lo generó, si es de consumo
 */
class Charge extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['charge_batch_id', 'unit_id', 'account_id', 'period', 'concept', 'amount', 'due_date', 'status', 'voided_at', 'voided_by', 'void_reason', 'extraordinary'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending', 'paid_amount' => 0, 'extraordinary' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period' => 'immutable_date',
            'amount' => 'integer',
            'paid_amount' => 'integer',
            'extraordinary' => 'boolean',
            'due_date' => 'immutable_date',
            'status' => ChargeStatus::class,
            'voided_at' => 'immutable_datetime',
        ];
    }

    /**
     * SP5: la lectura de medidor que generó el cargo (consumos y servicios).
     *
     * @return HasOne<MeterReading, $this>
     */
    public function reading(): HasOne
    {
        return $this->hasOne(MeterReading::class);
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * @return BelongsTo<ChargeBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ChargeBatch::class, 'charge_batch_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * Asientos del cargo en el libro: el débito y, si se anuló, su contra-asiento.
     *
     * @return HasMany<LedgerEntry, $this>
     */
    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class, 'source_id')->where('source_type', LedgerSource::Charge);
    }

    /** Lo que falta cobrar del cargo, en centavos. */
    public function balance(): int
    {
        return $this->amount - $this->paid_amount;
    }

    public function isIndividual(): bool
    {
        return $this->charge_batch_id === null;
    }

    public function auditType(): string
    {
        return __('Cargo');
    }

    public function auditLabel(): string
    {
        return $this->concept;
    }
}
