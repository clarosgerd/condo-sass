<?php

declare(strict_types=1);

namespace App\Modules\Payments\Models;

use App\Modules\Payments\Enums\ProviderKey;
use App\Modules\Payments\Models\Concerns\HasPaymentOwner;
use App\Shared\Audit\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * V1 (PAY-01): la cuenta con la que cobra un condominio o la plataforma. Las credenciales se guardan
 * cifradas y no salen en respuestas, en logs ni en la auditoría.
 *
 * @property int $id
 * @property int|null $condominium_id
 * @property bool $is_platform
 * @property ProviderKey $provider
 * @property array<string, string> $credentials
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PaymentAccount extends Model
{
    use Audited, HasPaymentOwner;

    protected $fillable = ['provider', 'credentials', 'is_active'];

    protected $hidden = ['credentials'];

    /** @var list<string> */
    protected array $auditExcept = ['credentials'];

    protected function casts(): array
    {
        return ['provider' => ProviderKey::class, 'credentials' => 'encrypted:array', 'is_active' => 'boolean', 'is_platform' => 'boolean'];
    }

    public function auditType(): string
    {
        return __('Cuenta de cobro por QR');
    }

    public function auditLabel(): string
    {
        return $this->provider->label();
    }
}
