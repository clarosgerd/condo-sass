<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Enums\MeetingStatus;
use App\Modules\Community\Models\Meeting;
use App\Modules\Community\Support\MeetingNotices;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;

/**
 * MT1 (COM-04): en el condominio activo, recuerda las reuniones convocadas que empiezan en menos de
 * un día. Una vez por reunión (otra si cambia la fecha), de 8 a 21 (hora del condominio), y no si se
 * convocó hace menos de una hora: el aviso de la convocatoria acaba de llegar.
 */
final class ProcessMeetings
{
    public const int REMIND_HOURS = 24;

    public const int REMIND_FROM = 8;

    public const int REMIND_UNTIL = 21;

    public function __construct(
        private readonly MeetingNotices $notices,
        private readonly DescribeActiveCondominium $condominium,
    ) {}

    public function handle(): int
    {
        $hour = CarbonImmutable::now($this->condominium->handle()['timezone'])->hour;

        if ($hour < self::REMIND_FROM || $hour >= self::REMIND_UNTIL) {
            return 0;
        }

        $reminded = 0;

        foreach (Meeting::query()->where('status', MeetingStatus::Called)->whereNull('reminded_at')
            ->where('starts_at', '>', now())
            ->where('starts_at', '<=', now()->addHours(self::REMIND_HOURS))
            ->where('called_at', '<=', now()->subHour())->get() as $meeting) {
            $meeting->forceFill(['reminded_at' => now()])->save();
            $reminded += $this->notices->reminder($meeting);
        }

        return $reminded;
    }
}
