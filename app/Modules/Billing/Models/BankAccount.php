<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * G3: la cuenta bancaria del condominio, la que ven los residentes para transferir o depositar. Una
 * por condominio.
 *
 * @property int $id
 * @property int $condominium_id
 * @property string $bank_name
 * @property string|null $account_type
 * @property string $account_number
 * @property string $holder_name
 * @property string|null $holder_document
 * @property string|null $instructions
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class BankAccount extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['bank_name', 'account_type', 'account_number', 'holder_name', 'holder_document', 'instructions'];

    /**
     * @return array{bank_name: string, account_type: string|null, account_number: string, holder_name: string, holder_document: string|null, instructions: string|null}
     */
    public function present(): array
    {
        return [
            'bank_name' => $this->bank_name,
            'account_type' => $this->account_type,
            'account_number' => $this->account_number,
            'holder_name' => $this->holder_name,
            'holder_document' => $this->holder_document,
            'instructions' => $this->instructions,
        ];
    }

    public function auditType(): string
    {
        return __('Cuenta bancaria');
    }

    public function auditLabel(): string
    {
        return $this->bank_name.' '.$this->account_number;
    }
}
