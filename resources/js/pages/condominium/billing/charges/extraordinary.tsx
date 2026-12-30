import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatMoney, formatNumber } from '@/lib/format';
import { monthLabel } from '@/lib/rates';
import { index, summary } from '@/routes/condominium/billing/charges';
import extraordinary from '@/routes/condominium/billing/charges/extraordinary';
import type { ChargePlanStatus, ExtraordinaryPreview } from '@/types';

type Form = {
    account_id: number | null;
    concept: string;
    month: string;
    due_date: string;
    method: string;
    amount: string;
};

type Props = {
    accounts: { value: number; label: string }[];
    form: Form;
    max_month: string;
    min_due_date: string;
    methods: { value: string; label: string }[];
    preview: ExtraordinaryPreview | null;
};

const statusBadge: Record<
    ChargePlanStatus,
    {
        label: string;
        variant: 'default' | 'secondary' | 'outline' | 'destructive';
    }
> = {
    new: { label: 'Se emite', variant: 'default' },
    existing: { label: 'Ya emitida', variant: 'secondary' },
    exempt: { label: 'Monto 0', variant: 'outline' },
    no_amount: { label: 'Sin alícuota', variant: 'destructive' },
};

const same = (a: Form, b: Form) =>
    a.account_id === b.account_id &&
    a.concept.trim().replace(/\s+/g, ' ') === b.concept &&
    a.month === b.month &&
    a.due_date === b.due_date &&
    a.method === b.method &&
    a.amount.trim().replace(',', '.') === b.amount;

export default function ExtraordinaryCharges({
    accounts,
    form: initial,
    max_month,
    min_due_date,
    methods,
    preview,
}: Props) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [form, setForm] = useState<Form>(initial);
    const [processing, setProcessing] = useState(false);

    const set = (changes: Partial<Form>) =>
        setForm((current) => ({ ...current, ...changes }));

    // La vista previa vale para los datos con los que se pidió: si cambian, hay que volver a pedirla.
    const upToDate = preview !== null && same(form, initial);

    const showPreview = () => {
        const query: Record<string, string | number> = {
            concepto: form.concept,
            mes: form.month,
            metodo: form.method,
            monto: form.amount,
        };

        if (form.account_id) {
            query.cuenta = form.account_id;
        }

        if (form.due_date) {
            query.vence = form.due_date;
        }

        router.get(extraordinary.create().url, query, {
            preserveScroll: true,
            replace: true,
        });
    };

    const issue = () => {
        if (!preview || !upToDate) {
            return;
        }

        const { new: count, new_total } = preview.totals;

        if (
            !confirm(
                `¿Emitir "${form.concept}" a ${count} ${count === 1 ? 'unidad' : 'unidades'} por ${formatMoney(new_total, currency)}, con vencimiento el ${formatDate(form.due_date)}?`,
            )
        ) {
            return;
        }

        router.post(
            extraordinary.store().url,
            {
                account_id: form.account_id,
                concept: form.concept,
                period: form.month,
                due_date: form.due_date,
                method: form.method,
                amount: form.amount,
            },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
            },
        );
    };

    const totals = preview?.totals;

    return (
        <>
            <Head title="Cuota extraordinaria" />

            <div className="space-y-6 p-4">
                <Heading
                    title="Emitir cuota extraordinaria"
                    description="Una cuota con nombre, monto y fecha límite propios, para todas las unidades. Si se paga tarde, la multa sale de la regla de mora de la cuenta elegida."
                />

                <div className="grid gap-6 sm:grid-cols-3">
                    <Field
                        id="account"
                        label="Cuenta"
                        hint="Por ejemplo, EXTRA · Cuotas extraordinarias."
                        error={errors.account_id}
                    >
                        <NativeSelect
                            id="account"
                            value={form.account_id ?? ''}
                            onChange={(event) =>
                                set({
                                    account_id: event.target.value
                                        ? Number(event.target.value)
                                        : null,
                                })
                            }
                        >
                            <option value="">Elegí una cuenta</option>
                            {accounts.map((account) => (
                                <option
                                    key={account.value}
                                    value={account.value}
                                >
                                    {account.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field
                        id="concept"
                        label="Concepto"
                        hint="Lo ven los residentes, por ejemplo «Pintura de fachada»."
                        error={errors.concept}
                    >
                        <Input
                            id="concept"
                            value={form.concept}
                            maxLength={120}
                            onChange={(event) =>
                                set({ concept: event.target.value })
                            }
                        />
                    </Field>
                    <Field
                        id="period"
                        label="Mes"
                        hint="Hasta el mes que viene."
                        error={errors.period}
                    >
                        <Input
                            id="period"
                            type="month"
                            value={form.month}
                            max={max_month}
                            onChange={(event) =>
                                event.target.value &&
                                set({ month: event.target.value })
                            }
                        />
                    </Field>
                    <Field id="method" label="Cálculo" error={errors.method}>
                        <NativeSelect
                            id="method"
                            value={form.method}
                            onChange={(event) =>
                                set({ method: event.target.value })
                            }
                        >
                            {methods.map((method) => (
                                <option key={method.value} value={method.value}>
                                    {method.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field
                        id="amount"
                        label={
                            form.method === 'aliquot'
                                ? 'Total a repartir'
                                : 'Monto por unidad'
                        }
                        error={errors.amount}
                    >
                        <Input
                            id="amount"
                            inputMode="decimal"
                            value={form.amount}
                            onChange={(event) =>
                                set({ amount: event.target.value })
                            }
                        />
                    </Field>
                    <Field
                        id="due_date"
                        label="Fecha límite"
                        hint="Desde el día siguiente corre la mora de la cuenta."
                        error={errors.due_date}
                    >
                        <Input
                            id="due_date"
                            type="date"
                            value={form.due_date}
                            min={min_due_date}
                            onChange={(event) =>
                                set({ due_date: event.target.value })
                            }
                        />
                    </Field>
                </div>

                <Button variant="outline" onClick={showPreview}>
                    Ver vista previa
                </Button>

                {preview !== null && totals && (
                    <section className="space-y-4">
                        <div className="space-y-1 text-sm">
                            <p>
                                <span className="font-medium">
                                    {initial.concept}
                                </span>{' '}
                                · {monthLabel(initial.month)}
                                {initial.due_date &&
                                    ` · vence el ${formatDate(initial.due_date)}`}
                            </p>
                            <p>
                                Se emiten{' '}
                                <span className="font-medium">
                                    {formatNumber(totals.new)}{' '}
                                    {totals.new === 1 ? 'cargo' : 'cargos'}
                                </span>{' '}
                                por{' '}
                                <span className="font-medium">
                                    {formatMoney(totals.new_total, currency)}
                                </span>
                                .
                            </p>
                            {(totals.existing > 0 ||
                                totals.exempt > 0 ||
                                totals.no_amount > 0) && (
                                <p className="text-muted-foreground">
                                    {[
                                        totals.existing > 0 &&
                                            `${totals.existing} ya tienen esta cuota`,
                                        totals.exempt > 0 &&
                                            `${totals.exempt} con monto 0`,
                                        totals.no_amount > 0 &&
                                            `${totals.no_amount} sin alícuota`,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                    : no se les emite.
                                </p>
                            )}
                            {!upToDate && (
                                <p className="text-amber-700 dark:text-amber-400">
                                    Cambiaste datos: volvé a ver la vista previa
                                    antes de emitir.
                                </p>
                            )}
                        </div>

                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">
                                            Unidad
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Tipo
                                        </th>
                                        {initial.method === 'aliquot' && (
                                            <th className="px-4 py-2 text-right font-medium">
                                                Alícuota
                                            </th>
                                        )}
                                        <th className="px-4 py-2 text-right font-medium">
                                            Monto
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Estado
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {preview.rows.map((row) => (
                                        <tr key={row.id} className="border-t">
                                            <td className="px-4 py-2 font-medium">
                                                {row.code}
                                            </td>
                                            <td className="px-4 py-2">
                                                {row.type_label}
                                            </td>
                                            {initial.method === 'aliquot' && (
                                                <td className="px-4 py-2 text-right">
                                                    {row.aliquot ?? '—'}
                                                </td>
                                            )}
                                            <td className="px-4 py-2 text-right">
                                                {formatMoney(
                                                    row.amount,
                                                    currency,
                                                )}
                                            </td>
                                            <td className="px-4 py-2">
                                                <Badge
                                                    variant={
                                                        statusBadge[row.status]
                                                            .variant
                                                    }
                                                >
                                                    {
                                                        statusBadge[row.status]
                                                            .label
                                                    }
                                                </Badge>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <Button
                            onClick={issue}
                            disabled={
                                processing ||
                                !upToDate ||
                                totals.new === 0 ||
                                !form.due_date
                            }
                        >
                            {totals.new === 0
                                ? 'No hay cargos nuevos'
                                : `Emitir ${formatNumber(totals.new)} ${totals.new === 1 ? 'cargo' : 'cargos'}`}
                        </Button>
                    </section>
                )}
            </div>
        </>
    );
}

ExtraordinaryCharges.layout = {
    breadcrumbs: [
        { title: 'Cargos', href: summary() },
        { title: 'Generaciones', href: index() },
        { title: 'Cuota extraordinaria', href: extraordinary.create() },
    ],
};
