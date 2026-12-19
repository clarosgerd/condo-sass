<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\NotificationType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * J2: la preferencia de una persona para un tipo de aviso.
 *
 * @property int $id
 * @property int $user_id
 * @property NotificationType $type
 * @property bool $mail
 * @property bool $push
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class NotificationPreference extends Model
{
    protected $fillable = ['user_id', 'type', 'mail', 'push'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => NotificationType::class,
            'mail' => 'boolean',
            'push' => 'boolean',
        ];
    }
}
