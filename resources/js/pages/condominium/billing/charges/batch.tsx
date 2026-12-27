import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { chargeStatusVariant } from '@/components/billing/charges-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import { monthLabel } from '@/lib/rates';
import {
    index,
    show as chargeShow,
    summary,
} from '@/routes/condominium/billing/charges';
import { show } from '@/routes/condominium/billing/charges/batches';
import type { ChargeBatch, ChargeRow } from '@/types';

export default function ChargeBatchShow({
    batch,
    charges,
}: {
    batch: ChargeBatch;
    charges: ChargeRow[];
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';

    return (
        <>
            <Head
                title={`Cargos ${batch.account.code} ${monthLabel(batch.period)}`}
            />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title={
                            batch.concept
                                ? `${batch.concept} · ${monthLabel(batch.period)}`
                                : `${batch.account.code} · ${batch.account.name} · ${monthLabel(batch.period)}`
                        }
                        description={`${batch.concept ? `Cuota extraordinaria de ${batch.account.code} · ${batch.account.name}${batch.due_date ? `, vence el ${formatDate(batch.due_date)}` : ''}. ` : ''}${batch.charges_count} ${batch.charges_count === 1 ? 'cargo' : 'cargos'} por ${formatMoney(batch.total, currency)}. Generado el ${formatDateTime(batch.created_at, tenant?.timezone)}${batch.generated_by ? ` por ${batch.generated_by}` : ''}.`}
                    />
                    <Button variant="outline" asChild>
                        <Link href={index()}>Volver a cargos</Link>
                    </Button>
                </div>

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-2 font-medium">
                                    Unidad
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Concepto
                                </th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Monto
                                </th>
                                <th className="px-4 py-2 font-medium">Vence</th>
                                <th className="px-4 py-2 font-medium">
                                    Estado
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {charges.map((charge) => (
                                <tr key={charge.id} className="border-t">
                                    <td className="px-4 py-2 font-medium">
                                        <Link
                                            href={chargeShow(charge.id)}
                                            className="hover:underline"
                                        >
                                            {charge.unit}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-2">
                                        {charge.concept}
                                    </td>
                                    <td className="px-4 py-2 text-right">
                                        {formatMoney(charge.amount, currency)}
                                    </td>
                                    <td className="px-4 py-2">
                                        {formatDate(charge.due_date)}
                                    </td>
                                    <td className="px-4 py-2">
                                        <Badge
                                            variant={chargeStatusVariant(
                                                charge.status,
                                            )}
                                        >
                                            {charge.status_label}
                                        </Badge>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}

ChargeBatchShow.layout = (props: { batch: ChargeBatch }) => ({
    breadcrumbs: [
        { title: 'Cargos', href: summary() },
        {
            title: `${props.batch.account.code} ${monthLabel(props.batch.period)}`,
            href: show(props.batch.id),
        },
    ],
});
