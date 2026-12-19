import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { ImportStat } from '@/components/import/import-upload';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatMoney, formatPercent } from '@/lib/format';
import { monthLabel } from '@/lib/rates';
import { list, summary } from '@/routes/condominium/billing/charges';
import { show } from '@/routes/condominium/billing/charges/summary';
import type { ChargeSummaryTotals, ChargeSummaryUnit } from '@/types';

type SummaryAccount = { id: number; code: string; name: string };

export default function ChargeSummaryShow({
    account,
    period,
    totals,
    units,
}: {
    account: SummaryAccount;
    period: string;
    totals: ChargeSummaryTotals;
    units: ChargeSummaryUnit[];
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';

    return (
        <>
            <Head title={`Resumen ${account.code} ${monthLabel(period)}`} />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title={`${account.code} · ${account.name} · ${monthLabel(period)}`}
                        description={`Por cobrar ${formatMoney(totals.total, currency)}; cobrado ${formatMoney(totals.collected, currency)} (${formatPercent(totals.collected, totals.total)}); saldo ${formatMoney(totals.balance, currency)}; recuperación de mora ${formatMoney(totals.recovered, currency)}.`}
                    />
                    <Button variant="outline" asChild>
                        <Link href={summary()}>Volver al resumen</Link>
                    </Button>
                </div>

                <dl className="grid grid-cols-2 gap-3 text-sm">
                    <ImportStat
                        label="Viviendas al día"
                        value={totals.units_up_to_date}
                    />
                    <ImportStat
                        label="Viviendas impagas"
                        value={totals.units_unpaid}
                    />
                </dl>

                {units.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No hay cargos de esta cuenta en este período.
                    </p>
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-4 py-2 font-medium">
                                        Vivienda
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Cargos
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Por cobrar
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Cobrado
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Saldo
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Estado
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {units.map((unit) => (
                                    <tr key={unit.unit_id} className="border-t">
                                        <td className="px-4 py-2">
                                            <Link
                                                href={list({
                                                    query: {
                                                        account: account.id,
                                                        unit: unit.unit_id,
                                                    },
                                                })}
                                                className="font-medium hover:underline"
                                            >
                                                {unit.unit}
                                            </Link>
                                            {unit.unit_type && (
                                                <span className="ml-2 text-muted-foreground">
                                                    {unit.unit_type}
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            {unit.charges_count}
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            {formatMoney(unit.total, currency)}
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            {formatMoney(
                                                unit.collected,
                                                currency,
                                            )}
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            {formatMoney(
                                                unit.balance,
                                                currency,
                                            )}
                                        </td>
                                        <td className="px-4 py-2">
                                            {unit.up_to_date ? (
                                                <Badge>Al día</Badge>
                                            ) : (
                                                <Badge variant="destructive">
                                                    Impaga
                                                </Badge>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </>
    );
}

ChargeSummaryShow.layout = (props: {
    account: SummaryAccount;
    period: string;
}) => ({
    breadcrumbs: [
        { title: 'Cargos', href: summary() },
        {
            title: `${props.account.code} ${monthLabel(props.period)}`,
            href: show({ account: props.account.id, period: props.period }),
        },
    ],
});
