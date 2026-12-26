<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Enums\PollStatus;
use App\Modules\Community\Models\Poll;
use App\Modules\Community\Support\PollNotices;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;

/**
 * VT1 (COM-03): en el condominio activo, cierra las votaciones que llegaron al cierre y les recuerda
 * a los que faltan las que cierran en menos de un día. Correrlo de nuevo no repite recordatorios.
 * Los recordatorios salen de 8 a 21 (hora del condominio): no a la madrugada.
 */
final class ProcessPolls
{
    public const int REMIND_HOURS = 24;

    public const int REMIND_FROM = 8;

    public const int REMIND_UNTIL = 21;

    public function __construct(
        private readonly ClosePoll $close,
        private readonly PollNotices $notices,
        private readonly DescribeActiveCondominium $condominium,
    ) {}

    /**
     * @return array{closed: int, reminded: int}
     */
    public function handle(): array
    {
        $closed = 0;
        $reminded = 0;

        foreach (Poll::query()->where('status', PollStatus::Open)->where('closes_at', '<=', now())->get() as $poll) {
            $this->close->handle($poll);
            $closed++;
        }

        $hour = CarbonImmutable::now($this->condominium->handle()['timezone'])->hour;

        if ($hour < self::REMIND_FROM || $hour >= self::REMIND_UNTIL) {
            return ['closed' => $closed, 'reminded' => 0];
        }

        foreach (Poll::query()->where('status', PollStatus::Open)->whereNull('reminded_at')
            ->where('closes_at', '<=', now()->addHours(self::REMIND_HOURS))->get() as $poll) {
            $poll->forceFill(['reminded_at' => now()])->save();
            $reminded += $this->notices->reminder($poll);
        }

        return ['closed' => $closed, 'reminded' => $reminded];
    }
}
