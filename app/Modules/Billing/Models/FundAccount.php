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
 * FO1 (FON-02): una cuenta de ingreso que alimenta un fondo: lo que los abonos pagan de sus cargos
 * desde `since` (incluido) y hasta antes de `until` entra al fondo.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $fund_id
 * @property int $account_id
 * @property CarbonImmutable $since
 * @property CarbonImmutable|null $until
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Fund $fund
 * @property-read Account $account
 */
class FundAccount extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['fund_id', 'account_id', 'since', 'until'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'since' => 'immutable_date',
            'until' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<Fund, $this>
     */
    public function fund(): BelongsTo
    {
        return $this->belongsTo(Fund::class);
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function auditType(): string
    {
        return __('Cuenta de un fondo');
    }

    public function auditLabel(): string
    {
        return $this->since->format('d/m/Y');
    }
}
