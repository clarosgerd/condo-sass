import { Head, Link, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';
import {
    destroy,
    download,
    index,
} from '@/routes/condominium/billing/treasuries/statements';

type Line = {
    id: number;
    row: number;
    posted_on: string;
    description: string;
    reference: string | null;
    amount: number;
    balance: number | null;
    status: 'pending' | 'proposed' | 'matched' | 'registered' | 'ignored';
};

const STATUS: Record<Line['status'], string> = {
    pending: 'Sin cruzar',
    proposed: 'Propuesta',
    matched: 'Cruzada',
    registered: 'Registrada',
    ignored: 'Ignorada',
};

/** CO1 (CON-01): un extracto importado, si cuadra, y sus líneas. El cruce con el sistema es CO2. */
export default function BankStatementShow({
    treasury,
    statement,
    lines,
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
    can: { delete: boolean };
}) {
    const { tenant } = useTenant();
    const money = (amount: number) => formatMoney(amount, tenant?.currency);
    const systemDifference =
        statement.system_balance === null
            ? null
            : statement.closing_balance - statement.system_balance;
    const remove = () => {
        if (window.confirm('Se borra el extracto con sus líneas. ¿Seguro?')) {
            router.delete(destroy(statement.id).url);
        }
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
                                <th className="hidden px-3 py-2 font-medium sm:table-cell">
                                    Estado
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {lines.map((line) => (
                                <tr
                                    key={line.id}
                                    className="border-t align-top"
                                    data-line={line.row}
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
                                    <td className="hidden px-3 py-2 sm:table-cell">
                                        <Badge variant="outline">
                                            {STATUS[line.status]}
                                        </Badge>
                                    </td>
                                </tr>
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
