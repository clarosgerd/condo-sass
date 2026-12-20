import { Head, router } from '@inertiajs/react';
import { ExportMenu } from '@/components/export-menu';
import Heading from '@/components/heading';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatMoney } from '@/lib/format';
import { index as payments } from '@/routes/condominium/billing/payments';
import { index, report } from '@/routes/condominium/billing/qr-payments';
import type { QrDayRow } from '@/types';

type Amount = 'received' | 'registered' | 'review' | 'to_refund' | 'refunded';

const COUNTS = [
    ['generated', 'QR generados'],
    ['unpaid', 'Vencidos o cancelados'],
    ['payments', 'Pagos recibidos'],
] as const;

const AMOUNTS: [Amount, string][] = [
    ['received', 'Recibido'],
    ['registered', 'Registrado'],
    ['review', 'En revisión'],
    ['to_refund', 'Por devolver'],
    ['refunded', 'Devuelto'],
];

/** W3 (PAY-07): lo cobrado por QR, día por día, para comparar con el extracto del banco. */
export default function QrPaymentsReport({
    rows,
    filters,
}: {
    rows: QrDayRow[];
    filters: { from: string; to: string };
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const total = (key: keyof Omit<QrDayRow, 'day'>) =>
        rows.reduce((sum, row) => sum + row[key], 0);
    const change = (key: 'from' | 'to', value: string) => {
        if (value) {
            router.get(
                report().url,
                { ...filters, [key]: value },
                { preserveState: true, preserveScroll: true, replace: true },
            );
        }
    };

    return (
        <>
            <Head title="Conciliación de pagos por QR" />

            <div className="space-y-6 p-4">
                <Heading
                    title="Conciliación de pagos por QR"
                    description="Compará «Recibido» con lo que entró ese día en la cuenta del banco. Es la suma de las columnas que siguen."
                />

                <div className="flex flex-wrap items-end gap-3">
                    <div className="space-y-1">
                        <Label htmlFor="from">Desde</Label>
                        <Input
                            id="from"
                            type="date"
                            value={filters.from}
                            max={filters.to}
                            onChange={(event) =>
                                change('from', event.target.value)
                            }
                        />
                    </div>
                    <div className="space-y-1">
                        <Label htmlFor="to">Hasta</Label>
                        <Input
                            id="to"
                            type="date"
                            value={filters.to}
                            min={filters.from}
                            onChange={(event) =>
                                change('to', event.target.value)
                            }
                        />
                    </div>
                    <div className="ml-auto">
                        <ExportMenu type="billing.qr-daily" filters={filters} />
                    </div>
                </div>

                {rows.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No hubo QR ni pagos en esas fechas.
                    </p>
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm whitespace-nowrap">
                            <thead className="border-b text-left text-muted-foreground">
                                <tr>
                                    <th className="p-3 font-medium">Día</th>
                                    {[...COUNTS, ...AMOUNTS].map(
                                        ([key, label]) => (
                                            <th
                                                key={key}
                                                className="p-3 text-right font-medium"
                                            >
                                                {label}
                                            </th>
                                        ),
                                    )}
                                </tr>
                            </thead>
                            <tbody className="divide-y tabular-nums">
                                {rows.map((row) => (
                                    <tr key={row.day}>
                                        <td className="p-3 font-medium">
                                            {formatDate(row.day)}
                                        </td>
                                        {COUNTS.map(([key]) => (
                                            <td
                                                key={key}
                                                className="p-3 text-right"
                                            >
                                                {row[key]}
                                            </td>
                                        ))}
                                        {AMOUNTS.map(([key]) => (
                                            <td
                                                key={key}
                                                className="p-3 text-right"
                                            >
                                                {formatMoney(
                                                    row[key],
                                                    currency,
                                                )}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot className="border-t font-semibold tabular-nums">
                                <tr>
                                    <td className="p-3">Total</td>
                                    {COUNTS.map(([key]) => (
                                        <td
                                            key={key}
                                            className="p-3 text-right"
                                        >
                                            {total(key)}
                                        </td>
                                    ))}
                                    {AMOUNTS.map(([key]) => (
                                        <td
                                            key={key}
                                            className="p-3 text-right"
                                        >
                                            {formatMoney(total(key), currency)}
                                        </td>
                                    ))}
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                )}
            </div>
        </>
    );
}

QrPaymentsReport.layout = {
    breadcrumbs: [
        { title: 'Abonos', href: payments() },
        { title: 'Pagos por QR', href: index() },
        { title: 'Conciliación', href: report() },
    ],
};
