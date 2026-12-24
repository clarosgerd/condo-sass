import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import type { FormEvent } from 'react';
import { BudgetComparison } from '@/components/billing/budget-comparison';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Field } from '@/components/tenancy/field';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import {
    formatDate,
    formatDateTime,
    formatMoney,
    formatMonthYear,
} from '@/lib/format';
import { MONTHLY_REPORT_VARIANT } from '@/lib/monthly-reports';
import { toInput } from '@/lib/rates';
import { index as documents } from '@/routes/condominium/community/documents';
import {
    approve,
    close,
    index,
    observe,
    pdf,
    show,
    update,
} from '@/routes/condominium/billing/monthly-reports';
import type { MonthlyReportData, MonthlyReportStatus } from '@/types';

const textareaClass =
    'w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm';

type Stamp = { at: string; by: string | null } | null;

export default function MonthlyReportShow({
    period,
    status,
    status_label,
    is_first,
    opening_balance,
    notes,
    data,
    live,
    blockers,
    closed,
    observed,
    approved,
    can,
}: {
    period: string;
    status: MonthlyReportStatus;
    status_label: string;
    is_first: boolean;
    opening_balance: number | null;
    notes: string | null;
    data: MonthlyReportData;
    live: boolean;
    blockers: string[];
    closed: Stamp;
    observed: { reason: string; at: string | null; by: string | null } | null;
    approved: (Stamp & { document_id: number | null }) | null;
    can: { edit: boolean; review: boolean };
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const money = (amount: number) => formatMoney(amount, currency);
    const month = formatMonthYear(`${period}-01`);

    const draft = useForm({
        notes: notes ?? '',
        opening_balance:
            opening_balance === null
                ? ''
                : opening_balance < 0
                  ? `-${toInput(-opening_balance)}`
                  : toInput(opening_balance),
    });
    const review = useForm({ reason: '' });
    const pageError = usePage().props.errors.report;

    const save = (event: FormEvent) => {
        event.preventDefault();
        draft.put(update(period).url, { preserveScroll: true });
    };
    const closeReport = () => {
        if (
            confirm(
                `¿Cerrar la rendición de ${month}? Los números quedan fijos y el mes no admite egresos nuevos ni anulaciones.`,
            )
        ) {
            router.post(close(period).url, {}, { preserveScroll: true });
        }
    };
    const approveReport = () => {
        if (
            confirm(
                `¿Aprobar la rendición de ${month}? Se publica para los residentes, con aviso, y ya no cambia.`,
            )
        ) {
            router.post(approve(period).url, {}, { preserveScroll: true });
        }
    };
    const observeReport = (event: FormEvent) => {
        event.preventDefault();
        review.post(observe(period).url, { preserveScroll: true });
    };

    const line = (label: string, amount: number, strong = false) => (
        <tr
            className={strong ? 'border-t font-medium' : 'border-t'}
            data-line={label}
        >
            <td className="px-4 py-2">{label}</td>
            <td className="px-4 py-2 text-right whitespace-nowrap">
                {money(amount)}
            </td>
        </tr>
    );

    return (
        <>
            <Head title={`Rendición de ${month}`} />

            <div className="max-w-4xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="space-y-2">
                        <Heading
                            title={`Rendición de cuentas de ${month}`}
                            description="Por caja: lo que entró y salió en el mes. Un cobro de este mes puede pagar un cargo de otro mes."
                        />
                        <Badge
                            variant={MONTHLY_REPORT_VARIANT[status]}
                            data-status={status}
                        >
                            {status_label}
                        </Badge>
                    </div>
                    <Button variant="outline" asChild>
                        <a href={pdf(period).url}>
                            <Download />
                            Bajar PDF
                        </a>
                    </Button>
                </div>

                {observed && status === 'observed' && (
                    <Alert variant="destructive" data-observation>
                        <AlertTitle>Observada por el directorio</AlertTitle>
                        <AlertDescription>
                            <p>{observed.reason}</p>
                            <p className="text-xs">
                                {observed.by ?? '—'}
                                {observed.at &&
                                    ` · ${formatDateTime(observed.at)}`}
                            </p>
                        </AlertDescription>
                    </Alert>
                )}
                {status === 'closed' && closed && (
                    <Alert>
                        <AlertTitle>
                            Esperando la aprobación del directorio
                        </AlertTitle>
                        <AlertDescription>
                            Cerrada por {closed.by ?? '—'} el{' '}
                            {formatDateTime(closed.at)}. Al aprobarla se publica
                            para los residentes.
                        </AlertDescription>
                    </Alert>
                )}
                {status === 'approved' && approved && (
                    <Alert data-approved>
                        <AlertTitle>Aprobada y publicada</AlertTitle>
                        <AlertDescription>
                            <p>
                                Aprobada por {approved.by ?? '—'} el{' '}
                                {formatDateTime(approved.at)}. La versión para
                                residentes (solo totales) está en{' '}
                                <Link href={documents()} className="underline">
                                    Documentos
                                </Link>
                                .
                            </p>
                        </AlertDescription>
                    </Alert>
                )}
                {live && (
                    <p className="text-sm text-muted-foreground">
                        Borrador: los números se calculan en vivo y quedan fijos
                        al cerrar.
                    </p>
                )}

                <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4 sm:gap-4">
                    {[
                        ['Saldo inicial', data.opening_balance, 'opening'],
                        ['Ingresos', data.income_total, 'income'],
                        ['Egresos', data.expense_total, 'expenses'],
                        ['Saldo final', data.closing_balance, 'closing'],
                    ].map(([label, amount, key]) => (
                        <div
                            key={key}
                            className="rounded-lg border p-4"
                            data-summary={key}
                        >
                            <dt className="text-muted-foreground">{label}</dt>
                            <dd className="text-lg font-semibold whitespace-nowrap sm:text-xl">
                                {money(amount as number)}
                            </dd>
                        </div>
                    ))}
                </dl>

                <section className="space-y-2">
                    <h2 className="font-medium">Ingresos</h2>
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <tbody>
                                {data.income.map((row) =>
                                    line(row.account, row.amount),
                                )}
                                {data.credit !== 0 &&
                                    line(
                                        'A cuenta (saldo a favor)',
                                        data.credit,
                                    )}
                                {data.refunds !== 0 &&
                                    line('Reintegros', data.refunds)}
                                {data.late.amount !== 0 &&
                                    line(
                                        'Registrado después del cierre anterior',
                                        data.late.amount,
                                    )}
                                {line(
                                    'Total ingresos',
                                    data.income_total,
                                    true,
                                )}
                            </tbody>
                        </table>
                    </div>
                </section>

                <section className="space-y-2">
                    <h2 className="font-medium">Egresos</h2>
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <tbody>
                                {data.expenses.length === 0 && (
                                    <tr>
                                        <td className="px-4 py-3 text-muted-foreground">
                                            Sin egresos en el mes.
                                        </td>
                                    </tr>
                                )}
                                {data.expenses.map((group) => (
                                    <ExpenseGroup
                                        key={group.account}
                                        group={group}
                                        money={money}
                                    />
                                ))}
                                {line(
                                    'Total egresos',
                                    data.expense_total,
                                    true,
                                )}
                                {line('Resultado del mes', data.result, true)}
                            </tbody>
                        </table>
                    </div>
                </section>

                {data.budget && (
                    <section className="space-y-2" data-budget>
                        <h2 className="font-medium">
                            Comparación con el presupuesto
                        </h2>
                        <BudgetComparison
                            execution={data.budget}
                            currency={tenant?.currency}
                        />
                        <p className="text-xs text-muted-foreground">
                            Presupuesto {data.budget.year}, versión{' '}
                            {data.budget.version}. El acumulado va de enero a
                            este mes; lo real, por caja, como en Ingresos y
                            egresos.
                        </p>
                    </section>
                )}

                {data.funds && (
                    <section className="space-y-2" data-funds>
                        <h2 className="font-medium">Fondos</h2>
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-muted-foreground">
                                    <tr>
                                        {[
                                            'Fondo',
                                            'Saldo inicial',
                                            'Entró',
                                            'Se gastó',
                                            'Apartado',
                                            'Saldo final',
                                        ].map((label, i) => (
                                            <th
                                                key={label}
                                                className={`px-4 py-2 font-medium ${i === 0 ? 'text-left' : 'text-right'}`}
                                            >
                                                {label}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.funds.lines.map((line) => (
                                        <tr
                                            key={line.name}
                                            className="border-t"
                                            data-fund-line={line.name}
                                        >
                                            <td className="px-4 py-2">
                                                {line.name}
                                                {line.target !== null && (
                                                    <span className="block text-xs text-muted-foreground">
                                                        Meta{' '}
                                                        {money(line.target)}
                                                    </span>
                                                )}
                                            </td>
                                            {[
                                                line.opening,
                                                line.income,
                                                line.expenses,
                                                line.transfers,
                                                line.closing,
                                            ].map((amount, i) => (
                                                <td
                                                    key={i}
                                                    className="px-4 py-2 text-right whitespace-nowrap"
                                                >
                                                    {money(amount)}
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                    <tr className="border-t font-medium">
                                        <td className="px-4 py-2" colSpan={5}>
                                            En fondos
                                        </td>
                                        <td className="px-4 py-2 text-right whitespace-nowrap">
                                            {money(data.funds.total)}
                                        </td>
                                    </tr>
                                    <tr
                                        className="border-t font-medium"
                                        data-free
                                    >
                                        <td className="px-4 py-2" colSpan={5}>
                                            Saldo libre (saldo final − fondos)
                                        </td>
                                        <td
                                            className={`px-4 py-2 text-right whitespace-nowrap ${data.funds.free < 0 ? 'text-destructive' : ''}`}
                                        >
                                            {money(data.funds.free)}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                )}

                {data.treasuries && (
                    <section className="space-y-2" data-treasuries>
                        <h2 className="font-medium">Por caja</h2>
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-muted-foreground">
                                    <tr>
                                        {[
                                            'Caja',
                                            'Saldo inicial',
                                            'Entró',
                                            'Salió',
                                            'Traspasos',
                                            'Saldo final',
                                        ].map((label, i) => (
                                            <th
                                                key={label}
                                                className={`px-4 py-2 font-medium ${i === 0 ? 'text-left' : 'text-right'}`}
                                            >
                                                {label}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.treasuries.lines.map((line) => (
                                        <tr
                                            key={line.name}
                                            className="border-t"
                                            data-treasury-line={line.name}
                                        >
                                            <td className="px-4 py-2">
                                                {line.name}
                                            </td>
                                            {[
                                                line.opening,
                                                line.in,
                                                line.out,
                                                line.transfers_in -
                                                    line.transfers_out,
                                                line.closing,
                                            ].map((amount, i) => (
                                                <td
                                                    key={i}
                                                    className="px-4 py-2 text-right whitespace-nowrap"
                                                >
                                                    {money(amount)}
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                    <tr className="border-t font-medium">
                                        <td className="px-4 py-2">
                                            Total en cajas
                                        </td>
                                        {[
                                            data.treasuries.total.opening,
                                            data.treasuries.total.in,
                                            data.treasuries.total.out,
                                            0,
                                            data.treasuries.total.closing,
                                        ].map((amount, i) => (
                                            <td
                                                key={i}
                                                className="px-4 py-2 text-right whitespace-nowrap"
                                            >
                                                {money(amount)}
                                            </td>
                                        ))}
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        {data.treasuries.difference !== 0 && (
                            <p
                                className="text-xs text-muted-foreground"
                                data-treasury-difference
                            >
                                Lo que hay en las cajas difiere del saldo final
                                en {money(data.treasuries.difference)}: son las
                                garantías en custodia y lo que haya quedado
                                distinto entre el saldo inicial de las cajas y
                                el de la rendición.
                            </p>
                        )}
                    </section>
                )}

                {data.custody.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="font-medium">En custodia</h2>
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <tbody>
                                    {data.custody.map((row) =>
                                        line(row.account, row.amount),
                                    )}
                                </tbody>
                            </table>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            Garantías cobradas en el mes: no son ingreso y no
                            suman al saldo.
                        </p>
                    </section>
                )}

                <section className="space-y-2">
                    <h2 className="font-medium">Cobranza y deuda</h2>
                    <dl className="grid gap-4 text-sm sm:grid-cols-3">
                        <div className="rounded-lg border p-4">
                            <dt className="text-muted-foreground">
                                Cobranza de los cargos del mes
                            </dt>
                            <dd className="text-lg font-semibold">
                                {data.collection.rate === null
                                    ? '—'
                                    : `${data.collection.rate} %`}
                            </dd>
                            <dd className="text-xs text-muted-foreground">
                                {money(data.collection.collected)} de{' '}
                                {money(data.collection.issued)}
                            </dd>
                        </div>
                        <div className="rounded-lg border p-4">
                            <dt className="text-muted-foreground">
                                Deuda vencida al {formatDate(data.debt.as_of)}
                            </dt>
                            <dd className="text-lg font-semibold whitespace-nowrap">
                                {money(data.debt.overdue)}
                            </dd>
                        </div>
                        <div className="rounded-lg border p-4">
                            <dt className="text-muted-foreground">
                                Viviendas en mora
                            </dt>
                            <dd className="text-lg font-semibold">
                                {data.debt.in_arrears} de {data.debt.units}
                            </dd>
                        </div>
                    </dl>
                </section>

                {!can.edit && data.notes && (
                    <section className="space-y-2">
                        <h2 className="font-medium">
                            Notas de la administración
                        </h2>
                        <p className="text-sm whitespace-pre-line">
                            {data.notes}
                        </p>
                    </section>
                )}

                {can.edit && (
                    <form
                        onSubmit={save}
                        className="space-y-4 rounded-lg border p-4"
                    >
                        <h2 className="font-medium">Armar la rendición</h2>
                        {is_first && (
                            <Field
                                id="opening_balance"
                                label="Saldo inicial"
                                hint="Es la primera rendición: el saldo con el que empieza el condominio (en caja y bancos, sin garantías). Las siguientes toman el saldo final de la anterior."
                                error={draft.errors.opening_balance}
                            >
                                <Input
                                    id="opening_balance"
                                    inputMode="decimal"
                                    placeholder="0.00"
                                    value={draft.data.opening_balance}
                                    onChange={(event) =>
                                        draft.setData(
                                            'opening_balance',
                                            event.target.value,
                                        )
                                    }
                                    className="max-w-xs"
                                />
                            </Field>
                        )}
                        <Field
                            id="notes"
                            label="Notas para el directorio"
                            hint="Lo que conviene explicar del mes. No van en la versión para residentes."
                            error={draft.errors.notes}
                        >
                            <textarea
                                id="notes"
                                rows={4}
                                maxLength={5000}
                                value={draft.data.notes}
                                onChange={(event) =>
                                    draft.setData('notes', event.target.value)
                                }
                                className={textareaClass}
                            />
                        </Field>
                        <div className="flex flex-wrap items-center gap-3">
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={draft.processing}
                            >
                                Guardar
                            </Button>
                            <Button
                                type="button"
                                onClick={closeReport}
                                disabled={blockers.length > 0 || draft.isDirty}
                            >
                                Cerrar y enviar al directorio
                            </Button>
                        </div>
                        {draft.isDirty && blockers.length === 0 && (
                            <p className="text-xs text-muted-foreground">
                                Guardá los cambios antes de cerrar.
                            </p>
                        )}
                        {blockers.length > 0 && (
                            <ul
                                className="list-disc pl-5 text-sm text-muted-foreground"
                                data-blockers
                            >
                                {blockers.map((blocker) => (
                                    <li key={blocker}>{blocker}</li>
                                ))}
                            </ul>
                        )}
                        <InputError message={pageError} />
                    </form>
                )}

                {can.review && (
                    <section className="space-y-4 rounded-lg border p-4">
                        <h2 className="font-medium">Revisión del directorio</h2>
                        <Button onClick={approveReport}>
                            Aprobar y publicar
                        </Button>
                        <InputError message={pageError} />
                        <form onSubmit={observeReport} className="space-y-3">
                            <Field
                                id="reason"
                                label="O devolverla con una observación"
                                error={review.errors.reason}
                            >
                                <textarea
                                    id="reason"
                                    rows={3}
                                    maxLength={255}
                                    value={review.data.reason}
                                    onChange={(event) =>
                                        review.setData(
                                            'reason',
                                            event.target.value,
                                        )
                                    }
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
            </div>
        </>
    );
}

function ExpenseGroup({
    group,
    money,
}: {
    group: MonthlyReportData['expenses'][number];
    money: (amount: number) => string;
}) {
    return (
        <>
            <tr className="border-t" data-line={group.account}>
                <td className="px-4 py-2">{group.account}</td>
                <td className="px-4 py-2 text-right whitespace-nowrap">
                    {money(group.amount)}
                </td>
            </tr>
            {group.items.map((item) => (
                <tr
                    key={item.number}
                    className="text-xs text-muted-foreground"
                    data-item={item.number}
                >
                    <td className="py-1 pr-4 pl-8">
                        {formatDate(item.date)} · {item.number} ·{' '}
                        {item.description}
                        {item.supplier && ` · ${item.supplier}`}
                    </td>
                    <td className="px-4 py-1 text-right whitespace-nowrap">
                        {money(item.amount)}
                    </td>
                </tr>
            ))}
        </>
    );
}

MonthlyReportShow.layout = (props: { period: string }) => ({
    breadcrumbs: [
        { title: 'Rendiciones', href: index() },
        {
            title: formatMonthYear(`${props.period}-01`),
            href: show(props.period),
        },
    ],
});
