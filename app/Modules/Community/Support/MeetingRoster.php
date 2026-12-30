<?php

declare(strict_types=1);

namespace App\Modules\Community\Support;

use App\Models\User;
use App\Modules\Community\Enums\MeetingAudience;
use App\Modules\Community\Enums\MeetingQuorumBasis;
use App\Modules\Community\Enums\PollMode;
use App\Modules\Community\Models\Meeting;
use App\Modules\Community\Models\MeetingAttendance;

/**
 * MT1 (COM-04): a quiénes se convoca y quién estuvo, con el mismo padrón de las votaciones
 * (PollElectorate). En una asamblea, por vivienda (sus propietarios vigentes); en una informativa,
 * por persona (los residentes vigentes).
 */
final class MeetingRoster
{
    public function __construct(private readonly PollElectorate $electorate) {}

    /**
     * Cuántos se convocan y cuánto pesan (en una asamblea, la suma de alícuotas).
     *
     * @return array{count: int, weight: float}
     */
    public function size(MeetingAudience $audience): array
    {
        return $this->electorate->size($audience->byUnit() ? PollMode::Aliquot : PollMode::People);
    }

    /**
     * Los ids de las personas convocadas: en una asamblea, los propietarios.
     *
     * @return list<int>
     */
    public function invitees(MeetingAudience $audience): array
    {
        return $this->electorate->voters($audience->byUnit() ? PollMode::Units : PollMode::People);
    }

    /**
     * Las viviendas por las que entra el usuario en una asamblea (es propietario vigente).
     *
     * @return list<array{id: int, code: string, aliquot: float}>
     */
    public function unitsOf(int $userId): array
    {
        return $this->electorate->unitsOf($userId);
    }

    /**
     * Las viviendas convocadas a una asamblea, con su alícuota.
     *
     * @return list<array{id: int, code: string, aliquot: float}>
     */
    public function unitsForRoster(): array
    {
        return $this->electorate->unitsForRoster();
    }

    public function isResident(int $userId): bool
    {
        return $this->electorate->isResident($userId);
    }

    /**
     * La asistencia: cada vivienda (o persona) convocada y si estuvo, cuánto suma y si llegó al
     * quórum. Los porcentajes son sobre lo que había al convocar.
     *
     * @return array{present: int, present_weight: float, eligible: int, eligible_weight: float, units_percent: float, aliquot_percent: float|null, quorum_reached: bool|null, list: list<array{key: string, label: string, present: bool, source: string|null, proxy: string|null, attendance_id: int|null}>}
     */
    public function attendance(Meeting $meeting): array
    {
        $rows = MeetingAttendance::query()->where('meeting_id', $meeting->id)->get();
        $eligible = (int) $meeting->eligible_count;
        $eligibleWeight = (float) $meeting->eligible_weight;

        if ($meeting->audience->byUnit()) {
            $byUnit = $rows->whereNotNull('unit_id')->keyBy('unit_id');
            $units = $this->electorate->unitsForRoster();
            $list = array_map(fn (array $unit): array => $this->row('unit:'.$unit['id'], $unit['code'], $byUnit->get($unit['id'])), $units);
            $presentWeight = array_sum(array_map(fn (array $unit): float => $byUnit->has($unit['id']) ? $unit['aliquot'] : 0.0, $units));
        } else {
            $byUser = $rows->whereNotNull('user_id')->keyBy('user_id');
            $people = User::query()->whereIn('id', $this->electorate->residents())->orderBy('name')->get(['id', 'name']);
            $list = array_values($people->map(fn (User $user): array => $this->row('user:'.$user->id, $user->name, $byUser->get($user->id)))->all());
            $presentWeight = (float) $byUser->count();
        }

        $present = count(array_filter($list, fn (array $row): bool => $row['present']));
        $unitsPercent = $eligible > 0 ? round($present / $eligible * 100, 2) : 0.0;
        $aliquotPercent = $meeting->audience->byUnit() && $eligibleWeight > 0 ? round($presentWeight / $eligibleWeight * 100, 2) : null;
        $basisPercent = $meeting->quorum_basis === MeetingQuorumBasis::Aliquot && $aliquotPercent !== null ? $aliquotPercent : $unitsPercent;

        return [
            'present' => $present,
            'present_weight' => round($presentWeight, 5),
            'eligible' => $eligible,
            'eligible_weight' => round($eligibleWeight, 5),
            'units_percent' => $unitsPercent,
            'aliquot_percent' => $aliquotPercent,
            'quorum_reached' => $meeting->audience->byUnit() && $meeting->quorum_percent !== null ? $basisPercent >= $meeting->quorum_percent : null,
            'list' => $list,
        ];
    }

    /**
     * @return array{key: string, label: string, present: bool, source: string|null, proxy: string|null, attendance_id: int|null}
     */
    private function row(string $key, string $label, ?MeetingAttendance $attendance): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'present' => $attendance !== null,
            'source' => $attendance?->source,
            'proxy' => $attendance?->proxy,
            'attendance_id' => $attendance?->id,
        ];
    }
}
