<?php

declare(strict_types=1);

namespace App\Modules\Community\Support;

use App\Models\User;
use App\Modules\Community\Models\Poll;
use App\Modules\Community\Notifications\PollNotice;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Illuminate\Support\Facades\Notification;

/**
 * VT1 (COM-03): a quién se avisa. Al abrir, a todos los que votan; el recordatorio, solo a los que
 * faltan (por vivienda: los propietarios de las viviendas que no votaron).
 */
final class PollNotices
{
    public function __construct(
        private readonly PollElectorate $electorate,
        private readonly DescribeActiveCondominium $condominium,
    ) {}

    public function opened(Poll $poll): int
    {
        return $this->send($poll, $this->electorate->voters($poll->mode), false);
    }

    public function reminder(Poll $poll): int
    {
        return $this->send($poll, $this->electorate->pendingVoters($poll), true);
    }

    /**
     * @param  list<int>  $userIds
     */
    private function send(Poll $poll, array $userIds, bool $reminder): int
    {
        if ($userIds === []) {
            return 0;
        }

        $condominium = $this->condominium->handle();
        $closes = $poll->closes_at?->copy()->setTimezone($condominium['timezone'])->format('d/m/Y H:i') ?? '';
        $users = User::query()->whereIn('id', $userIds)->get();

        Notification::send($users, new PollNotice($poll, $condominium['name'], $closes, $reminder));

        return $users->count();
    }
}
