<?php

declare(strict_types=1);

namespace App\Modules\Community\Models;

use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Un mensaje común para mandar por WhatsApp. Lo que va entre corchetes se completa al usarlo.
 *
 * @property int $id
 * @property int $condominium_id
 * @property string|null $key el que usa el sistema (WP1: debt_reminder); los demás, null
 * @property string $topic
 * @property string $title
 * @property string $body
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class MessageTemplate extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['key', 'topic', 'title', 'body'];

    public function auditType(): string
    {
        return __('Mensaje para WhatsApp');
    }

    public function auditLabel(): string
    {
        return $this->topic.' · '.$this->title;
    }
}
