<?php

declare(strict_types=1);

namespace App\Modules\Community\Models;

use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * MT1 (COM-04): una vivienda (asamblea) o una persona (informativa) que estuvo en la reunión.
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $meeting_id
 * @property int|null $unit_id
 * @property int|null $user_id
 * @property string $source joined (entró con «Unirme») o manual (la marcó la administración)
 * @property string|null $proxy quién la representó con poder
 * @property int|null $marked_by
 * @property Carbon|null $created_at
 */
final class MeetingAttendance extends Model
{
    use BelongsToCondominium;

    public const string JOINED = 'joined';

    public const string MANUAL = 'manual';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['meeting_id', 'unit_id', 'user_id', 'source', 'proxy', 'marked_by'];

    protected function casts(): array
    {
        return ['unit_id' => 'integer', 'user_id' => 'integer', 'marked_by' => 'integer'];
    }
}
