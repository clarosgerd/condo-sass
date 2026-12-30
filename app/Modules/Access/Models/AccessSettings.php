<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * FV1: ajustes de portería del condominio activo (una fila, o ninguna: valen los de por defecto).
 *
 * @property int $id
 * @property int $condominium_id
 * @property int $visit_photo_days a cuántos días se borran las fotos de las visitas
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class AccessSettings extends Model
{
    use Audited, BelongsToCondominium;

    /** La referencia de 02-arquitectura.md: 30 días. */
    public const int DEFAULT_PHOTO_DAYS = 30;

    public const int MAX_PHOTO_DAYS = 365;

    protected $fillable = ['visit_photo_days'];

    /** @var array<string, int> */
    protected $attributes = ['visit_photo_days' => self::DEFAULT_PHOTO_DAYS];

    protected function casts(): array
    {
        return ['visit_photo_days' => 'integer'];
    }

    /** Los del condominio activo; si nunca se guardaron, los de por defecto (sin guardar). */
    public static function current(): self
    {
        return self::query()->firstOrNew();
    }

    public function auditType(): string
    {
        return __('Ajustes de portería');
    }

    public function auditLabel(): string
    {
        return __('Fotos de visitas: :days días', ['days' => $this->visit_photo_days]);
    }
}
