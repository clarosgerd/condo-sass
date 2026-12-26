<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Enums\PollMode;
use App\Modules\Community\Enums\PollStatus;
use App\Modules\Community\Models\Poll;
use App\Modules\Community\Models\PollBallot;
use App\Modules\Community\Models\PollVote;
use App\Modules\Community\Support\PollElectorate;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * VT1 (COM-03): emite un voto. Por vivienda, vota un propietario por cada vivienda suya (el primero
 * que lo haga); por persona, cada residente. Una vez emitido no se cambia. Quién votó y qué se votó
 * se guardan por separado.
 */
final class CastVote
{
    public function __construct(private readonly PollElectorate $electorate) {}

    public function handle(Poll $poll, int $userId, int $optionId, ?int $unitId = null): void
    {
        if ($poll->status !== PollStatus::Open || $poll->closes_at === null || $poll->closes_at->isPast()) {
            throw ValidationException::withMessages(['option_id' => __('La votación está cerrada.')]);
        }

        if (! $poll->options()->whereKey($optionId)->exists()) {
            throw ValidationException::withMessages(['option_id' => __('Elegí una de las opciones.')]);
        }

        [$unitId, $weight] = $poll->mode->byUnit() ? $this->unit($poll, $userId, $unitId) : $this->person($poll, $userId);

        try {
            DB::transaction(function () use ($poll, $userId, $optionId, $unitId, $weight): void {
                PollBallot::query()->create(['poll_id' => $poll->id, 'unit_id' => $unitId, 'user_id' => $userId]);
                PollVote::query()->create(['poll_id' => $poll->id, 'poll_option_id' => $optionId, 'weight' => $weight]);
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->already($unitId !== null);
        }
    }

    /**
     * @return array{0: int, 1: float}
     */
    private function unit(Poll $poll, int $userId, ?int $unitId): array
    {
        $mine = $this->electorate->unitsOf($userId);

        if ($mine === []) {
            throw ValidationException::withMessages(['unit_id' => __('En esta votación votan los propietarios.')]);
        }

        $unitId ??= count($mine) === 1 ? $mine[0]['id'] : null;
        $unit = collect($mine)->firstWhere('id', $unitId);

        if ($unit === null) {
            throw ValidationException::withMessages(['unit_id' => $unitId === null ? __('Elegí por qué vivienda votás.') : __('No sos propietario de esa vivienda.')]);
        }

        if (PollBallot::query()->where('poll_id', $poll->id)->where('unit_id', $unit['id'])->exists()) {
            throw $this->already(true);
        }

        return [$unit['id'], $poll->mode === PollMode::Aliquot ? $unit['aliquot'] : 1.0];
    }

    /**
     * @return array{0: null, 1: float}
     */
    private function person(Poll $poll, int $userId): array
    {
        if (! $this->electorate->isResident($userId)) {
            throw ValidationException::withMessages(['option_id' => __('En esta encuesta votan los residentes.')]);
        }

        if (PollBallot::query()->where('poll_id', $poll->id)->whereNull('unit_id')->where('user_id', $userId)->exists()) {
            throw $this->already(false);
        }

        return [null, 1.0];
    }

    private function already(bool $byUnit): ValidationException
    {
        return ValidationException::withMessages(['option_id' => $byUnit ? __('Esa vivienda ya votó.') : __('Ya votaste.')]);
    }
}
