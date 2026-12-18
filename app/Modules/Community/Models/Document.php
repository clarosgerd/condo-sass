<?php

declare(strict_types=1);

namespace App\Modules\Community\Models;

use App\Models\User;
use App\Modules\Community\Enums\DocumentCategory;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Shared\Audit\Audited;
use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * I3 (COM-02): un documento del condominio, visible para los roles elegidos.
 *
 * @property int $id
 * @property int $condominium_id
 * @property string $title
 * @property DocumentCategory $category
 * @property list<string> $roles valores de CondominiumRole
 * @property string $file_path en el disco privado
 * @property string $file_name el nombre original
 * @property string $mime_type
 * @property int $file_size bytes
 * @property int|null $uploaded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $uploader
 */
class Document extends Model
{
    use Audited, BelongsToCondominium;

    protected $fillable = ['title', 'category', 'roles', 'file_path', 'file_name', 'mime_type', 'file_size', 'uploaded_by'];

    /** No se audita la ruta interna del archivo. */
    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return [
            'category' => DocumentCategory::class,
            'roles' => 'array',
            'file_size' => 'integer',
        ];
    }

    /**
     * Los roles que lo ven, con su nombre, en el orden del catálogo.
     *
     * @return list<CondominiumRole>
     */
    public function visibleRoles(): array
    {
        return array_values(array_filter(CondominiumRole::cases(), fn (CondominiumRole $role) => in_array($role->value, $this->roles, true)));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function auditType(): string
    {
        return __('Documento');
    }

    public function auditLabel(): string
    {
        return $this->title;
    }
}
