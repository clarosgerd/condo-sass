<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\Models\SubscriptionCharge;
use App\Modules\Tenancy\Models\SubscriptionPayment;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;

/**
 * J4: la cuenta de cada administradora con la plataforma. Lo pagado cubre los cobros del más viejo
 * al más nuevo; lo que queda sin cubrir es la deuda, y está vencida si ya pasó su vencimiento.
 *
 * @internal
 */
final class SubscriptionAccount
{
    /** La plataforma cobra en bolivianos (piloto en Bolivia) y cuenta los días en La Paz. */
    public const string CURRENCY = 'BOB';

    public const string TIMEZONE = 'America/La_Paz';

    /** Día del mes siguiente al cobrado en que vence, si no se elige otro. */
    public const int DUE_DAY = 10;

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE)->startOfDay();
    }

    /**
     * El estado de varias administradoras de una vez.
     *
     * @param  list<int>  $organizationIds
     * @return array<int, array{billed: int, paid: int, balance: int, overdue: int, overdue_since: string|null}>
     */
    public static function of(array $organizationIds, ?CarbonImmutable $today = null): array
    {
        $today ??= self::today();
        $charges = SubscriptionCharge::query()->current()->whereIn('organization_id', $organizationIds)
            ->orderBy('period')->orderBy('id')->get(['id', 'organization_id', 'amount', 'due_date'])
            ->groupBy('organization_id');
        $paid = SubscriptionPayment::query()->current()->whereIn('organization_id', $organizationIds)
            ->groupBy('organization_id')->selectRaw('organization_id, sum(amount) as total')
            ->pluck('total', 'organization_id');

        $all = [];
        foreach ($organizationIds as $id) {
            $list = $charges->get($id, collect())->all();
            $all[$id] = self::summarize(array_values($list), (int) ($paid[$id] ?? 0), $today);
        }

        return $all;
    }

    /**
     * Cuánto de cada cobro queda sin pagar, en el orden en que se cubren.
     *
     * @param  list<SubscriptionCharge>  $charges  del más viejo al más nuevo
     * @return array<int, int> pendiente por id de cobro
     */
    public static function pendingByCharge(array $charges, int $paid): array
    {
        $pending = [];
        foreach ($charges as $charge) {
            $covered = min($charge->amount, $paid);
            $paid -= $covered;
            $pending[$charge->id] = $charge->amount - $covered;
        }

        return $pending;
    }

    /**
     * @param  list<SubscriptionCharge>  $charges
     * @return array{billed: int, paid: int, balance: int, overdue: int, overdue_since: string|null}
     */
    private static function summarize(array $charges, int $paid, CarbonImmutable $today): array
    {
        $billed = array_sum(array_map(fn (SubscriptionCharge $charge) => $charge->amount, $charges));
        $pending = self::pendingByCharge($charges, $paid);
        $overdue = 0;
        $since = null;

        foreach ($charges as $charge) {
            if ($pending[$charge->id] > 0 && $charge->due_date->lt($today)) {
                $overdue += $pending[$charge->id];
                $since ??= $charge->due_date->toDateString();
            }
        }

        return ['billed' => $billed, 'paid' => $paid, 'balance' => $billed - $paid, 'overdue' => $overdue, 'overdue_since' => $since];
    }

    public static function chargeStatus(SubscriptionCharge $charge, int $pending, CarbonImmutable $today): string
    {
        return match (true) {
            $pending === 0 => 'paid',
            $charge->due_date->lt($today) => 'overdue',
            $pending < $charge->amount => 'partial',
            default => 'pending',
        };
    }

    /**
     * Los montos con su moneda, para mostrar.
     *
     * @param  array{billed: int, paid: int, balance: int, overdue: int, overdue_since: string|null}  $account
     * @return array{billed: string, paid: string, balance: string, balance_minor: int, overdue: string, overdue_since: string|null}
     */
    public static function money(array $account): array
    {
        return [
            'billed' => Money::format($account['billed'], self::CURRENCY),
            'paid' => Money::format($account['paid'], self::CURRENCY),
            'balance' => Money::format($account['balance'], self::CURRENCY),
            'balance_minor' => $account['balance'],
            'overdue' => Money::format($account['overdue'], self::CURRENCY),
            'overdue_since' => $account['overdue_since'],
        ];
    }
}
