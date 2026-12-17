import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { useTenant } from '@/hooks/use-tenant';
import { formatMoney } from '@/lib/format';
import { monthLabel } from '@/lib/rates';
import { index, show } from '@/routes/condominium/billing/rates';
import type { AccountRate } from '@/types';

type Row = {
    id: number;
    code: string;
    name: string;
    is_active: boolean;
    current: AccountRate | null;
    next_from: string | null;
};

export default function RatesIndex({
    accounts,
    month,
}: {
    accounts: Row[];
    month: string;
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';

    const describe = (rate: AccountRate) => {
        if (rate.method === 'by_type') {
            return rate.method_label;
        }

        const amount = formatMoney(rate.amount, currency);

        return rate.method === 'fixed'
            ? `${amount} por unidad`
            : `${amount} a repartir por alícuota`;
    };

    return (
        <>
            <Head title="Tarifas" />

            <div className="space-y-6 p-4">
                <Heading
                    title="Tarifas"
                    description={`Lo que paga cada unidad en cada cuenta de ingreso. Vigentes en ${monthLabel(month)}.`}
                />

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-2 font-medium">
                                    Cuenta
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Tarifa vigente
                                </th>
                                <th className="px-4 py-2 font-medium">Desde</th>
                                <th className="px-4 py-2 font-medium">
                                    Próximo cambio
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {accounts.map((account) => (
                                <tr key={account.id}>
                                    <td className="px-4 py-2">
                                        <Link
                                            href={show(account.id)}
                                            className="font-medium hover:underline"
                                        >
                                            {account.code}
                                        </Link>{' '}
                                        <span className="text-muted-foreground">
                                            {account.name}
                                        </span>
                                        {!account.is_active && (
                                            <Badge
                                                variant="outline"
                                                className="ml-2"
                                            >
                                                Inactiva
                                            </Badge>
                                        )}
                                    </td>
                                    <td className="px-4 py-2">
                                        {account.current ? (
                                            describe(account.current)
                                        ) : (
                                            <span className="text-muted-foreground">
                                                Sin tarifa
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-4 py-2">
                                        {account.current
                                            ? monthLabel(
                                                  account.current
                                                      .effective_from,
                                              )
                                            : '—'}
                                    </td>
                                    <td className="px-4 py-2">
                                        {account.next_from
                                            ? monthLabel(account.next_from)
                                            : '—'}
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

RatesIndex.layout = {
    breadcrumbs: [{ title: 'Tarifas', href: index() }],
};
