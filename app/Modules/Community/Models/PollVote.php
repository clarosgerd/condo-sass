<?php

declare(strict_types=1);

namespace App\Modules\Community\Models;

use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * VT1 (COM-03): un voto contado, sin quién ni cuándo (el voto es secreto). El id es un uuid al azar
 * para que el orden no lo una con PollBallot.
 *
 * @property string $id
 * @property int $condominium_id
 * @property int $poll_id
 * @property int $poll_option_id
 * @property string $weight
 */
final class PollVote extends Model
{
    use BelongsToCondominium, HasUuids;

    public $timestamps = false;

    protected $fillable = ['poll_id', 'poll_option_id', 'weight'];

    /** Al azar (v4), no ordenado por tiempo como el uuid7 por defecto. */
    public function newUniqueId(): string
    {
        return (string) Str::uuid();
    }
}
