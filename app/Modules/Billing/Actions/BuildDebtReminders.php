<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Enums\ChargeStatus;
use App\Modules\Billing\Models\Charge;
use App\Modules\Billing\Models\PaymentReminder;
use App\Modules\Community\Models\MessageTemplate;
use App\Modules\Community\Support\DefaultMessageTemplates;
use App\Modules\Community\Support\MessageData;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use App\Modules\Tenancy\Actions\DescribeUnits;
use App\Modules\Tenancy\Actions\ListBillingContacts;
use App\Shared\Money\Money;
use App\Shared\Phone\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * WP1 (BIL-16): el recordatorio de deuda de cada vivienda, listo para abrir en WhatsApp. Es un
 * mensaje privado a su responsable de pago (ListBillingContacts) con el texto de "Recordatorio de
 * deuda" de Mensajes para WhatsApp, completado con lo que debe esa vivienda: lo vencido, los meses,
 * las multas impagas y la deuda total. Solo las viviendas con algo vencido.
 *
 * Sin responsable o sin celular no hay enlace (missing lo dice). last_at es la última vez que se
 * abrió, para no repetir el aviso.
 */
final class BuildDebtReminders
{
    /** Más largo que esto, algunos teléfonos cortan el enlace (como en resources/js/lib/whatsapp.ts). */
    public const int MAX_LENGTH = 3000;

    private const string PLACEHOLDER = '/\[([^\[\]\n]{1,40})\]/u';

    public function __construct(
        private readonly ListBillingContacts $contacts,
        private readonly DescribeUnits $units,
        private readonly DescribeActiveCondominium $condominium,
        private readonly MessageData $data,
    ) {}

    /**
     * @param  list<int>  $unitIds
     * @return array<int, array{url: string|null, phone: string|null, contact: string|null, recipient_id: int|null, missing: 'contact'|'phone'|null, overdue: int, debt: int, last_at: string|null}>
     */
    public function handle(array $unitIds, CarbonImmutable $today): array
    {
        $debts = $this->debts($unitIds, $today);

        if ($debts === []) {
            return [];
        }

        $ids = array_keys($debts);
        $currency = $this->condominium->handle()['currency'];
        $contacts = $this->contacts->handle($ids);
        $units = $this->units->handle($ids);
        $last = PaymentReminder::query()->whereIn('unit_id', $ids)
            ->groupBy('unit_id')->selectRaw('unit_id, max(created_at) as last_at')
            ->pluck('last_at', 'unit_id');
        $body = MessageTemplate::query()->where('key', DefaultMessageTemplates::DEBT_REMINDER)->value('body')
            ?? DefaultMessageTemplates::debtReminder()['body'];
        $known = $this->data->known();
        $reminders = [];

        foreach ($debts as $unitId => $debt) {
            $contact = $contacts[$unitId] ?? null;
            $phone = $contact?->phone;
            $url = null;

            if ($contact !== null && $phone !== null) {
                $text = self::fillIn((string) $body, [
                    ...$known,
                    'nombre' => $contact->name,
                    'vivienda' => $units[$unitId]['code'] ?? '',
                    'vencido' => Money::format($debt['overdue'], $currency),
                    'meses' => self::months($debt['periods']),
                    'multas' => Money::format($debt['fees'], $currency),
                    'deuda total' => Money::format($debt['debt'], $currency),
                ]);
                $url = 'https://api.whatsapp.com/send?phone='.PhoneNumber::digits($phone).'&text='.rawurlencode(self::cut($text));
            }

            $reminders[$unitId] = [
                'url' => $url,
                'phone' => $phone,
                'contact' => $contact?->name,
                'recipient_id' => $contact?->id,
                'missing' => $contact === null ? 'contact' : ($phone === null ? 'phone' : null),
                'overdue' => $debt['overdue'],
                'debt' => $debt['debt'],
                'last_at' => isset($last[$unitId]) ? CarbonImmutable::parse((string) $last[$unitId])->toIso8601String() : null,
            ];
        }

        return $reminders;
    }

    /**
     * Lo que se debe por vivienda, solo las que tienen algo vencido.
     *
     * @param  list<int>  $unitIds
     * @return array<int, array{overdue: int, debt: int, fees: int, periods: list<string>}>
     */
    private function debts(array $unitIds, CarbonImmutable $today): array
    {
        if ($unitIds === []) {
            return [];
        }

        $day = $today->toDateString();
        $open = fn () => Charge::query()
            ->whereIn('unit_id', array_values(array_unique($unitIds)))
            ->whereIn('status', [ChargeStatus::Pending, ChargeStatus::Partial]);

        $totals = $open()->groupBy('unit_id')->select('unit_id')
            ->selectRaw('sum(amount - paid_amount)::bigint as debt')
            ->selectRaw('coalesce(sum(amount - paid_amount) filter (where due_date < ?), 0)::bigint as overdue', [$day])
            ->toBase()->get();

        $fees = $open()->whereIn('id', DB::table('late_fees')->select('fee_charge_id'))
            ->groupBy('unit_id')->selectRaw('unit_id, sum(amount - paid_amount)::bigint as fees')
            ->toBase()->pluck('fees', 'unit_id');

        $periods = [];

        foreach ($open()->where('due_date', '<', $day)->distinct()->orderBy('period')->toBase()->get(['unit_id', 'period']) as $row) {
            $periods[(int) $row->unit_id][] = substr((string) $row->period, 0, 7);
        }

        $debts = [];

        foreach ($totals as $row) {
            if ((int) $row->overdue <= 0) {
                continue;
            }

            $unitId = (int) $row->unit_id;
            $debts[$unitId] = [
                'overdue' => (int) $row->overdue,
                'debt' => (int) $row->debt,
                'fees' => (int) ($fees[$unitId] ?? 0),
                'periods' => $periods[$unitId] ?? [],
            ];
        }

        return $debts;
    }

    /**
     * "1 mes: noviembre de 2026", "2 meses: octubre y noviembre de 2026", "2 meses: diciembre de
     * 2025 y enero de 2026".
     *
     * @param  list<string>  $periods  "2026-10"
     */
    public static function months(array $periods): string
    {
        $months = array_map(fn (string $period): CarbonImmutable => CarbonImmutable::parse($period.'-01'), $periods);
        $count = count($months);

        if ($count === 0) {
            return __('sin meses vencidos');
        }

        $sameYear = count(array_unique(array_map(fn (CarbonImmutable $month): int => $month->year, $months))) === 1;
        $names = array_map(fn (CarbonImmutable $month): string => $sameYear ? $month->isoFormat('MMMM') : $month->isoFormat('MMMM [de] YYYY'), $months);
        $list = $count === 1 ? $names[0] : implode(', ', array_slice($names, 0, -1)).' '.__('y').' '.$names[$count - 1];

        if ($sameYear) {
            $list .= ' '.__('de').' '.$months[0]->year;
        }

        return trans_choice(':count mes|:count meses', $count, ['count' => $count]).': '.$list;
    }

    /**
     * Completa lo que va entre corchetes (sin distinguir mayúsculas); lo que no tiene valor queda como
     * está, igual que fillIn() en resources/js/lib/whatsapp.ts.
     *
     * @param  array<string, string>  $values
     */
    public static function fillIn(string $body, array $values): string
    {
        return (string) preg_replace_callback(self::PLACEHOLDER, function (array $match) use ($values): string {
            $value = trim($values[mb_strtolower(trim($match[1]))] ?? '');

            return $value === '' ? $match[0] : $value;
        }, $body);
    }

    /** Por caracteres completos: cortar un emoji al medio rompe el enlace. */
    private static function cut(string $text): string
    {
        return mb_strlen($text) > self::MAX_LENGTH ? mb_substr($text, 0, self::MAX_LENGTH - 1).'…' : $text;
    }
}
