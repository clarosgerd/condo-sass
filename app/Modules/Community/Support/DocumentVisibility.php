<?php

declare(strict_types=1);

namespace App\Modules\Community\Support;

use App\Modules\Community\Models\Document;
use App\Modules\Tenancy\Actions\DescribeAudienceMember;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use Illuminate\Database\Eloquent\Builder;

/**
 * @internal I3: qué documentos ve una persona: los que tienen alguno de sus roles en el condominio.
 * La administración ve todos por su permiso (lo resuelve la Policy); mantenimiento no ve documentos
 * (01-producto §3).
 */
final class DocumentVisibility
{
    /** Los roles que se pueden elegir: ni administración (ve todos) ni mantenimiento. */
    public const array EXCLUDED = [CondominiumRole::Admin, CondominiumRole::Maintenance];

    /**
     * @return list<CondominiumRole>
     */
    public static function choosableRoles(): array
    {
        return array_values(array_filter(CondominiumRole::cases(), fn (CondominiumRole $role) => ! in_array($role, self::EXCLUDED, true)));
    }

    /**
     * @return Builder<Document>
     */
    public static function visibleTo(int $userId): Builder
    {
        $roles = self::rolesOf($userId);

        return Document::query()->where(function (Builder $query) use ($roles): void {
            $query->whereRaw('false');

            foreach ($roles as $role) {
                $query->orWhereJsonContains('roles', $role);
            }
        });
    }

    public static function sees(Document $document, int $userId): bool
    {
        return array_intersect($document->roles, self::rolesOf($userId)) !== [];
    }

    /**
     * Sus roles en el condominio activo que cuentan para los documentos.
     *
     * @return list<string>
     */
    private static function rolesOf(int $userId): array
    {
        $roles = app(DescribeAudienceMember::class)->handle($userId)['roles'];

        return array_values(array_map(
            fn (CondominiumRole $role) => $role->value,
            array_filter($roles, fn (CondominiumRole $role) => $role !== CondominiumRole::Maintenance),
        ));
    }
}
