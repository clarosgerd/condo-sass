<?php

declare(strict_types=1);

namespace App\Modules\Community\Models;

use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * VT1 (COM-03): quién votó (la vivienda, o la persona en una encuesta). No dice qué: eso está en
 * PollVote, sin nada que los una.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $poll_id
 * @property int|null $unit_id
 * @property int|null $user_id
 * @property Carbon|null $created_at
 */
final class PollBallot extends Model
{
    use BelongsToCondominium;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['poll_id', 'unit_id', 'user_id'];
}
