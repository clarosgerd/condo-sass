<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Models\User;
use App\Modules\Billing\Enums\BudgetStatus;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * PR1 (PRE-01, PRE-02): una versión del presupuesto de un año. Lo carga la administración, lo
 * aprueba u observa el directorio; uno aprobado se reformula como versión nueva y rige hasta que
 * esa se apruebe.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $year
 * @property int $version
 * @property BudgetStatus $status
 * @property string|null $notes
 * @property CarbonImmutable|null $submitted_at
 * @property int|null $submitted_by
 * @property string|null $observation
 * @property CarbonImmutable|null $observed_at
 * @property int|null $observed_by
 * @property CarbonImmutable|null $approved_at
 * @property int|null $approved_by
 * @property CarbonImmutable|null $superseded_at
 * @property int|null $document_id
 * @property CarbonImmutable|null $published_at
 * @property int|null $published_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, BudgetLine> $lines
 * @property-read User|null $submitter
 * @property-read User|null $observer
 * @property-read User|null $approver
 */
class Budget extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['year', 'version', 'status', 'notes'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'version' => 'integer',
            'status' => BudgetStatus::class,
            'submitted_at' => 'immutable_datetime',
            'observed_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'superseded_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', [BudgetStatus::Draft, BudgetStatus::Submitted, BudgetStatus::Observed]);
    }

    /**
     * Cuenta → doce montos (enero primero), en centavos.
     *
     * @return array<int, list<int>>
     */
    public function amounts(): array
    {
        $amounts = [];

        foreach ($this->lines as $line) {
            $amounts[$line->account_id][$line->month] = $line->amount;
        }

        return array_map(fn (array $months): array => array_map(fn (int $month): int => $months[$month] ?? 0, range(1, 12)), $amounts);
    }

    /**
     * @return HasMany<BudgetLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(BudgetLine::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function observer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'observed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function auditType(): string
    {
        return __('Presupuesto');
    }

    public function auditLabel(): string
    {
        return __(':year, versión :version', ['year' => $this->year, 'version' => $this->version]);
    }
}
