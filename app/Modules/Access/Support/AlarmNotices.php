<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use App\Models\User;
use App\Modules\Access\Models\Alarm;
use App\Modules\Access\Notifications\AlarmNotice;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListMembersWithPermission;
use App\Modules\Tenancy\Authorization\Permission;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\Notification;

/**
 * AL1 (ACC-18): a quién le avisa cada paso de una alarma. Portería y la administración
 * (alarms.respond) se enteran cuando se activa o se cancela; quien la activó, cuando la toman y
 * cuando la cierran. Los avisos de una misma alarma se reemplazan en el teléfono.
 */
final class AlarmNotices
{
    public function __construct(
        private readonly DescribeActiveCondominium $condominium,
        private readonly ListMembersWithPermission $members,
        private readonly DescribeUnits $units,
    ) {}

    public function raised(Alarm $alarm): void
    {
        $this->toResponders($alarm, (string) __('Alarma: :type', ['type' => $alarm->type->label()]), array_values(array_filter([
            $this->where($alarm).' · '.($alarm->user->name ?? __('Sin nombre')),
            $alarm->note,
            (string) __('Activada a las :time.', ['time' => $this->time($alarm->created_at)]),
        ], fn (?string $line): bool => $line !== null && $line !== '')));
    }

    public function cancelled(Alarm $alarm): void
    {
        $this->toResponders($alarm, (string) __('Alarma cancelada'), [
            (string) __(':where: quien la activó avisó que fue sin querer.', ['where' => $this->where($alarm)]),
        ]);
    }

    public function attended(Alarm $alarm): void
    {
        $this->toRaiser($alarm, $alarm->attended_by, (string) __('Vieron tu alarma'), [
            (string) __(':name la tomó a las :time.', ['name' => $alarm->attendant->name ?? __('Portería'), 'time' => $this->time($alarm->attended_at)]),
        ]);
    }

    public function closed(Alarm $alarm): void
    {
        $this->toRaiser($alarm, $alarm->closed_by, (string) __('Se cerró tu alarma'), array_values(array_filter([
            (string) __('La cerró :name a las :time.', ['name' => $alarm->closer->name ?? __('Portería'), 'time' => $this->time($alarm->closed_at)]),
            $alarm->resolution,
        ], fn (?string $line): bool => $line !== null && $line !== '')));
    }

    /** La vivienda, o «Sin vivienda» si quien la activó no vive en una. */
    public function where(Alarm $alarm): string
    {
        return $alarm->unit_id === null
            ? (string) __('Sin vivienda')
            : ($this->units->handle([$alarm->unit_id])[$alarm->unit_id]['code'] ?? (string) __('Sin vivienda'));
    }

    /**
     * @param  list<string>  $lines
     */
    private function toResponders(Alarm $alarm, string $title, array $lines): void
    {
        $recipients = $this->members->handle(Permission::AlarmsRespond)->whereKeyNot((int) $alarm->user_id)->get();

        Notification::send($recipients, $this->notice($alarm, $title, $lines, route('condominium.access.alarms.index'), 'app://guard/alarms/'.$alarm->id));
    }

    /**
     * A quien la activó, salvo que haya sido quien hizo el paso.
     *
     * @param  list<string>  $lines
     */
    private function toRaiser(Alarm $alarm, ?int $actorId, string $title, array $lines): void
    {
        if ($alarm->user instanceof User && $alarm->user_id !== $actorId) {
            $alarm->user->notify($this->notice($alarm, $title, $lines, route('condominium.alarm.index'), 'app://alarms/'.$alarm->id));
        }
    }

    /**
     * @param  list<string>  $lines
     */
    private function notice(Alarm $alarm, string $title, array $lines, string $url, string $link): AlarmNotice
    {
        return new AlarmNotice($this->condominium->handle()['name'], $title, $lines, $url, $link, 'alarm-'.$alarm->id);
    }

    private function time(?DateTimeInterface $at): string
    {
        return $at === null ? '—' : CarbonImmutable::instance($at)->setTimezone($this->condominium->handle()['timezone'])->format('H:i');
    }
}
