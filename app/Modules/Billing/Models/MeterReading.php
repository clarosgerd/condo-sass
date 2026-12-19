<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * F4 (BIL-05): lectura de medidor de una vivienda en un mes, para una cuenta por consumo (agua).
 * Las lecturas van en texto con 3 decimales, como las guarda la base (sin float).
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $account_id
 * @property int $unit_id
 * @property CarbonImmutable $period primer día del mes
 * @property string $previous
 * @property string $current
 * @property int|null $charge_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Account $account
 * @property-read Charge|null $charge
 */
class MeterReading extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['account_id', 'unit_id', 'period', 'previous', 'current', 'charge_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period' => 'immutable_date',
            'previous' => 'decimal:3',
            'current' => 'decimal:3',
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
     * @return BelongsTo<Charge, $this>
     */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(Charge::class);
    }

    public function auditType(): string
    {
        return __('Lectura');
    }

    public function auditLabel(): string
    {
        return $this->account->code.' '.$this->period->format('m/Y');
    }
}
