<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Models\User;
use App\Modules\Billing\Enums\UtilityBillStatus;
use App\Modules\Tenancy\Models\Unit;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * SP6 (doc 22): una factura o aviso de servicio subido, con lo que se leyó. Los datos sugeridos no
 * cobran nada: al verificarla se crean la lectura y el cargo (ImportConsumption).
 *
 * @property int $id
 * @property int $condominium_id
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property int $size
 * @property UtilityBillStatus $status
 * @property string|null $method native_pdf, ai o manual
 * @property string|null $error
 * @property array<string, mixed>|null $extracted lo que devolvió la lectura, tal cual
 * @property int|null $utility_provider_id
 * @property int|null $account_id
 * @property int|null $unit_id
 * @property string|null $supply_number
 * @property Carbon|null $period
 * @property string|null $previous
 * @property string|null $current
 * @property int|null $amount centavos
 * @property Carbon|null $due_date
 * @property int|null $charge_id
 * @property int|null $uploaded_by
 * @property int|null $verified_by
 * @property Carbon|null $verified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read UtilityProvider|null $provider
 * @property-read Account|null $account
 * @property-read Unit|null $unit
 * @property-read User|null $uploader
 */
class UtilityBill extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = [
        'path', 'original_name', 'mime', 'size', 'status', 'method', 'error', 'extracted', 'utility_provider_id',
        'account_id', 'unit_id', 'supply_number', 'period', 'previous', 'current', 'amount', 'due_date', 'uploaded_by',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => UtilityBillStatus::class,
            'extracted' => 'array',
            'size' => 'integer',
            'amount' => 'integer',
            'period' => 'date',
            'due_date' => 'date',
            'verified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<UtilityProvider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(UtilityProvider::class, 'utility_provider_id');
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function auditType(): string
    {
        return 'Factura de servicio';
    }

    public function auditLabel(): string
    {
        return $this->original_name;
    }
}
