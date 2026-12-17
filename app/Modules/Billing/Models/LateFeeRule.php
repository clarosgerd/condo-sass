<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Modules\Billing\Enums\LateFeeType;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * H2 (BIL-12): regla de mora de una cuenta. Pasados los días de gracia desde el vencimiento, cada
 * cargo impago de la cuenta genera una multa, una sola vez, como cargo aparte en `fee_account`.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $account_id
 * @property int $fee_account_id
 * @property int $grace_days
 * @property LateFeeType $type
 * @property int $value fijo: centavos; porcentaje: centésimos de punto (250 = 2,5 %)
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Account $account
 * @property-read Account $feeAccount
 */
class LateFeeRule extends Model
{
    use Audited, BelongsToCondominium;

    /** 100 % en centésimos de punto. */
    public const int PERCENT_SCALE = 10_000;

    public const int MAX_GRACE_DAYS = 90;

    protected $fillable = ['account_id', 'fee_account_id', 'grace_days', 'type', 'value', 'is_active'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LateFeeType::class,
            'grace_days' => 'integer',
            'value' => 'integer',
            'is_active' => 'boolean',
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
     * @return BelongsTo<Account, $this>
     */
    public function feeAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'fee_account_id');
    }

    /** La multa de un cargo al que le falta cobrar $balance, redondeada al centavo. */
    public function feeFor(int $balance): int
    {
        return $this->type === LateFeeType::Fixed
            ? $this->value
            : intdiv($balance * $this->value + intdiv(self::PERCENT_SCALE, 2), self::PERCENT_SCALE);
    }

    public function auditType(): string
    {
        return __('Regla de mora');
    }

    public function auditLabel(): string
    {
        return $this->account->code;
    }
}
