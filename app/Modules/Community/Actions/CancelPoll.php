<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Enums\PollStatus;
use App\Modules\Community\Models\Poll;
use Illuminate\Validation\ValidationException;

/**
 * VT1 (COM-03): cancela una votación en borrador o abierta. Deja de verse para los residentes y no
 * tiene resultado.
 */
final class CancelPoll
{
    public function handle(Poll $poll): Poll
    {
        if (! in_array($poll->status, [PollStatus::Draft, PollStatus::Open], true)) {
            throw ValidationException::withMessages(['poll' => __('Esa votación ya terminó.')]);
        }

        $poll->forceFill(['status' => PollStatus::Cancelled, 'cancelled_at' => now()])->save();

        return $poll;
    }
}
