<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Enums\PollStatus;
use App\Modules\Community\Models\Poll;
use App\Modules\Community\Models\PollVote;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * VT1 (COM-03): cierra una votación abierta (a mano, o sola al llegar el cierre) y guarda el
 * resultado: votos y peso por opción, participación sobre los que votaban al abrir y si llegó al
 * quórum. Desde ahí lo ven todos.
 */
final class ClosePoll
{
    public function handle(Poll $poll): Poll
    {
        if ($poll->status !== PollStatus::Open) {
            throw ValidationException::withMessages(['poll' => __('Esa votación no está abierta.')]);
        }

        return DB::transaction(function () use ($poll): Poll {
            $tally = PollVote::query()->where('poll_id', $poll->id)
                ->groupBy('poll_option_id')
                ->selectRaw('poll_option_id, count(*) as votes, sum(weight) as weight')
                ->get()->keyBy('poll_option_id');
            $castCount = (int) $tally->sum('votes');
            $castWeight = (float) $tally->sum('weight');
            $eligible = (float) $poll->eligible_weight;
            $participation = $eligible > 0 ? round($castWeight / $eligible * 100, 2) : 0.0;

            $poll->forceFill([
                'status' => PollStatus::Closed,
                'closed_at' => now(),
                'results' => [
                    'options' => array_values($poll->options->map(function ($option) use ($tally, $castWeight): array {
                        $row = $tally->get($option->id);
                        $weight = (float) ($row?->getAttribute('weight') ?? 0);

                        return [
                            'id' => $option->id,
                            'label' => $option->label,
                            'votes' => (int) ($row?->getAttribute('votes') ?? 0),
                            'weight' => round($weight, 5),
                            'percent' => $castWeight > 0 ? round($weight / $castWeight * 100, 2) : 0.0,
                        ];
                    })->all()),
                    'cast_count' => $castCount,
                    'cast_weight' => round($castWeight, 5),
                    'participation' => $participation,
                    'quorum_reached' => $poll->quorum_percent === null || $participation >= $poll->quorum_percent,
                ],
            ])->save();

            return $poll;
        });
    }
}
