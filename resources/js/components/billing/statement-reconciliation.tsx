import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { ExportMenu } from '@/components/export-menu';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import {
    close,
    reopen,
} from '@/routes/condominium/billing/treasuries/statements';

type Item = {
    date: string;
    label: string;
    detail: string | null;
    amount: number;
};

export type Reconciliation = {
    bank: number;
    system: number | null;
    transit: Item[];
    transit_total: number;
    later: Item[];
    later_total: number;
    ignored: Item[];
    ignored_total: number;
    unresolved: number;
    difference: number | null;
    balanced: boolean;
};

/**
 * CO2b (CON-05): si el extracto cuadra con el sistema, el cierre y la reapertura, y el reporte en
 * Excel y PDF.
 */
export function StatementReconciliation({
    statement,
    result,
    money,
    can,
}: {
    statement: {
        id: number;
        period_to: string;
        closed_at: string | null;
        closed_by: string | null;
        reopened_at: string | null;
        reopen_reason: string | null;
    };
    result: Reconciliation;
    money: (amount: number) => string;
    can: { close: boolean; reopen: boolean };
}) {
    const closeForm = useForm({});
    const reopenForm = useForm({ reason: '' });
    const closeErrors = closeForm.errors as Record<string, string | undefined>;
    // Del banco al sistema: lo que está en tránsito con su signo, menos lo que el banco tiene y el
    // sistema todavía no (registrado después, no corresponde).
    const expected =
        result.bank +
        result.transit_total -
        result.later_total -
        result.ignored_total;
    const submit =
        (action: () => void) =>
        (event: FormEvent): void => {
            event.preventDefault();
            action();
        };
    const keep = { preserveScroll: true };

    const row = (
        label: string,
        amount: number | null,
        items: Item[] = [],
        strong = false,
    ) => (
        <div className="py-2">
            <div
                className={cn(
                    'flex items-baseline justify-between gap-4',
                    strong && 'font-medium',
                )}
            >
                <dt>{label}</dt>
                <dd className="whitespace-nowrap">
                    {amount === null ? '—' : money(amount)}
                </dd>
            </div>
            {items.length > 0 && (
                <ul className="mt-1 space-y-0.5 text-xs text-muted-foreground">
                    {items.map((item, i) => (
                        <li
                            key={`${item.date}-${i}`}
                            className="flex justify-between gap-4"
                        >
                            <span className="min-w-0">
                                {formatDate(item.date)} · {item.label}
                                {item.detail && ` · ${item.detail}`}
                            </span>
                            <span className="whitespace-nowrap">
                                {money(item.amount)}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );

    return (
        <section
            className="space-y-4 rounded-lg border p-4"
            data-reconciliation
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="font-medium">Conciliación</h2>
                <ExportMenu
                    type="billing.bank-reconciliation"
                    filters={{ statement: statement.id }}
                />
            </div>

            <dl className="divide-y text-sm">
                {row(
                    `Saldo según el banco al ${formatDate(statement.period_to)}`,
                    result.bank,
                )}
                {row(
                    'En tránsito: está en el sistema y el banco todavía no lo muestra',
                    result.transit_total,
                    result.transit,
                )}
                {row(
                    'Menos: el banco ya lo tiene y el sistema lo registró después',
                    result.later_total,
                    result.later,
                )}
                {row(
                    'Menos: líneas que no corresponden',
                    result.ignored_total,
                    result.ignored,
                )}
                {row('Debería dar el sistema', expected, [], true)}
                {row('Dice el sistema', result.system, [], true)}
                <div
                    className={cn(
                        'flex items-baseline justify-between gap-4 py-2 font-medium',
                        result.difference !== null &&
                            result.difference !== 0 &&
                            'text-destructive',
                    )}
                    data-difference
                >
                    <dt>Diferencia</dt>
                    <dd className="whitespace-nowrap">
                        {result.difference === null
                            ? '—'
                            : money(result.difference)}
                    </dd>
                </div>
            </dl>

            {statement.closed_at ? (
                <div className="space-y-3">
                    <Alert data-closed>
                        <AlertTitle>Conciliación cerrada</AlertTitle>
                        <AlertDescription>
                            El {formatDate(statement.closed_at)}
                            {statement.closed_by &&
                                `, por ${statement.closed_by}`}
                            . Lo conciliado no se anula ni cambia de caja sin
                            reabrirla.
                        </AlertDescription>
                    </Alert>
                    {can.reopen && (
                        <form
                            className="flex flex-col gap-2 sm:flex-row sm:items-start"
                            onSubmit={submit(() =>
                                reopenForm.post(reopen(statement.id).url, keep),
                            )}
                        >
                            <div className="min-w-0 flex-1 space-y-1">
                                <Input
                                    aria-label="Motivo para reabrir"
                                    placeholder="Motivo para reabrir"
                                    value={reopenForm.data.reason}
                                    maxLength={255}
                                    onChange={(event) =>
                                        reopenForm.setData(
                                            'reason',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={reopenForm.errors.reason}
                                />
                            </div>
                            <Button
                                type="submit"
                                variant="outline"
                                className="self-start"
                                disabled={reopenForm.processing}
                            >
                                Reabrir
                            </Button>
                        </form>
                    )}
                </div>
            ) : (
                <div className="space-y-2">
                    {statement.reopen_reason && statement.reopened_at && (
                        <p className="text-xs text-muted-foreground">
                            Reabierta el {formatDate(statement.reopened_at)}:{' '}
                            {statement.reopen_reason}
                        </p>
                    )}
                    {result.system === null ? (
                        <p className="text-sm text-muted-foreground">
                            Para conciliar, cargá el saldo inicial de la cuenta
                            en Cajas.
                        </p>
                    ) : result.unresolved > 0 ? (
                        <p
                            className="text-sm text-muted-foreground"
                            data-unresolved
                        >
                            {result.unresolved === 1
                                ? 'Queda una línea por revisar'
                                : `Quedan ${result.unresolved} líneas por revisar`}{' '}
                            hasta el {formatDate(statement.period_to)}.
                        </p>
                    ) : (
                        result.difference !== 0 && (
                            <p className="text-sm text-muted-foreground">
                                No cuadra: puede faltar registrar un movimiento
                                o estar cruzado con el monto equivocado.
                            </p>
                        )
                    )}
                    {can.close && (
                        <>
                            <Button
                                disabled={
                                    !result.balanced || closeForm.processing
                                }
                                onClick={() =>
                                    closeForm.post(
                                        close(statement.id).url,
                                        keep,
                                    )
                                }
                                data-close
                            >
                                Cerrar conciliación
                            </Button>
                            <InputError message={closeErrors.statement} />
                        </>
                    )}
                </div>
            )}
        </section>
    );
}
