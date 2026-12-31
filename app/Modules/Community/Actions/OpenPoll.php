<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Enums\PollMode;
use App\Modules\Community\Enums\PollStatus;
use App\Modules\Community\Models\Poll;
use App\Modules\Community\Support\PollElectorate;
use App\Modules\Community\Support\PollNotices;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * VT1 (COM-03): abre una votación en borrador. Guarda cuántos votan y cuánto pesan (para la
 * participación y el quórum) y les avisa.
 */
final class OpenPoll
{
    /** Lo mínimo que tiene que quedar abierta. */
    public const int MIN_MINUTES = 60;

    public function __construct(
        private readonly PollElectorate $electorate,
        private readonly PollNotices $notices,
        private readonly TenantContext $tenant,
    ) {}

    public function handle(Poll $poll, int $userId): Poll
    {
        if ($poll->status !== PollStatus::Draft) {
            throw ValidationException::withMessages(['poll' => __('Esa votación ya se abrió.')]);
        }

        if ($poll->closes_at === null || $poll->closes_at->lessThan(now()->addMinutes(self::MIN_MINUTES))) {
            throw ValidationException::withMessages(['poll' => __('Poné el cierre al menos una hora después de ahora.')]);
        }

        $size = $this->electorate->size($poll->mode);

        if ($size['count'] === 0) {
            throw ValidationException::withMessages(['poll' => $poll->mode->byUnit() ? __('No hay viviendas que voten.') : __('No hay residentes que voten.')]);
        }

        if ($poll->mode === PollMode::Aliquot && $size['weight'] <= 0) {
            throw ValidationException::withMessages(['poll' => __('Las viviendas no tienen la alícuota cargada: usá «una vivienda, un voto» o cargá las alícuotas.')]);
        }

        return DB::transaction(function () use ($poll, $userId, $size): Poll {
            $poll->forceFill([
                'status' => PollStatus::Open,
                'opened_at' => now(),
                'opened_by' => $userId,
                'eligible_count' => $size['count'],
                'eligible_weight' => $size['weight'],
            ])->save();

            $this->tenant->afterCommit(fn () => $this->notices->opened($poll));

            return $poll;
        });
    }
}
