import { Head, Link, router } from '@inertiajs/react';
import { Fragment, useState } from 'react';
import type {
    Candidate,
    RegisterOptions,
} from '@/components/billing/statement-line-panel';
import { StatementLinePanel } from '@/components/billing/statement-line-panel';
import Heading from '@/components/heading';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';
import { show as expenseShow } from '@/routes/condominium/billing/expenses';
import { show as paymentShow } from '@/routes/condominium/billing/payments';
import {
    destroy,
    download,
    index,
    propose,
} from '@/routes/condominium/billing/treasuries/statements';
import {
    confirm,
    reject,
    undo,
} from '@/routes/condominium/billing/treasuries/statements/lines';

type Status = 'pending' | 'proposed' | 'matched' | 'registered' | 'ignored';

type Match = {
    type: Candidate['type'];
    id: number;
    amount: number;
    date: string | null;
    label: string;
};

type Line = {
    id: number;
    row: number;
    posted_on: string;
    description: string;
    reference: string | null;
    amount: number;
    balance: number | null;
    status: Status;
    note: string | null;
    matches: Match[];
};

const STATUS: Record<Status, string> = {
    pending: 'Por revisar',
    proposed: 'Propuesta',
    matched: 'Conciliada',
    registered: 'Registrada',
    ignored: 'No corresponde',
};

/** CO1, CO2 (CON-01 … CON-04): un extracto importado, si cuadra, y el cruce de sus líneas. */
export default function BankStatementShow({
    treasury,
    statement,
    lines,
    counts,
    candidates,
    options,
    can,
}: {
    treasury: { id: number; name: string };
    statement: {
        id: number;
        period_from: string;
        period_to: string;
        opening_balance: number;
        closing_balance: number;
        movements_total: number;
        file_difference: number;
        rows_read: number;
        duplicates: number;
        file_name: string;
        imported_by: string | null;
        created_at: string | null;
        system_balance: number | null;
    };
    lines: Line[];
    counts: Record<Status, number>;
    candidates: Candidate[];
    options: RegisterOptions | null;
    can: { manage: boolean; delete: boolean };
}) {
    const { tenant } = useTenant();
    const money = (amount: number) => formatMoney(amount, tenant?.currency);
    const [open, setOpen] = useState<number | null>(null);
    const systemDifference =
        statement.system_balance === null
            ? null
            : statement.closing_balance - statement.system_balance;
    const keep = { preserveScroll: true, onSuccess: () => setOpen(null) };
    const post = (url: string) => router.post(url, {}, keep);
    const route = (line: Line) => ({ statement: statement.id, line: line.id });
    const remove = () => {
        if (window.confirm('Se borra el extracto con sus líneas. ¿Seguro?')) {
            router.delete(destroy(statement.id).url);
        }
    };
    const movement = (match: Match) => {
        const text = `${match.label}${match.date ? ` · ${formatDate(match.date)}` : ''}`;

        return match.type === 'payment' ? (
            <Link href={paymentShow(match.id)} className="hover:underline">
                {text}
            </Link>
        ) : match.type === 'expense' ? (
            <Link href={expenseShow(match.id)} className="hover:underline">
                {text}
            </Link>
        ) : (
            text
        );
    };

    return (
        <>
            <Head title={`Extracto · ${treasury.name}`} />

            <div className="max-w-5xl space-y-6 p-4">
                <Heading
                    title={`Extracto del ${formatDate(statement.period_from)} al ${formatDate(statement.period_to)}`}
                    description={`${treasury.name} · ${statement.file_name}${statement.imported_by ? ` · lo importó ${statement.imported_by}` : ''}${statement.created_at ? ` el ${formatDate(statement.created_at)}` : ''}`}
                />

                <dl className="grid grid-cols-2 gap-4 rounded-lg border p-4 text-sm sm:grid-cols-4">
                    <div>
                        <dt className="text-muted-foreground">Saldo inicial</dt>
                        <dd className="font-medium">
                            {money(statement.opening_balance)}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Movimientos</dt>
                        <dd className="font-medium">
                            {money(statement.movements_total)}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Saldo final</dt>
                        <dd className="font-medium" data-closing>
                            {money(statement.closing_balance)}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">
                            En el sistema al {formatDate(statement.period_to)}
                        </dt>
                        <dd className="font-medium" data-system>
                            {statement.system_balance === null
                                ? 'Sin saldo inicial'
                                : money(statement.system_balance)}
                        </dd>
                    </div>
                </dl>

                {statement.file_difference !== 0 && (
                    <Alert variant="destructive" data-file-difference>
                        <AlertTitle>El extracto no cuadra</AlertTitle>
                        <AlertDescription>
                            Saldo inicial más movimientos da{' '}
                            {money(
                                statement.opening_balance +
                                    statement.movements_total,
                            )}
                            , pero el saldo final es{' '}
                            {money(statement.closing_balance)}. Puede faltar una
                            fila o estar mal un saldo: revisá el archivo, borrá
                            este extracto e importalo de nuevo.
                        </AlertDescription>
                    </Alert>
                )}
                {systemDifference !== null && systemDifference !== 0 && (
                    <Alert data-system-difference>
                        <AlertTitle>
                            Diferencia con el sistema: {money(systemDifference)}
                        </AlertTitle>
                        <AlertDescription>
                            Lo que el banco tiene de más (o de menos, si es
                            negativo) frente a lo registrado en la cuenta.
                            Cruzar las líneas con los movimientos explica la
                            diferencia.
                        </AlertDescription>
                    </Alert>
                )}
                {statement.duplicates > 0 && (
                    <p
                        className="text-sm text-muted-foreground"
                        data-duplicates
                    >
                        De {statement.rows_read} filas, {statement.duplicates}{' '}
                        ya estaban en otro extracto y no se repitieron.
                    </p>
                )}

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm" data-counts>
                        {(Object.keys(STATUS) as Status[])
                            .filter((status) => counts[status] > 0)
                            .map(
                                (status) =>
                                    `${STATUS[status]}: ${counts[status]}`,
                            )
                            .join(' · ')}
                    </p>
                    {can.manage && counts.pending > 0 && (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => post(propose(statement.id).url)}
                            data-propose
                        >
                            Buscar coincidencias
                        </Button>
                    )}
                </div>

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-3 py-2 font-medium">Fecha</th>
                                <th className="px-3 py-2 font-medium">
                                    Descripción
                                </th>
                                <th className="px-3 py-2 text-right font-medium">
                                    Monto
                                </th>
                                <th className="hidden px-3 py-2 text-right font-medium sm:table-cell">
                                    Saldo
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {lines.map((line) => (
                                <Fragment key={line.id}>
                                    <tr
                                        className="border-t align-top"
                                        data-line={line.row}
                                        data-status={line.status}
                                    >
                                        <td className="px-3 py-2 whitespace-nowrap">
                                            {formatDate(line.posted_on)}
                                        </td>
                                        <td className="px-3 py-2">
                                            {line.description}
                                            {line.reference && (
                                                <span className="block text-xs text-muted-foreground">
                                                    {line.reference}
                                                </span>
                                            )}
                                            <div className="mt-1 flex flex-wrap items-center gap-2">
                                                <Badge
                                                    variant={
                                                        line.status ===
                                                        'pending'
                                                            ? 'secondary'
                                                            : 'outline'
                                                    }
                                                >
                                                    {STATUS[line.status]}
                                                </Badge>
                                                {line.status === 'proposed' &&
                                                    can.manage && (
                                                        <>
                                                            <Button
                                                                size="sm"
                                                                className="h-7"
                                                                onClick={() =>
                                                                    post(
                                                                        confirm(
                                                                            route(
                                                                                line,
                                                                            ),
                                                                        ).url,
                                                                    )
                                                                }
                                                            >
                                                                Confirmar
                                                            </Button>
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                className="h-7"
                                                                onClick={() =>
                                                                    post(
                                                                        reject(
                                                                            route(
                                                                                line,
                                                                            ),
                                                                        ).url,
                                                                    )
                                                                }
                                                            >
                                                                Descartar
                                                            </Button>
                                                        </>
                                                    )}
                                                {[
                                                    'pending',
                                                    'proposed',
                                                ].includes(line.status) &&
                                                    can.manage && (
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            className="h-7"
                                                            onClick={() =>
                                                                setOpen(
                                                                    open ===
                                                                        line.id
                                                                        ? null
                                                                        : line.id,
                                                                )
                                                            }
                                                            data-resolve
                                                        >
                                                            {open === line.id
                                                                ? 'Cerrar'
                                                                : 'Resolver'}
                                                        </Button>
                                                    )}
                                                {[
                                                    'matched',
                                                    'registered',
                                                    'ignored',
                                                ].includes(line.status) &&
                                                    can.manage && (
                                                        <button
                                                            type="button"
                                                            className="text-xs text-muted-foreground underline underline-offset-2"
                                                            onClick={() =>
                                                                post(
                                                                    undo(
                                                                        route(
                                                                            line,
                                                                        ),
                                                                    ).url,
                                                                )
                                                            }
                                                            data-undo
                                                        >
                                                            Deshacer
                                                        </button>
                                                    )}
                                            </div>
                                            {line.matches.length > 0 && (
                                                <ul
                                                    className="mt-1 space-y-0.5 text-xs text-muted-foreground"
                                                    data-matches
                                                >
                                                    {line.matches.map(
                                                        (match) => (
                                                            <li
                                                                key={`${match.type}:${match.id}`}
                                                            >
                                                                {line.status ===
                                                                    'proposed' &&
                                                                    '¿Es '}
                                                                {movement(
                                                                    match,
                                                                )}
                                                                {line.status ===
                                                                'proposed'
                                                                    ? '?'
                                                                    : line
                                                                            .matches
                                                                            .length >
                                                                        1
                                                                      ? ` · ${money(match.amount)}`
                                                                      : ''}
                                                            </li>
                                                        ),
                                                    )}
                                                </ul>
                                            )}
                                            {line.note && (
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {line.note}
                                                </p>
                                            )}
                                        </td>
                                        <td
                                            className={cn(
                                                'px-3 py-2 text-right whitespace-nowrap',
                                                line.amount < 0 &&
                                                    'text-destructive',
                                            )}
                                        >
                                            {money(line.amount)}
                                        </td>
                                        <td className="hidden px-3 py-2 text-right whitespace-nowrap text-muted-foreground sm:table-cell">
                                            {line.balance === null
                                                ? '—'
                                                : money(line.balance)}
                                        </td>
                                    </tr>
                                    {open === line.id &&
                                        options &&
                                        ['pending', 'proposed'].includes(
                                            line.status,
                                        ) && (
                                            <tr>
                                                <td
                                                    colSpan={4}
                                                    className="px-3 pb-3"
                                                >
                                                    <StatementLinePanel
                                                        statement={statement.id}
                                                        line={line}
                                                        candidates={candidates}
                                                        options={options}
                                                        money={money}
                                                    />
                                                </td>
                                            </tr>
                                        )}
                                </Fragment>
                            ))}
                        </tbody>
                    </table>
                </div>

                <div className="flex flex-wrap gap-3">
                    <Button variant="outline" asChild>
                        <Link href={index(treasury.id)}>
                            Volver a los extractos
                        </Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <a href={download(statement.id).url}>
                            Bajar el archivo
                        </a>
                    </Button>
                    {can.delete && (
                        <Button
                            variant="destructive"
                            onClick={remove}
                            data-delete
                        >
                            Borrar extracto
                        </Button>
                    )}
                </div>
            </div>
        </>
    );
}
