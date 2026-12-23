<?php

declare(strict_types=1);

namespace App\Modules\Staff\Support;

use App\Modules\Staff\Models\StaffAttendance;
use App\Modules\Staff\Models\StaffMember;
use Carbon\CarbonImmutable;

/**
 * @internal PE3 (PER-05): lo que portería ve de una persona del personal al escanear su credencial:
 * cargo, turno de hoy y su última marca (para proponer entrada o salida). El paquete sin conexión lleva
 * lo mismo de todos los que trabajan hoy o trabajaron ayer (una salida pasada la medianoche).
 */
final class StaffGateRoster
{
    /** Hasta cuándo una entrada sin salida cuenta como "adentro". */
    public const int INSIDE_HOURS = 20;

    /**
     * @return list<array{id: int, name: string, position_label: string, credential_hash: string|null, expected: list<string>, last_kind: string|null, photo: bool}>
     */
    public static function today(): array
    {
        $today = StaffCalendar::today();
        $ids = array_values(array_unique([...StaffWorkplace::memberIds($today), ...StaffWorkplace::memberIds($today->subDay())]));
        $rows = collect(AttendanceDay::build($today)['rows']);
        $last = self::lastKinds($ids);

        return array_values(StaffMember::query()->whereIn('id', $ids)->where('is_active', true)->orderBy('name')->get()
            ->map(fn (StaffMember $member): array => self::row($member, $rows->where('member_id', $member->id)->all(), $last[$member->id] ?? null))
            ->all());
    }

    /**
     * @return array{id: int, name: string, position_label: string, credential_hash: string|null, expected: list<string>, last_kind: string|null, photo: bool}
     */
    public static function describe(StaffMember $member): array
    {
        $rows = collect(AttendanceDay::build(StaffCalendar::today())['rows'])->where('member_id', $member->id)->all();

        return self::row($member, $rows, self::lastKinds([$member->id])[$member->id] ?? null);
    }

    public static function worksNow(StaffMember $member): bool
    {
        $today = StaffCalendar::today();

        return StaffWorkplace::includes($member->id, $today) || StaffWorkplace::includes($member->id, $today->subDay());
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{id: int, name: string, position_label: string, credential_hash: string|null, expected: list<string>, last_kind: string|null, photo: bool}
     */
    private static function row(StaffMember $member, array $rows, ?string $lastKind): array
    {
        return [
            'id' => $member->id,
            'name' => $member->name,
            'position_label' => $member->position->label(),
            'credential_hash' => $member->credential_hash,
            'expected' => array_values(array_map(fn (array $row): string => $row['starts_at'].' a '.$row['ends_at'], $rows)),
            'last_kind' => $lastKind,
            'photo' => $member->photo_path !== null,
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private static function lastKinds(array $ids): array
    {
        $since = CarbonImmutable::now()->subHours(self::INSIDE_HOURS);
        $kinds = [];

        StaffAttendance::query()->valid()->whereIn('staff_member_id', $ids)->where('marked_at', '>=', $since)
            ->orderBy('marked_at')->orderBy('id')->get()
            ->each(function (StaffAttendance $mark) use (&$kinds): void {
                $kinds[$mark->staff_member_id] = $mark->kind->value;
            });

        return $kinds;
    }
}
