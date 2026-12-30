<?php

declare(strict_types=1);

namespace App\Modules\Support\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SP1 (PLT-08): una captura o un PDF de un mensaje, en el disco privado.
 *
 * @property int $id
 * @property int $message_id
 * @property string $path
 * @property string $name
 * @property string $mime
 * @property int $size bytes
 * @property CarbonInterface $created_at
 * @property-read SupportMessage $message
 */
final class SupportAttachment extends Model
{
    public const ?string UPDATED_AT = null;

    protected $fillable = ['message_id', 'path', 'name', 'mime', 'size'];

    /** @var list<string> */
    protected $hidden = ['path'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['message_id' => 'integer', 'size' => 'integer'];
    }

    /**
     * @return BelongsTo<SupportMessage, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(SupportMessage::class, 'message_id');
    }
}
