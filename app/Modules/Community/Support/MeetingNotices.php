<?php

declare(strict_types=1);

namespace App\Modules\Community\Support;

use App\Models\User;
use App\Modules\Community\Models\Meeting;
use App\Modules\Community\Notifications\MeetingNotice;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Illuminate\Support\Facades\Notification;

/**
 * MT1 (COM-04): los avisos de una reunión van a todos los convocados: al convocar, el día antes,
 * cuando está el acta y si se cancela una ya convocada.
 */
final class MeetingNotices
{
    public function __construct(
        private readonly MeetingRoster $roster,
        private readonly DescribeActiveCondominium $condominium,
    ) {}

    public function called(Meeting $meeting): int
    {
        return $this->send($meeting, MeetingNotice::CALLED);
    }

    public function reminder(Meeting $meeting): int
    {
        return $this->send($meeting, MeetingNotice::REMINDER);
    }

    public function minutes(Meeting $meeting): int
    {
        return $this->send($meeting, MeetingNotice::MINUTES);
    }

    public function cancelled(Meeting $meeting): int
    {
        return $this->send($meeting, MeetingNotice::CANCELLED);
    }

    private function send(Meeting $meeting, string $kind): int
    {
        $userIds = $this->roster->invitees($meeting->audience);

        if ($userIds === []) {
            return 0;
        }

        $condominium = $this->condominium->handle();
        $when = $meeting->starts_at?->copy()->setTimezone($condominium['timezone'])->format('d/m/Y H:i') ?? '';
        $users = User::query()->whereIn('id', $userIds)->get();

        Notification::send($users, new MeetingNotice($meeting, $condominium['name'], $when, $kind));

        return $users->count();
    }
}
