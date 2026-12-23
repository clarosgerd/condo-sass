<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Models\User;
use App\Modules\Staff\Models\StaffAlert;
use App\Modules\Staff\Notifications\StaffNotice;
use App\Modules\Staff\Support\StaffCalendar;
use App\Modules\Staff\Support\StaffCoverage;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListMembersWithPermission;
use App\Modules\Tenancy\Actions\ListOrganizationManagers;
use App\Modules\Tenancy\Authorization\Permission;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

/**
 * PE4 (PER-09): avisa de los turnos de hoy del condominio activo que quedaron sin cubrir, a su
 * administración (staff.manage) y a quienes responden por la administradora.
 *
 * - Ausente (no marcó la entrada pasada la tolerancia): en cuanto pasa.
 * - Falta sin reemplazo: NOTICE_BEFORE minutos antes de que empiece, para buscar quién cubra.
 * - Cada turno se avisa una vez (`staff_alerts`).
 */
final class NotifyUncoveredShifts
{
    public const int NOTICE_BEFORE = 60;

    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly ListMembersWithPermission $members,
        private readonly ListOrganizationManagers $managers,
    ) {}

    /** @return int cuántos turnos avisó */
    public function handle(): int
    {
        $midnight = CarbonImmutable::parse(StaffCalendar::today()->toDateString(), StaffCalendar::TIMEZONE);
        $now = (int) floor((CarbonImmutable::now()->getTimestamp() - $midnight->getTimestamp()) / 60);
        $due = array_values(array_filter(StaffCoverage::today()['uncovered'], function (array $row) use ($now): bool {
            [$hours, $minutes] = array_map('intval', explode(':', (string) $row['starts_at']));

            return $row['status'] === 'absent' || $now >= $hours * 60 + $minutes - self::NOTICE_BEFORE;
        }));
        $sent = StaffAlert::query()->whereIn('slot_key', array_column($due, 'key'))->pluck('slot_key')->all();
        $new = array_values(array_filter($due, fn (array $row): bool => ! in_array($row['key'], $sent, true)));

        if ($new === []) {
            return 0;
        }

        foreach ($new as $row) {
            $alert = new StaffAlert;
            $alert->forceFill(['slot_key' => $row['key']])->save();
        }

        $condominium = $this->condominium->handle();
        $users = $this->members->handle(Permission::StaffManage)->get()
            ->merge($this->managers->handle($condominium['organization_id']))
            ->unique(fn (User $user): int => $user->id)->values();

        Notification::send($users, new StaffNotice(
            __(':condominium: turnos sin cubrir', ['condominium' => $condominium['name']]),
            array_map(fn (array $row): string => $row['status'] === 'absent'
                ? __(':name no marcó la entrada del turno de :from a :to.', ['name' => $row['name'], 'from' => $row['starts_at'], 'to' => $row['ends_at']])
                : __(':name falta (:reason) y nadie cubre su turno de :from a :to.', ['name' => $row['name'], 'reason' => mb_strtolower((string) $row['absence']), 'from' => $row['starts_at'], 'to' => $row['ends_at']]),
                $new),
            __('Ver la asistencia'),
            route('condominium.staff.attendance'),
        ));

        return count($new);
    }
}
