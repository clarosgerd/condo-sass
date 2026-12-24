import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Field } from '@/components/tenancy/field';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import type { BudgetStatus } from '@/lib/budgets';
import { BUDGET_VARIANT, spread } from '@/lib/budgets';
import { formatDateTime, formatMoney, formatShortMonth } from '@/lib/format';
import { toInput, toMinor } from '@/lib/rates';
import {
    approve,
    discard,
    execution,
    index,
    observe,
    publish,
    reformulate,
    show,
    submit,
    update,
} from '@/routes/condominium/billing/budgets';

const textareaClass =
    'w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm';

type Account = { id: number; label: string; type: 'income' | 'expense' };
type Amounts = Record<number, number[]>;
type Version = {
    version: number;
    status: BudgetStatus;
    status_label: string;
    notes: string | null;
    amounts: Amounts;
    submitted_at: string | null;
    observation: string | null;
    observed_at: string | null;
    observed_by: string | null;
    approved_at: string | null;
    approved_by: string | null;
    published_at: string | null;
};
type Suggestions = { previous: Amounts; actual: Amounts; rates: Amounts };

const MONTHS = Array.from({ length: 12 }, (_, month) =>
    formatShortMonth(`2026-${String(month + 1).padStart(2, '0')}-01`),
);
const sum = (values: number[]) => values.reduce((a, b) => a + b, 0);
const emptyRow = () => Array.from({ length: 12 }, () => '');
const toRow = (values: number[] | undefined) =>
    values === undefined
        ? emptyRow()
        : values.map((value) => (value === 0 ? '' : toInput(value)));
const toCents = (row: string[]) =>
    row.map((value) => (value.trim() === '' ? 0 : (toMinor(value) ?? 0)));

function BudgetPage({
    year,
    accounts,
    approved,
    open,
    versions,
    suggestions,
    can,
}: {
    year: number;
    accounts: Account[];
    approved: Version | null;
    open: Version | null;
    versions: {
        version: number;
        status: BudgetStatus;
        status_label: string;
        approved_at: string | null;
        approved_by: string | null;
    }[];
    suggestions: Suggestions | null;
    can: {
        edit: boolean;
        submit: boolean;
        discard: boolean;
        reformulate: boolean;
        review: boolean;
        publish: boolean;
    };
}) {
    const { tenant } = useTenant();
    const money = (value: number) => formatMoney(value, tenant?.currency);
    const [showing, setShowing] = useState<'open' | 'approved'>(
        open ? 'open' : 'approved',
    );
    const current = showing === 'open' ? (open ?? approved) : approved;
    const base = open ?? approved;
    const form = useForm<{ lines: Record<number, string[]>; notes: string }>({
        lines: Object.fromEntries(
            accounts.map((account) => [
                account.id,
                toRow(base?.amounts[account.id]),
            ]),
        ),
        notes: base?.notes ?? '',
    });
    const review = useForm({ reason: '' });

    const setMonth = (account: number, month: number, value: string) =>
        form.setData('lines', {
            ...form.data.lines,
            [account]: form.data.lines[account].map((old, i) =>
                i === month ? value : old,
            ),
        });
    const spreadTotal = (account: number, value: string) => {
        const total = toMinor(value);

        if (total !== null) {
            form.setData('lines', {
                ...form.data.lines,
                [account]: toRow(spread(total)),
            });
        }
    };
    const fill = (from: Amounts, what: string) => {
        if (
            confirm(
                `¿Completar con ${what}? Se reemplazan los meses de las cuentas que tienen datos; las demás quedan como están.`,
            )
        ) {
            const lines = { ...form.data.lines };

            for (const account of accounts) {
                if (from[account.id] !== undefined) {
                    lines[account.id] = toRow(from[account.id]);
                }
            }

            form.setData('lines', lines);
        }
    };
    const save = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            notes: data.notes,
            lines: accounts.map((account) => ({
                account_id: account.id,
                amounts: data.lines[account.id],
            })),
        }));
        form.put(update(year).url, { preserveScroll: true });
    };
    const post = (url: string, message: string) => {
        if (confirm(message)) {
            router.post(url, {}, { preserveScroll: true });
        }
    };

    const amountsFor = (account: number): number[] =>
        can.edit
            ? toCents(form.data.lines[account])
            : (current?.amounts[account] ?? Array(12).fill(0));
    const visible = accounts.filter(
        (account) => can.edit || current?.amounts[account.id] !== undefined,
    );
    const totals = (type: Account['type']) =>
        Array.from({ length: 12 }, (_, month) =>
            sum(
                visible
                    .filter((account) => account.type === type)
                    .map((account) => amountsFor(account.id)[month]),
            ),
        );
    const income = totals('income');
    const expense = totals('expense');
    const result = income.map((value, month) => value - expense[month]);

    const section = (type: Account['type'], title: string) => {
        const rows = visible.filter((account) => account.type === type);
        const total = type === 'income' ? income : expense;

        return (
            <tbody data-section={type}>
                <tr className="bg-muted/50">
                    <th
                        colSpan={14}
                        className="px-3 py-2 text-left font-medium"
                    >
                        {title}
                    </th>
                </tr>
                {rows.length === 0 && (
                    <tr className="border-t">
                        <td
                            colSpan={14}
                            className="px-3 py-3 text-muted-foreground"
                        >
                            Sin cuentas.
                        </td>
                    </tr>
                )}
                {rows.map((account) => (
                    <tr
                        key={account.id}
                        className="border-t"
                        data-account={account.label}
                    >
                        <td className="sticky left-0 min-w-48 bg-background px-3 py-1">
                            {account.label}
                        </td>
                        {MONTHS.map((label, month) => (
                            <td key={label} className="px-1 py-1 text-right">
                                {can.edit ? (
                                    <Input
                                        aria-label={`${account.label}, ${label}`}
                                        value={
                                            form.data.lines[account.id][month]
                                        }
                                        onChange={(event) =>
                                            setMonth(
                                                account.id,
                                                month,
                                                event.target.value,
                                            )
                                        }
                                        inputMode="decimal"
                                        className="w-24 text-right"
                                    />
                                ) : (
                                    <span className="px-2 whitespace-nowrap">
                                        {money(amountsFor(account.id)[month])}
                                    </span>
                                )}
                            </td>
                        ))}
                        <td className="px-1 py-1 text-right">
                            {can.edit ? (
                                <Input
                                    key={sum(amountsFor(account.id))}
                                    aria-label={`${account.label}, total del año`}
                                    title="Escribí el total del año y se reparte en partes iguales"
                                    defaultValue={
                                        sum(amountsFor(account.id)) === 0
                                            ? ''
                                            : toInput(
                                                  sum(amountsFor(account.id)),
                                              )
                                    }
                                    onBlur={(event) =>
                                        event.target.value !==
                                            (sum(amountsFor(account.id)) === 0
                                                ? ''
                                                : toInput(
                                                      sum(
                                                          amountsFor(
                                                              account.id,
                                                          ),
                                                      ),
                                                  )) &&
                                        spreadTotal(
                                            account.id,
                                            event.target.value,
                                        )
                                    }
                                    inputMode="decimal"
                                    className="w-28 text-right font-medium"
                                />
                            ) : (
                                <span className="px-2 font-medium whitespace-nowrap">
                                    {money(sum(amountsFor(account.id)))}
                                </span>
                            )}
                        </td>
                    </tr>
                ))}
                {totalRow(`Total ${title.toLowerCase()}`, total)}
            </tbody>
        );
    };
    const totalRow = (label: string, values: number[]) => (
        <tr className="border-t font-medium" data-total={label}>
            <td className="sticky left-0 bg-background px-3 py-2">{label}</td>
            {values.map((value, month) => (
                <td
                    key={MONTHS[month]}
                    className="px-3 py-2 text-right whitespace-nowrap"
                >
                    {money(value)}
                </td>
            ))}
            <td className="px-3 py-2 text-right whitespace-nowrap">
                {money(sum(values))}
            </td>
        </tr>
    );

    return (
        <>
            <Head title={`Presupuesto ${year}`} />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title={`Presupuesto ${year}`}
                        description={
                            can.edit
                                ? 'Por cuenta y por mes. En el total del año podés escribir un monto y se reparte en partes iguales.'
                                : 'Por cuenta y por mes.'
                        }
                    />
                    <div className="flex flex-wrap gap-2">
                        {approved && (
                            <Badge variant="default">
                                Rige la versión {approved.version}, aprobada
                            </Badge>
                        )}
                        {open && (
                            <Badge variant={BUDGET_VARIANT[open.status]}>
                                {approved
                                    ? `Versión ${open.version}: ${open.status_label.toLowerCase()}`
                                    : open.status_label}
                            </Badge>
                        )}
                    </div>
                </div>

                {open?.status === 'observed' && open.observation && (
                    <Alert variant="destructive" data-observation>
                        <AlertTitle>Observado por el directorio</AlertTitle>
                        <AlertDescription>
                            <p>{open.observation}</p>
                            <p>
                                {open.observed_by ?? '—'}
                                {open.observed_at &&
                                    ` · ${formatDateTime(open.observed_at)}`}
                            </p>
                        </AlertDescription>
                    </Alert>
                )}
                {open?.status === 'submitted' && !can.review && (
                    <Alert>
                        <AlertTitle>
                            Esperando la aprobación del directorio
                        </AlertTitle>
                        <AlertDescription>
                            Mientras tanto no se cambia.
                            {approved &&
                                ` Sigue rigiendo la versión ${approved.version}.`}
                        </AlertDescription>
                    </Alert>
                )}
                {approved && showing === 'approved' && (
                    <p className="text-sm text-muted-foreground" data-approved>
                        Aprobado por {approved.approved_by ?? '—'}
                        {approved.approved_at &&
                            ` el ${formatDateTime(approved.approved_at)}`}
                        .
                        {approved.published_at &&
                            ` Publicado para los residentes el ${formatDateTime(approved.published_at)}.`}
                    </p>
                )}
                {approved && (
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <Link href={execution(year)}>Ver la ejecución</Link>
                        </Button>
                        {can.publish && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    post(
                                        publish(year).url,
                                        `¿Publicar el presupuesto de ${year} para los residentes? Queda en Documentos un PDF con los totales por cuenta, sin las notas, y se les avisa con un comunicado.`,
                                    )
                                }
                            >
                                Publicar para residentes
                            </Button>
                        )}
                    </div>
                )}

                {open && approved && !can.edit && (
                    <div className="flex gap-2">
                        <Button
                            size="sm"
                            variant={showing === 'open' ? 'default' : 'outline'}
                            onClick={() => setShowing('open')}
                        >
                            Versión {open.version} (
                            {open.status_label.toLowerCase()})
                        </Button>
                        <Button
                            size="sm"
                            variant={
                                showing === 'approved' ? 'default' : 'outline'
                            }
                            onClick={() => setShowing('approved')}
                        >
                            Versión {approved.version} (aprobada)
                        </Button>
                    </div>
                )}

                {can.edit && suggestions && (
                    <section className="flex flex-wrap items-center gap-2 text-sm">
                        <span className="text-muted-foreground">
                            Completar con:
                        </span>
                        {(
                            [
                                [
                                    'previous',
                                    `El presupuesto de ${year - 1}`,
                                    `el presupuesto de ${year - 1}`,
                                ],
                                [
                                    'actual',
                                    `Lo real de ${year - 1}`,
                                    `lo cobrado y gastado en ${year - 1}`,
                                ],
                                [
                                    'rates',
                                    'Lo que emiten las tarifas',
                                    'lo que emitirían las tarifas en cada mes',
                                ],
                            ] as const
                        ).map(([key, label, what]) => (
                            <Button
                                key={key}
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={
                                    Object.keys(suggestions[key]).length === 0
                                }
                                onClick={() => fill(suggestions[key], what)}
                            >
                                {label}
                            </Button>
                        ))}
                    </section>
                )}

                <form onSubmit={save} className="space-y-4">
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead>
                                <tr>
                                    <th className="sticky left-0 bg-background px-3 py-2 text-left font-medium">
                                        Cuenta
                                    </th>
                                    {MONTHS.map((label) => (
                                        <th
                                            key={label}
                                            className="px-3 py-2 text-right font-medium capitalize"
                                        >
                                            {label}
                                        </th>
                                    ))}
                                    <th className="px-3 py-2 text-right font-medium">
                                        Total
                                    </th>
                                </tr>
                            </thead>
                            {section('income', 'Ingresos')}
                            {section('expense', 'Egresos')}
                            <tbody>{totalRow('Resultado', result)}</tbody>
                        </table>
                    </div>
                    <InputError message={form.errors.lines} />

                    {can.edit ? (
                        <>
                            <Field
                                id="notes"
                                label="Notas"
                                hint="Opcional: los supuestos (aumento de la expensa, obras previstas), para el directorio."
                                error={form.errors.notes}
                            >
                                <textarea
                                    id="notes"
                                    value={form.data.notes}
                                    onChange={(event) =>
                                        form.setData(
                                            'notes',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={2000}
                                    rows={3}
                                    className={textareaClass}
                                />
                            </Field>
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    Guardar borrador
                                </Button>
                                {can.submit && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={form.isDirty}
                                        title={
                                            form.isDirty
                                                ? 'Guardá los cambios antes de enviarlo'
                                                : undefined
                                        }
                                        onClick={() =>
                                            post(
                                                submit(year).url,
                                                `¿Mandar el presupuesto de ${year} al directorio? Hasta que lo aprueben u observen no se cambia.`,
                                            )
                                        }
                                    >
                                        Enviar al directorio
                                    </Button>
                                )}
                                {can.discard && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        onClick={() =>
                                            confirm(
                                                approved
                                                    ? `¿Descartar la versión ${open?.version}? Sigue rigiendo la ${approved.version}.`
                                                    : `¿Descartar el borrador de ${year}?`,
                                            ) &&
                                            router.delete(discard(year).url)
                                        }
                                    >
                                        Descartar borrador
                                    </Button>
                                )}
                            </div>
                        </>
                    ) : (
                        current?.notes && (
                            <section className="space-y-1 text-sm">
                                <h2 className="text-muted-foreground">Notas</h2>
                                <p className="whitespace-pre-line">
                                    {current.notes}
                                </p>
                            </section>
                        )
                    )}
                </form>

                {can.reformulate && (
                    <Button
                        variant="outline"
                        onClick={() =>
                            post(
                                reformulate(year).url,
                                `¿Reformular el presupuesto de ${year}? Se abre una versión nueva en borrador; la aprobada sigue rigiendo hasta que el directorio apruebe la nueva.`,
                            )
                        }
                    >
                        Reformular
                    </Button>
                )}

                {can.review && open && (
                    <section
                        className="space-y-3 rounded-lg border p-4"
                        data-review
                    >
                        <h2 className="font-medium">Revisión del directorio</h2>
                        <Button
                            onClick={() =>
                                post(
                                    approve(year).url,
                                    `¿Aprobar el presupuesto de ${year}?${approved ? ` Reemplaza a la versión ${approved.version}.` : ''}`,
                                )
                            }
                        >
                            Aprobar
                        </Button>
                        <form
                            onSubmit={(event) => {
                                event.preventDefault();
                                review.post(observe(year).url, {
                                    preserveScroll: true,
                                });
                            }}
                            className="space-y-2"
                        >
                            <Field
                                id="reason"
                                label="O devolvelo con una observación"
                                error={review.errors.reason}
                            >
                                <textarea
                                    id="reason"
                                    value={review.data.reason}
                                    onChange={(event) =>
                                        review.setData(
                                            'reason',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={255}
                                    rows={2}
                                    required
                                    className={textareaClass}
                                />
                            </Field>
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={review.processing}
                            >
                                Observar
                            </Button>
                        </form>
                    </section>
                )}

                {versions.length > 1 && (
                    <section className="space-y-2 text-sm">
                        <h2 className="font-medium">Versiones</h2>
                        <ul className="divide-y rounded-lg border">
                            {versions.map((version) => (
                                <li
                                    key={version.version}
                                    className="flex flex-wrap justify-between gap-2 px-4 py-2"
                                >
                                    <span>Versión {version.version}</span>
                                    <span className="text-muted-foreground">
                                        {version.status_label}
                                        {version.approved_at &&
                                            ` · ${formatDateTime(version.approved_at)}`}
                                        {version.approved_by &&
                                            ` · ${version.approved_by}`}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}

/**
 * Al cambiar de estado (enviado, aprobado, reformulado, descartado) la pantalla se arma de nuevo:
 * el formulario y la versión que se muestra salen de lo que hay ahora.
 */
export default function BudgetShow(props: Parameters<typeof BudgetPage>[0]) {
    const { open, approved } = props;

    return (
        <BudgetPage
            key={`${open?.version ?? 0}-${open?.status ?? ''}-${approved?.version ?? 0}`}
            {...props}
        />
    );
}

BudgetShow.layout = (props: { year: number }) => ({
    breadcrumbs: [
        { title: 'Presupuesto', href: index() },
        { title: String(props.year), href: show(props.year) },
    ],
});
