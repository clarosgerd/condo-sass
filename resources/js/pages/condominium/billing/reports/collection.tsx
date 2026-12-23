import { Head, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import type { ReactNode } from 'react';
import { ExportMenu } from '@/components/export-menu';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatMoney, formatMonthYear } from '@/lib/format';
import { indicators } from '@/routes/condominium/billing';
import { collection } from '@/routes/condominium/billing/reports';

type AccountRow = {
    account_id: number;
    account: string;
    units: number;
    units_unpaid: number;
    issued: number;
    collected: number;
    pending: number;
    rate: number | null;
};

type MethodRow = {
    method: string;
    label: string;
    payments: number;
    received: number;
    refunded: number;
    net: number;
};

/** El mes de al lado, en 'YYYY-MM'. */
function shift(period: string, months: number): string {
    const [year, month] = period.split('-').map(Number);
    const date = new Date(year, month - 1 + months, 1);

    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
}

function Cell({
    children,
    head = false,
    left = false,
}: {
    children: ReactNode;
    head?: boolean;
    left?: boolean;
}) {
    const Tag = head ? 'th' : 'td';

    return (
        <Tag
            className={`px-4 py-2 ${left ? 'text-left' : 'text-right whitespace-nowrap tabular-nums'} ${head ? 'font-medium' : ''}`}
        >
            {children}
        </Tag>
    );
}

export default function MonthlyCollection({
    period,
    current_period,
    accounts,
    custody,
    account_totals,
    methods,
    method_totals,
}: {
    period: string;
    current_period: string;
    accounts: AccountRow[];
    custody: AccountRow[];
    account_totals: {
        issued: number;
        collected: number;
        pending: number;
        rate: number | null;
    };
    methods: MethodRow[];
    method_totals: {
        payments: number;
        received: number;
        refunded: number;
        net: number;
    };
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const money = (amount: number) => formatMoney(amount, currency);
    const rate = (value: number | null) =>
        value === null ? '—' : `${value} %`;
    const go = (next: string) =>
        router.get(
            collection({ query: { period: next } }).url,
            {},
            { preserveScroll: true },
        );

    return (
        <>
            <Head title="Cobranza del mes" />

            <div className="space-y-8 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={`Cobranza de ${formatMonthYear(`${period}-01`)}`}
                        description="Lo emitido y cobrado de los cargos del mes, y lo que entró en el mes por cada medio de pago."
                    />
                    <div className="flex items-center gap-1">
                        <Button
                            variant="outline"
                            size="icon"
                            onClick={() => go(shift(period, -1))}
                            aria-label="Mes anterior"
                        >
                            <ChevronLeft />
                        </Button>
                        <Input
                            type="month"
                            value={period}
                            max={current_period}
                            onChange={(event) =>
                                event.target.value && go(event.target.value)
                            }
                            className="w-40"
                            aria-label="Mes"
                        />
                        <Button
                            variant="outline"
                            size="icon"
                            onClick={() => go(shift(period, 1))}
                            disabled={period >= current_period}
                            aria-label="Mes siguiente"
                        >
                            <ChevronRight />
                        </Button>
                    </div>
                </div>

                <section className="space-y-3" data-collection="accounts">
                    <div className="flex items-start justify-between gap-4">
                        <Heading
                            variant="small"
                            title="Cargos del mes por cuenta"
                            description="Cobrado: lo pagado de estos cargos, en cualquier fecha. Los cargos anulados no cuentan."
                        />
                        <ExportMenu
                            type="billing.collection-accounts"
                            filters={{ period }}
                        />
                    </div>
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50">
                                <tr>
                                    <Cell head left>
                                        Cuenta
                                    </Cell>
                                    <Cell head>Viviendas impagas</Cell>
                                    <Cell head>Emitido</Cell>
                                    <Cell head>Cobrado</Cell>
                                    <Cell head>Pendiente</Cell>
                                    <Cell head>%</Cell>
                                </tr>
                            </thead>
                            <tbody>
                                {accounts.length === 0 && (
                                    <tr className="border-t">
                                        <td
                                            colSpan={6}
                                            className="px-4 py-6 text-center text-muted-foreground"
                                        >
                                            No hay cargos de este mes.
                                        </td>
                                    </tr>
                                )}
                                {accounts.map((row) => (
                                    <tr
                                        key={row.account_id}
                                        className="border-t"
                                        data-account-row={row.account}
                                    >
                                        <Cell left>{row.account}</Cell>
                                        <Cell>
                                            {row.units_unpaid} de {row.units}
                                        </Cell>
                                        <Cell>{money(row.issued)}</Cell>
                                        <Cell>{money(row.collected)}</Cell>
                                        <Cell>{money(row.pending)}</Cell>
                                        <Cell>{rate(row.rate)}</Cell>
                                    </tr>
                                ))}
                            </tbody>
                            {accounts.length > 0 && (
                                <tbody>
                                    <tr
                                        className="border-t font-medium"
                                        data-account-total
                                    >
                                        <Cell left>Total</Cell>
                                        <Cell>{''}</Cell>
                                        <Cell>
                                            {money(account_totals.issued)}
                                        </Cell>
                                        <Cell>
                                            {money(account_totals.collected)}
                                        </Cell>
                                        <Cell>
                                            {money(account_totals.pending)}
                                        </Cell>
                                        <Cell>{rate(account_totals.rate)}</Cell>
                                    </tr>
                                </tbody>
                            )}
                            {custody.length > 0 && (
                                <tbody data-collection="custody">
                                    <tr className="border-t">
                                        <td
                                            colSpan={6}
                                            className="px-4 pt-4 pb-1 text-xs text-muted-foreground"
                                        >
                                            Garantías en custodia: no son
                                            ingreso del condominio y no suman al
                                            total.
                                        </td>
                                    </tr>
                                    {custody.map((row) => (
                                        <tr
                                            key={row.account_id}
                                            className="text-muted-foreground"
                                        >
                                            <Cell left>{row.account}</Cell>
                                            <Cell>
                                                {row.units_unpaid} de{' '}
                                                {row.units}
                                            </Cell>
                                            <Cell>{money(row.issued)}</Cell>
                                            <Cell>{money(row.collected)}</Cell>
                                            <Cell>{money(row.pending)}</Cell>
                                            <Cell>{rate(row.rate)}</Cell>
                                        </tr>
                                    ))}
                                </tbody>
                            )}
                        </table>
                    </div>
                </section>

                <section className="space-y-3" data-collection="methods">
                    <div className="flex items-start justify-between gap-4">
                        <Heading
                            variant="small"
                            title="Cobrado en el mes por medio de pago"
                            description="Los abonos registrados con fecha de este mes, de cualquier período, menos los reintegros del mes."
                        />
                        <ExportMenu
                            type="billing.collection-methods"
                            filters={{ period }}
                        />
                    </div>
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50">
                                <tr>
                                    <Cell head left>
                                        Medio de pago
                                    </Cell>
                                    <Cell head>Abonos</Cell>
                                    <Cell head>Recibido</Cell>
                                    <Cell head>Reintegrado</Cell>
                                    <Cell head>Neto</Cell>
                                </tr>
                            </thead>
                            <tbody>
                                {methods.length === 0 && (
                                    <tr className="border-t">
                                        <td
                                            colSpan={5}
                                            className="px-4 py-6 text-center text-muted-foreground"
                                        >
                                            No hubo abonos este mes.
                                        </td>
                                    </tr>
                                )}
                                {methods.map((row) => (
                                    <tr
                                        key={row.method}
                                        className="border-t"
                                        data-method-row={row.method}
                                    >
                                        <Cell left>{row.label}</Cell>
                                        <Cell>{row.payments}</Cell>
                                        <Cell>{money(row.received)}</Cell>
                                        <Cell>
                                            {row.refunded > 0
                                                ? money(row.refunded)
                                                : '—'}
                                        </Cell>
                                        <Cell>{money(row.net)}</Cell>
                                    </tr>
                                ))}
                            </tbody>
                            {methods.length > 0 && (
                                <tfoot>
                                    <tr
                                        className="border-t font-medium"
                                        data-method-total
                                    >
                                        <Cell left>Total</Cell>
                                        <Cell>{method_totals.payments}</Cell>
                                        <Cell>
                                            {money(method_totals.received)}
                                        </Cell>
                                        <Cell>
                                            {money(method_totals.refunded)}
                                        </Cell>
                                        <Cell>{money(method_totals.net)}</Cell>
                                    </tr>
                                </tfoot>
                            )}
                        </table>
                    </div>
                </section>
            </div>
        </>
    );
}

MonthlyCollection.layout = {
    breadcrumbs: [
        { title: 'Indicadores', href: indicators() },
        { title: 'Cobranza del mes', href: collection() },
    ],
};
