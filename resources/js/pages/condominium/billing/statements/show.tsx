import { Head, Link, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { DebtReminderButton } from '@/components/billing/debt-reminder-button';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatMoney } from '@/lib/format';
import { index as debts } from '@/routes/condominium/billing/debts';
import {
    index as myPayments,
    statement as myStatement,
} from '@/routes/condominium/billing/my-payments';
import { pdf as myStatementPdf } from '@/routes/condominium/billing/my-payments/statement';
import { pdf, show } from '@/routes/condominium/billing/statements';
import type { AccountStatement, DebtReminder } from '@/types';

type Mode = 'admin' | 'resident';

/** Las rutas de cada modo: la administración entra desde el estado de deudas; el residente, desde Mis pagos. */
const ROUTES = {
    admin: { page: show, pdf, back: () => debts() },
    resident: {
        page: myStatement,
        pdf: myStatementPdf,
        back: () => myPayments(),
    },
} as const;

type Unit = {
    id: number;
    code: string;
    type_label: string;
    contact: string | null;
    is_active: boolean;
};

export default function StatementShow({
    unit,
    statement,
    filters,
    mode,
    reminder = null,
}: {
    unit: Unit;
    statement: AccountStatement;
    filters: { from: string; to: string };
    mode: Mode;
    /** WP1: solo para la administración, si la vivienda tiene algo vencido. */
    reminder?: DebtReminder | null;
}) {
    const routes = ROUTES[mode];
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const money = (amount: number) => formatMoney(amount, currency);

    const apply = (key: 'from' | 'to', value: string) => {
        if (value === '') {
            return;
        }

        router.get(
            routes.page(unit.id, { query: { ...filters, [key]: value } }).url,
            {},
            { preserveScroll: true, preserveState: true, replace: true },
        );
    };

    const balanceNote = (amount: number) =>
        amount < 0 ? 'a favor' : amount > 0 ? 'debe' : 'al día';

    return (
        <>
            <Head title={`Estado de cuenta ${unit.code}`} />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={`Estado de cuenta · ${unit.code}`}
                        description={`${unit.type_label}${unit.contact ? ` · ${unit.contact}` : ''}${unit.is_active ? '' : ' · ya no recibe cargos'}. Los movimientos salen del libro: saldo positivo, la unidad debe; negativo, tiene saldo a favor.`}
                    />
                    <div className="flex items-start gap-2">
                        {reminder && (
                            <DebtReminderButton
                                unitId={unit.id}
                                reminder={reminder}
                            />
                        )}
                        <Button variant="outline" asChild>
                            <Link href={routes.back()}>Volver</Link>
                        </Button>
                        <Button asChild>
                            <a
                                href={
                                    routes.pdf(unit.id, { query: filters }).url
                                }
                                target="_blank"
                                rel="noopener"
                            >
                                <Download />
                                Descargar PDF
                            </a>
                        </Button>
                    </div>
                </div>

                <div className="flex flex-wrap items-end gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor="from">Desde</Label>
                        <Input
                            id="from"
                            type="date"
                            value={filters.from}
                            max={filters.to}
                            onChange={(event) =>
                                apply('from', event.target.value)
                            }
                            className="w-44"
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="to">Hasta</Label>
                        <Input
                            id="to"
                            type="date"
                            value={filters.to}
                            min={filters.from}
                            onChange={(event) =>
                                apply('to', event.target.value)
                            }
                            className="w-44"
                        />
                    </div>
                </div>

                <dl className="grid gap-4 sm:grid-cols-4">
                    {[
                        [
                            'Saldo inicial',
                            statement.opening,
                            balanceNote(statement.opening),
                        ],
                        ['Cargos', statement.debits, null],
                        ['Abonos', statement.credits, null],
                        [
                            'Saldo final',
                            statement.closing,
                            balanceNote(statement.closing),
                        ],
                    ].map(([label, amount, note]) => (
                        <div
                            key={label as string}
                            className="rounded-lg border p-4"
                        >
                            <dt className="text-sm text-muted-foreground">
                                {label}
                            </dt>
                            <dd className="text-lg font-semibold tabular-nums">
                                {/* Con la nota ("a favor", "debe") el signo sobra. */}
                                {money(
                                    note
                                        ? Math.abs(amount as number)
                                        : (amount as number),
                                )}
                            </dd>
                            {note && (
                                <dd className="text-xs text-muted-foreground">
                                    {note}
                                </dd>
                            )}
                        </div>
                    ))}
                </dl>

                {statement.after !== 0 && (
                    <p className="rounded-lg border border-dashed p-3 text-sm text-muted-foreground">
                        Después del {formatDate(filters.to)} hay movimientos por{' '}
                        {money(statement.after)} (cargos de períodos que todavía
                        no empezaron). Con ellos, el saldo es{' '}
                        {money(Math.abs(statement.closing + statement.after))}{' '}
                        {balanceNote(statement.closing + statement.after)}.
                    </p>
                )}

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-2 font-medium">Fecha</th>
                                <th className="px-4 py-2 font-medium">
                                    Movimiento
                                </th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Cargo
                                </th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Abono
                                </th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Saldo
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr className="border-t bg-muted/30 font-medium">
                                <td className="px-4 py-2">
                                    {formatDate(filters.from)}
                                </td>
                                <td className="px-4 py-2" colSpan={3}>
                                    Saldo inicial
                                </td>
                                <td className="px-4 py-2 text-right tabular-nums">
                                    {money(statement.opening)}
                                </td>
                            </tr>
                            {statement.movements.length === 0 ? (
                                <tr className="border-t">
                                    <td
                                        colSpan={5}
                                        className="px-4 py-6 text-center text-muted-foreground"
                                    >
                                        Sin movimientos en el período.
                                    </td>
                                </tr>
                            ) : (
                                statement.movements.map((movement, i) => (
                                    <tr key={i} className="border-t">
                                        <td className="px-4 py-2 whitespace-nowrap">
                                            {formatDate(movement.date)}
                                        </td>
                                        <td className="px-4 py-2">
                                            {movement.description}
                                        </td>
                                        <td className="px-4 py-2 text-right tabular-nums">
                                            {movement.debit > 0
                                                ? money(movement.debit)
                                                : ''}
                                        </td>
                                        <td className="px-4 py-2 text-right tabular-nums">
                                            {movement.credit > 0
                                                ? money(movement.credit)
                                                : ''}
                                        </td>
                                        <td className="px-4 py-2 text-right tabular-nums">
                                            {money(movement.balance)}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                        <tfoot>
                            <tr className="border-t bg-muted/30 font-medium">
                                <td className="px-4 py-2">
                                    {formatDate(filters.to)}
                                </td>
                                <td className="px-4 py-2">Saldo final</td>
                                <td className="px-4 py-2 text-right tabular-nums">
                                    {money(statement.debits)}
                                </td>
                                <td className="px-4 py-2 text-right tabular-nums">
                                    {money(statement.credits)}
                                </td>
                                <td className="px-4 py-2 text-right tabular-nums">
                                    {money(statement.closing)}
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </>
    );
}

StatementShow.layout = (props: { mode: Mode; unit: Unit }) => ({
    breadcrumbs: [
        props.mode === 'resident'
            ? { title: 'Mis pagos', href: myPayments() }
            : { title: 'Abonos', href: debts() },
        {
            title: `Estado de cuenta ${props.unit.code}`,
            href: ROUTES[props.mode].page(props.unit.id),
        },
    ],
});
