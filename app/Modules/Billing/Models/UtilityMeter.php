<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * SP5 (doc 22): el medidor de una vivienda para una cuenta de servicio, con la empresa y el número
 * de suministro de su aviso. Uno por vivienda y cuenta.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $account_id
 * @property int $unit_id
 * @property int|null $utility_provider_id
 * @property string|null $supply_number
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Account $account
 * @property-read UtilityProvider|null $provider
 */
class UtilityMeter extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['account_id', 'unit_id', 'utility_provider_id', 'supply_number', 'is_active'];

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * @return BelongsTo<UtilityProvider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(UtilityProvider::class, 'utility_provider_id');
    }

    public function auditType(): string
    {
        return __('Medidor');
    }

    public function auditLabel(): string
    {
        return $this->account->code.' '.($this->supply_number ?? '');
    }
}
