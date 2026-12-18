<?php

declare(strict_types=1);

namespace App\Modules\Community\Support;

use App\Models\User;
use App\Modules\Community\Enums\AnnouncementAudience;
use App\Modules\Community\Models\Announcement;
use App\Modules\Tenancy\Actions\DescribeAudienceMember;
use App\Modules\Tenancy\Actions\ListAudience;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use Illuminate\Database\Eloquent\Builder;

/**
 * @internal I2: la audiencia de un comunicado, desde los dos lados. Las reglas (qué es "todos", qué
 * es un bloque) son de Tenancy: ListAudience da las personas y DescribeAudienceMember lo de una.
 */
final class Audience
{
    /**
     * Las personas a las que va (hoy).
     *
     * @return Builder<User>
     */
    public static function recipients(Announcement $announcement): Builder
    {
        $list = app(ListAudience::class);

        return match ($announcement->audience) {
            AnnouncementAudience::All => $list->handle(),
            AnnouncementAudience::Block => $list->handle(block: (string) $announcement->audience_value),
            AnnouncementAudience::Role => $list->handle(role: CondominiumRole::from((string) $announcement->audience_value)),
        };
    }

    /**
     * Los comunicados publicados que le llegan a una persona.
     *
     * @return Builder<Announcement>
     */
    public static function publishedFor(int $userId): Builder
    {
        $member = app(DescribeAudienceMember::class)->handle($userId);
        $roles = array_map(fn (CondominiumRole $role) => $role->value, $member['roles']);
        // "Todos" es todos menos mantenimiento: si no tiene otro rol, no le llega.
        $inAll = array_diff($roles, [CondominiumRole::Maintenance->value]) !== [];

        return Announcement::query()
            ->whereNotNull('published_at')
            ->where(function (Builder $query) use ($inAll, $roles, $member): void {
                $query->whereRaw('false')
                    ->when($inAll, fn (Builder $all) => $all->orWhere('audience', AnnouncementAudience::All->value))
                    ->when($roles !== [], fn (Builder $byRole) => $byRole->orWhere(fn (Builder $role) => $role
                        ->where('audience', AnnouncementAudience::Role->value)->whereIn('audience_value', $roles)))
                    ->when($member['blocks'] !== [], fn (Builder $byBlock) => $byBlock->orWhere(fn (Builder $block) => $block
                        ->where('audience', AnnouncementAudience::Block->value)->whereIn('audience_value', $member['blocks'])));
            });
    }

    /** Si le llega a esa persona (publicado y en su audiencia). */
    public static function reaches(Announcement $announcement, int $userId): bool
    {
        return self::publishedFor($userId)->whereKey($announcement->id)->exists();
    }

    /** Si puede leer comunicados en este condominio (tiene un rol que no es solo mantenimiento, o un bloque). */
    public static function canRead(int $userId): bool
    {
        $member = app(DescribeAudienceMember::class)->handle($userId);

        return array_diff(array_map(fn (CondominiumRole $role) => $role->value, $member['roles']), [CondominiumRole::Maintenance->value]) !== [];
    }
}
