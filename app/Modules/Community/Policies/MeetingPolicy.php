<?php

declare(strict_types=1);

namespace App\Modules\Community\Policies;

use App\Models\User;
use App\Modules\Community\Enums\MeetingStatus;
use App\Modules\Community\Models\Meeting;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * MT1 (COM-04): las reuniones las convocan y cierran la administración y el directorio, con el mismo
 * permiso de las votaciones (polls.manage, decisión del usuario); las ven y entran los residentes
 * (polls.vote), menos los borradores y las canceladas. Quién queda registrado al entrar lo decide
 * JoinMeeting (propietario en una asamblea, residente en una informativa).
 */
final class MeetingPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::PollsVote) || $this->manage($user);
    }

    public function view(User $user, Meeting $meeting): bool
    {
        return $this->manage($user, $meeting)
            || ($this->allows($user, Permission::PollsVote, $meeting) && in_array($meeting->status, [MeetingStatus::Called, MeetingStatus::Closed], true));
    }

    public function manage(User $user, ?Meeting $meeting = null): bool
    {
        return $this->allows($user, Permission::PollsManage, $meeting);
    }

    public function create(User $user): bool
    {
        return $this->manage($user);
    }

    public function update(User $user, Meeting $meeting): bool
    {
        return in_array($meeting->status, [MeetingStatus::Draft, MeetingStatus::Called], true) && $this->manage($user, $meeting);
    }

    public function call(User $user, Meeting $meeting): bool
    {
        return $meeting->status === MeetingStatus::Draft && $this->manage($user, $meeting);
    }

    public function cancel(User $user, Meeting $meeting): bool
    {
        return $this->update($user, $meeting);
    }

    public function close(User $user, Meeting $meeting): bool
    {
        return $meeting->status === MeetingStatus::Called && $this->manage($user, $meeting);
    }

    public function attendance(User $user, Meeting $meeting): bool
    {
        return $this->close($user, $meeting);
    }

    public function join(User $user, Meeting $meeting): bool
    {
        return $meeting->status === MeetingStatus::Called
            && ($this->allows($user, Permission::PollsVote, $meeting) || $this->manage($user, $meeting));
    }
}
