<?php

declare(strict_types=1);

namespace App\Modules\Community\Support;

use App\Models\User;
use App\Modules\Community\Enums\PollMode;
use App\Modules\Community\Models\Poll;
use App\Modules\Community\Models\PollBallot;
use App\Modules\Tenancy\Actions\ListPollElectorate;
use Illuminate\Support\Collection;

/**
 * VT1 (COM-03): quiénes votan en una votación y quiénes faltan, con lo que da Tenancy.
 */
final class PollElectorate
{
    public function __construct(private readonly ListPollElectorate $electorate) {}

    /**
     * Cuántos votan y cuánto pesan en total (para participación y quórum).
     *
     * @return array{count: int, weight: float}
     */
    public function size(PollMode $mode): array
    {
        if (! $mode->byUnit()) {
            $count = count($this->electorate->residents());

            return ['count' => $count, 'weight' => (float) $count];
        }

        $units = $this->electorate->handle();

        return ['count' => count($units), 'weight' => $mode === PollMode::Aliquot ? array_sum(array_column($units, 'aliquot')) : (float) count($units)];
    }

    /**
     * Los ids de los usuarios que pueden votar (por vivienda: sus propietarios).
     *
     * @return list<int>
     */
    public function voters(PollMode $mode): array
    {
        return $mode->byUnit()
            ? array_values(array_unique(array_merge([], ...array_column($this->electorate->handle(), 'owners'))))
            : $this->electorate->residents();
    }

    /**
     * Los que todavía no votaron: por vivienda, los propietarios de las viviendas sin voto.
     *
     * @return list<int>
     */
    public function pendingVoters(Poll $poll): array
    {
        $voted = PollBallot::query()->where('poll_id', $poll->id);

        if (! $poll->mode->byUnit()) {
            return array_values(array_diff($this->electorate->residents(), $voted->pluck('user_id')->filter()->map(fn ($id): int => (int) $id)->all()));
        }

        $units = $voted->pluck('unit_id')->map(fn ($id): int => (int) $id)->all();

        return array_values(array_unique(array_merge([], ...array_column(array_filter(
            $this->electorate->handle(),
            fn (array $unit): bool => ! in_array($unit['id'], $units, true),
        ), 'owners'))));
    }

    /**
     * Para quien administra: cada vivienda (o persona) y si ya votó. Nunca qué votó.
     *
     * @param  Collection<int, User>  $people  los residentes, si es por persona
     * @return list<array{label: string, voted: bool}>
     */
    public function turnout(Poll $poll, Collection $people): array
    {
        if (! $poll->mode->byUnit()) {
            $voted = PollBallot::query()->where('poll_id', $poll->id)->whereNull('unit_id')->pluck('user_id')->map(fn ($id): int => (int) $id)->all();

            return array_values($people->map(fn (User $user): array => ['label' => $user->name, 'voted' => in_array($user->id, $voted, true)])->all());
        }

        $voted = PollBallot::query()->where('poll_id', $poll->id)->whereNotNull('unit_id')->pluck('unit_id')->map(fn ($id): int => (int) $id)->all();

        return array_map(
            fn (array $unit): array => ['label' => $unit['code'], 'voted' => in_array($unit['id'], $voted, true)],
            $this->electorate->handle(),
        );
    }

    /**
     * Las viviendas en las que el usuario vota (es propietario vigente).
     *
     * @return list<array{id: int, code: string, aliquot: float}>
     */
    public function unitsOf(int $userId): array
    {
        return $this->electorate->ownedBy($userId);
    }

    /**
     * MT1: las viviendas del padrón con su alícuota, para la asistencia de una asamblea.
     *
     * @return list<array{id: int, code: string, aliquot: float}>
     */
    public function unitsForRoster(): array
    {
        return array_map(fn (array $unit): array => ['id' => $unit['id'], 'code' => $unit['code'], 'aliquot' => $unit['aliquot']], $this->electorate->handle());
    }

    /** Si vota en una encuesta (es residente vigente). */
    public function isResident(int $userId): bool
    {
        return in_array($userId, $this->electorate->residents(), true);
    }

    /**
     * @return list<int>
     */
    public function residents(): array
    {
        return $this->electorate->residents();
    }
}
