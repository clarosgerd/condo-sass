<?php

declare(strict_types=1);

namespace App\Modules\Community\Support;

use App\Models\User;
use App\Modules\Community\Enums\PollStatus;
use App\Modules\Community\Models\Poll;
use App\Modules\Community\Models\PollBallot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * VT1 (COM-03): qué ve cada uno de una votación. El resultado, solo al cerrar. Quien administra ve
 * quién votó (viviendas o personas) para recordarles, nunca qué votaron.
 */
final class PollView
{
    public const int LIMIT = 100;

    public function __construct(private readonly PollElectorate $electorate) {}

    /**
     * @return Builder<Poll>
     */
    public static function query(User $viewer): Builder
    {
        $manages = Gate::forUser($viewer)->allows('manage', Poll::class);

        return Poll::query()
            ->when(! $manages, fn ($query) => $query->whereIn('status', [PollStatus::Open, PollStatus::Closed]))
            ->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'draft' THEN 1 WHEN 'closed' THEN 2 ELSE 3 END")
            ->orderByRaw('CASE WHEN status = ? THEN closes_at END ASC', [PollStatus::Open->value])
            ->orderByDesc('id')
            ->limit(self::LIMIT);
    }

    /**
     * @return array{id: int, title: string, mode: string, mode_label: string, status: string, status_label: string, closes_at: string|null, closed_at: string|null, pending: bool, quorum_reached: bool|null}
     */
    public function summary(Poll $poll, User $viewer): array
    {
        return [
            'id' => $poll->id,
            'title' => $poll->title,
            'mode' => $poll->mode->value,
            'mode_label' => $poll->mode->label(),
            'status' => $poll->status->value,
            'status_label' => $poll->status->label(),
            'closes_at' => $poll->closes_at?->toIso8601String(),
            'closed_at' => $poll->closed_at?->toIso8601String(),
            'pending' => $this->pending($poll, $viewer),
            'quorum_reached' => $poll->results['quorum_reached'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Poll $poll, User $viewer): array
    {
        $manages = Gate::forUser($viewer)->allows('manage', $poll);
        $mine = $this->mine($poll, $viewer);

        return [
            ...$this->summary($poll, $viewer),
            'description' => $poll->description,
            'mode_description' => $poll->mode->description(),
            'quorum_percent' => $poll->quorum_percent,
            'options' => array_values($poll->options->map(fn ($option): array => ['id' => $option->id, 'label' => $option->label])->all()),
            'results' => $poll->status === PollStatus::Closed ? $poll->results : null,
            'eligible_count' => $poll->eligible_count,
            'meeting' => $poll->meeting_id !== null && ($meeting = $poll->meeting) !== null && Gate::forUser($viewer)->allows('view', $meeting)
                ? ['id' => $meeting->id, 'title' => $meeting->title] : null,
            'mine' => $mine,
            'turnout' => $manages && in_array($poll->status, [PollStatus::Open, PollStatus::Closed], true) ? [
                'cast' => PollBallot::query()->where('poll_id', $poll->id)->count(),
                'eligible' => $poll->eligible_count,
                'list' => $this->electorate->turnout($poll, User::query()->whereIn('id', $this->electorate->residents())->orderBy('name')->get()),
            ] : null,
            'can' => [
                'update' => Gate::forUser($viewer)->allows('update', $poll),
                'open' => Gate::forUser($viewer)->allows('open', $poll),
                'close' => Gate::forUser($viewer)->allows('close', $poll),
                'cancel' => Gate::forUser($viewer)->allows('cancel', $poll),
            ],
        ];
    }

    /**
     * Por qué puede votar el usuario: por vivienda, cada vivienda suya y si ya votó; por persona, si
     * es residente y si ya votó.
     *
     * @return array{units: list<array{id: int, code: string, voted: bool}>, person: array{eligible: bool, voted: bool}|null}
     */
    public function mine(Poll $poll, User $viewer): array
    {
        if ($poll->mode->byUnit()) {
            $units = $this->electorate->unitsOf($viewer->id);
            $voted = $units === [] ? [] : PollBallot::query()->where('poll_id', $poll->id)
                ->whereIn('unit_id', array_column($units, 'id'))->pluck('unit_id')->map(fn ($id): int => (int) $id)->all();

            return ['units' => array_map(fn (array $unit): array => ['id' => $unit['id'], 'code' => $unit['code'], 'voted' => in_array($unit['id'], $voted, true)], $units), 'person' => null];
        }

        return ['units' => [], 'person' => [
            'eligible' => $this->electorate->isResident($viewer->id),
            'voted' => PollBallot::query()->where('poll_id', $poll->id)->whereNull('unit_id')->where('user_id', $viewer->id)->exists(),
        ]];
    }

    /** Si todavía le queda votar en esta (abierta). */
    public function pending(Poll $poll, User $viewer): bool
    {
        if ($poll->status !== PollStatus::Open || ! Gate::forUser($viewer)->allows('vote', $poll)) {
            return false;
        }

        $mine = $this->mine($poll, $viewer);

        return $mine['person'] === null
            ? collect($mine['units'])->contains(fn (array $unit): bool => ! $unit['voted'])
            : $mine['person']['eligible'] && ! $mine['person']['voted'];
    }
}
