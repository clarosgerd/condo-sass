<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * WP1 (BIL-16): un recordatorio de deuda que la administración abrió en WhatsApp. No dice si se
 * envió: WhatsApp no lo cuenta.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $unit_id
 * @property int|null $recipient_id el responsable de pago al que se le escribió
 * @property int|null $sent_by
 * @property string $channel
 * @property string $phone
 * @property int $overdue lo vencido en ese momento, en centavos
 * @property int $debt la deuda total en ese momento, en centavos
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class PaymentReminder extends Model
{
    use BelongsToCondominium;

    protected $fillable = ['unit_id', 'recipient_id', 'sent_by', 'channel', 'phone', 'overdue', 'debt'];

    protected function casts(): array
    {
        return [
            'overdue' => 'integer',
            'debt' => 'integer',
        ];
    }
}
