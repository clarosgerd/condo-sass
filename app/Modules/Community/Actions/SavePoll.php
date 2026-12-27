<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Enums\MeetingStatus;
use App\Modules\Community\Enums\PollMode;
use App\Modules\Community\Enums\PollStatus;
use App\Modules\Community\Models\Meeting;
use App\Modules\Community\Models\Poll;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * VT1 (COM-03): crea o cambia una votación. Solo se edita en borrador: abierta, ya hay votos. Lleva
 * de 2 a 10 opciones distintas. MT1: puede ser de una reunión (en borrador o convocada).
 */
final class SavePoll
{
    public const int MIN_OPTIONS = 2;

    public const int MAX_OPTIONS = 10;

    /**
     * @param  array{title: string, description: string|null, mode: PollMode, quorum_percent: int|null, closes_at: CarbonImmutable|null, options: list<string>, meeting_id?: int|null}  $data
     */
    public function handle(?Poll $poll, array $data, int $userId): Poll
    {
        if ($poll !== null && $poll->status !== PollStatus::Draft) {
            throw ValidationException::withMessages(['title' => __('Una votación abierta o cerrada no se edita.')]);
        }

        $options = array_values(array_filter(array_map(trim(...), $data['options']), fn (string $option): bool => $option !== ''));

        if (count($options) < self::MIN_OPTIONS || count($options) > self::MAX_OPTIONS) {
            throw ValidationException::withMessages(['options' => __('Poné entre :min y :max opciones.', ['min' => self::MIN_OPTIONS, 'max' => self::MAX_OPTIONS])]);
        }

        if (count(array_unique(array_map(mb_strtolower(...), $options))) !== count($options)) {
            throw ValidationException::withMessages(['options' => __('Hay opciones repetidas.')]);
        }

        $meetingId = $data['meeting_id'] ?? null;

        if ($meetingId !== null && ! Meeting::query()->whereKey($meetingId)->whereIn('status', [MeetingStatus::Draft, MeetingStatus::Called])->exists()) {
            throw ValidationException::withMessages(['meeting_id' => __('Esa reunión ya terminó o no existe.')]);
        }

        return DB::transaction(function () use ($poll, $data, $options, $userId, $meetingId): Poll {
            $poll ??= new Poll;
            $poll->fill([
                'title' => $data['title'],
                'description' => $data['description'],
                'mode' => $data['mode'],
                'quorum_percent' => $data['quorum_percent'],
                'closes_at' => $data['closes_at'],
                'meeting_id' => $meetingId,
            ]);
            $poll->created_by ??= $userId;
            $poll->save();

            $poll->options()->delete();

            foreach ($options as $position => $label) {
                $poll->options()->create(['position' => $position + 1, 'label' => $label]);
            }

            return $poll;
        });
    }
}
