<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Modules\Billing\Enums\ExpenseMethod;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * EG2 (EGR-04): un gasto fijo del condominio (el sueldo de portería, la limpieza, la luz). Propone la
 * cuenta, el proveedor, el monto y el día del mes; cada mes la administración lo revisa y lo carga
 * como egreso. Uno inactivo no se propone.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $account_id
 * @property int|null $supplier_id
 * @property int|null $staff_member_id RE5 (PER-10): la persona del personal, si es su sueldo
 * @property string $description
 * @property int $amount centavos
 * @property ExpenseMethod $method
 * @property int $day día del mes (si el mes es más corto, el último)
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Account $account
 * @property-read Supplier|null $supplier
 */
class ExpenseTemplate extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['account_id', 'supplier_id', 'staff_member_id', 'description', 'amount', 'method', 'day', 'is_active'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'method' => ExpenseMethod::class,
            'day' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** El día de este gasto en el mes (el último, si el mes es más corto). */
    public function dateIn(CarbonImmutable $month): CarbonImmutable
    {
        return $month->startOfMonth()->setDay(min($this->day, $month->daysInMonth));
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'template_id');
    }

    public function auditType(): string
    {
        return __('Gasto fijo');
    }

    public function auditLabel(): string
    {
        return $this->description;
    }
}
