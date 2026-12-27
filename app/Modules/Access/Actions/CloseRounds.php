<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Enums\RoundStatus;
use App\Modules\Access\Models\RoundCheckpoint;
use App\Modules\Access\Models\RoundResult;
use App\Modules\Access\Models\RoundSchedule;
use App\Modules\Access\Notifications\RoundMissed;
use App\Modules\Access\Support\RoundSlots;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\ListMembersWithPermission;
use App\Modules\Tenancy\Authorization\Permission;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

/**
 * RD1 (ACC-17): cierra las vueltas que ya terminaron en el condominio activo (las de los últimos dos
 * días que no tengan resultado) y le avisa a la administración (access.manage) de cada una que no se
 * hizo. Las vueltas de antes de crear la ronda no cuentan. Idempotente: cada vuelta se cierra una vez.
 */
final class CloseRounds
{
    private const int LOOKBACK_DAYS = 2;

    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly ListMembersWithPermission $members,
    ) {}

    /**
     * @return array{closed: int, missed: int}
     */
    public function handle(?CarbonImmutable $now = null): array
    {
        $place = $this->condominium->handle();
        $now = ($now ?? CarbonImmutable::now())->utc();
        $local = $now->setTimezone($place['timezone']);
        $names = RoundCheckpoint::query()->where('is_active', true)->pluck('name', 'id')->all();
        $closed = 0;
        $missed = [];

        foreach (RoundSchedule::query()->where('is_active', true)->orderBy('id')->get() as $schedule) {
            $since = CarbonImmutable::instance($schedule->created_at ?? $now)->utc();
            $done = RoundResult::query()->where('schedule_id', $schedule->id)
                ->where('slot_start', '>=', $now->subDays(self::LOOKBACK_DAYS + 1))
                ->pluck('slot_start')->map(fn ($at): string => CarbonImmutable::instance($at)->utc()->toIso8601String())->all();

            foreach (RoundSlots::between($schedule, $local->subDays(self::LOOKBACK_DAYS), $local, $place['timezone']) as $slot) {
                if ($slot['end']->greaterThan($now) || $slot['start']->lessThan($since) || in_array($slot['start']->toIso8601String(), $done, true)) {
                    continue;
                }

                $progress = RoundSlots::progress($schedule, $slot['start'], $slot['end'], $names);

                if ($progress['expected'] === 0) {
                    continue;
                }

                $result = RoundResult::query()->create([
                    'schedule_id' => $schedule->id,
                    'slot_start' => $slot['start'],
                    'slot_end' => $slot['end'],
                    'status' => $progress['status'],
                    'expected' => $progress['expected'],
                    'done' => $progress['done'],
                    'missing' => $progress['missing'],
                ]);
                $closed++;

                if ($progress['status'] === RoundStatus::Missed) {
                    $missed[] = [$result, $schedule];
                }
            }
        }

        $this->notify($missed, $place['name'], $place['timezone']);

        return ['closed' => $closed, 'missed' => count($missed)];
    }

    /**
     * @param  list<array{0: RoundResult, 1: RoundSchedule}>  $missed
     */
    private function notify(array $missed, string $condominium, string $timezone): void
    {
        if ($missed === []) {
            return;
        }

        $recipients = $this->members->handle(Permission::AccessManage)->get();

        foreach ($missed as [$result, $schedule]) {
            $from = CarbonImmutable::instance($result->slot_start)->setTimezone($timezone);
            $to = CarbonImmutable::instance($result->slot_end)->setTimezone($timezone);

            Notification::send($recipients, new RoundMissed(
                $condominium,
                $schedule->name,
                $from->format('d/m H:i').'–'.$to->format('H:i'),
                route('condominium.access.rounds.index', ['date' => $from->toDateString()]),
            ));
            $result->forceFill(['notified_at' => now()])->save();
        }
    }
}
