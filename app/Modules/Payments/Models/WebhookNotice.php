<?php

declare(strict_types=1);

namespace App\Modules\Payments\Models;

use App\Modules\Payments\Enums\NoticeResult;
use App\Modules\Payments\Enums\ProviderKey;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * V3: un aviso del proveedor, tal como llegó. El cuerpo va cifrado porque puede traer datos de quien
 * pagó; el encabezado de autenticación no se guarda.
 *
 * @property int $id
 * @property ProviderKey $provider
 * @property int $intent_id
 * @property array<array-key, mixed> $body
 * @property NoticeResult $result
 * @property string|null $error
 * @property CarbonImmutable|null $processed_at
 */
class WebhookNotice extends Model
{
    protected $table = 'webhook_inbox';

    protected $fillable = ['provider', 'intent_id', 'body', 'result', 'error', 'processed_at'];

    protected $hidden = ['body'];

    protected function casts(): array
    {
        return ['provider' => ProviderKey::class, 'body' => 'encrypted:array', 'result' => NoticeResult::class, 'processed_at' => 'immutable_datetime'];
    }
}
