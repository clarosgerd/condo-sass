<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Models\User;
use App\Modules\Billing\Enums\ExpenseMethod;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * EG1 (EGR-01, BIL-17): un gasto del condominio, en una cuenta de egreso. No es de una vivienda, así
 * que no pasa por el libro por vivienda. No se edita ni se borra: un error se corrige anulándolo
 * con motivo (EGR-03) y cargándolo de nuevo.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $number correlativo del condominio
 * @property int $account_id
 * @property int|null $supplier_id
 * @property int|null $template_id EG2: el gasto fijo del que salió
 * @property CarbonImmutable|null $period EG2: el mes del gasto fijo (primer día)
 * @property int|null $task_id RE5 (EGR-06): la tarea de mantenimiento a la que se aplicó
 * @property int|null $staff_member_id RE5 (PER-10): la persona del personal, si es su sueldo
 * @property CarbonImmutable $spent_on
 * @property string $description
 * @property int $amount centavos
 * @property ExpenseMethod $method
 * @property string|null $reference
 * @property string|null $invoice_number
 * @property string|null $invoice_nit
 * @property string|null $invoice_authorization código de autorización o CUF
 * @property string|null $receipt_path comprobante, en el disco privado
 * @property string|null $receipt_name nombre original del comprobante
 * @property int|null $recorded_by
 * @property CarbonImmutable|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Account $account
 * @property-read Supplier|null $supplier
 * @property-read ExpenseTemplate|null $template
 * @property int $treasury_id
 * @property-read Treasury $treasury
 * @property int|null $fund_id
 * @property-read Fund|null $fund
 * @property-read User|null $recorder
 * @property-read User|null $voider
 */
class Expense extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['treasury_id', 'fund_id',
        'number', 'account_id', 'supplier_id', 'template_id', 'period', 'task_id', 'staff_member_id', 'spent_on', 'description', 'amount', 'method', 'reference',
        'invoice_number', 'invoice_nit', 'invoice_authorization', 'receipt_path', 'receipt_name', 'recorded_by',
        'voided_at', 'voided_by', 'void_reason',
    ];

    /**
     * El comprobante no va a la auditoría: es una ruta interna.
     *
     * @var list<string>
     */
    protected array $auditExcept = ['receipt_path'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'amount' => 'integer',
            'method' => ExpenseMethod::class,
            'spent_on' => 'immutable_date',
            'period' => 'immutable_date',
            'voided_at' => 'immutable_datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    public function isVoid(): bool
    {
        return $this->voided_at !== null;
    }

    /** 12 → "E-0012". */
    public function label(): string
    {
        return 'E-'.str_pad((string) $this->number, 4, '0', STR_PAD_LEFT);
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
     * @return BelongsTo<ExpenseTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(ExpenseTemplate::class, 'template_id');
    }

    /**
     * FO1: el fondo con el que se pagó, si salió de uno.
     *
     * @return BelongsTo<Fund, $this>
     */
    public function fund(): BelongsTo
    {
        return $this->belongsTo(Fund::class);
    }

    /**
     * CJ1: la caja por donde entró o salió la plata.
     *
     * @return BelongsTo<Treasury, $this>
     */
    public function treasury(): BelongsTo
    {
        return $this->belongsTo(Treasury::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function auditType(): string
    {
        return __('Egreso');
    }

    public function auditLabel(): string
    {
        return $this->label().' · '.$this->description;
    }
}
