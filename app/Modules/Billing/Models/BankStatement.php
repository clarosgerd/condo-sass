<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Models\User;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * CO1 (CON-01): un extracto del banco importado para una cuenta bancaria: el rango de fechas, el
 * saldo inicial y final que dice el banco y el archivo. Sus líneas son las que entraron por él (las
 * que ya estaban de un extracto anterior no se repiten).
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $treasury_id
 * @property CarbonImmutable $period_from
 * @property CarbonImmutable $period_to
 * @property int $opening_balance
 * @property int $closing_balance
 * @property int $movements_total
 * @property string $file_path
 * @property string $file_name
 * @property int $rows_read
 * @property int $duplicates
 * @property int|null $imported_by
 * @property CarbonImmutable|null $closed_at
 * @property int|null $closed_by
 * @property array<string, mixed>|null $reconciliation
 * @property CarbonImmutable|null $reopened_at
 * @property int|null $reopened_by
 * @property string|null $reopen_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Treasury $treasury
 * @property-read User|null $importer
 * @property-read User|null $closer
 * @property-read Collection<int, BankStatementLine> $lines
 */
class BankStatement extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['treasury_id', 'period_from', 'period_to', 'opening_balance', 'closing_balance', 'movements_total', 'file_path', 'file_name', 'rows_read', 'duplicates', 'imported_by', 'closed_at', 'closed_by', 'reconciliation', 'reopened_at', 'reopened_by', 'reopen_reason'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_from' => 'immutable_date',
            'period_to' => 'immutable_date',
            'opening_balance' => 'integer',
            'closing_balance' => 'integer',
            'movements_total' => 'integer',
            'rows_read' => 'integer',
            'duplicates' => 'integer',
            'closed_at' => 'immutable_datetime',
            'reconciliation' => 'array',
            'reopened_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Treasury, $this>
     */
    public function treasury(): BelongsTo
    {
        return $this->belongsTo(Treasury::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function importer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    /**
     * @return HasMany<BankStatementLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(BankStatementLine::class);
    }

    public function auditType(): string
    {
        return __('Extracto del banco');
    }

    public function auditLabel(): string
    {
        return $this->period_from->format('d/m/Y').' – '.$this->period_to->format('d/m/Y');
    }
}
