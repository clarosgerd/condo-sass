<?php

declare(strict_types=1);

namespace App\Modules\Community\Models;

use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;

/**
 * VT1 (COM-03): una opción de una votación.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $poll_id
 * @property int $position
 * @property string $label
 */
final class PollOption extends Model
{
    use BelongsToCondominium;

    public $timestamps = false;

    protected $fillable = ['position', 'label'];
}
