<?php

declare(strict_types=1);

namespace App\Modules\Community\Policies;

use App\Models\User;
use App\Modules\Community\Enums\PollStatus;
use App\Modules\Community\Models\Poll;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * VT1 (COM-03): las votaciones las crean, abren y cierran la administración y el directorio
 * (polls.manage); las ven y votan los residentes (polls.vote), menos los borradores y las canceladas.
 * Quién puede votar en cada una lo decide CastVote (propietario, o residente en una encuesta).
 */
final class PollPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::PollsVote) || $this->manage($user);
    }

    public function view(User $user, Poll $poll): bool
    {
        return $this->manage($user, $poll)
            || ($this->allows($user, Permission::PollsVote, $poll) && in_array($poll->status, [PollStatus::Open, PollStatus::Closed], true));
    }

    public function manage(User $user, ?Poll $poll = null): bool
    {
        return $this->allows($user, Permission::PollsManage, $poll);
    }

    public function create(User $user): bool
    {
        return $this->manage($user);
    }

    public function update(User $user, Poll $poll): bool
    {
        return $poll->status === PollStatus::Draft && $this->manage($user, $poll);
    }

    public function open(User $user, Poll $poll): bool
    {
        return $this->update($user, $poll);
    }

    public function close(User $user, Poll $poll): bool
    {
        return $poll->status === PollStatus::Open && $this->manage($user, $poll);
    }

    public function cancel(User $user, Poll $poll): bool
    {
        return in_array($poll->status, [PollStatus::Draft, PollStatus::Open], true) && $this->manage($user, $poll);
    }

    public function vote(User $user, Poll $poll): bool
    {
        return $poll->status === PollStatus::Open && $this->allows($user, Permission::PollsVote, $poll);
    }
}
