import { Head, Link, useForm } from '@inertiajs/react';
import { FundMove } from '@/components/billing/fund-move';
import { TreasuryMove } from '@/components/billing/treasury-move';
import type { FundOption } from '@/lib/funds';
import type { TreasuryForms } from '@/lib/treasuries';
import type { FormEvent, ReactNode } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import {
    index,
    receipt,
    show,
    voidMethod,
} from '@/routes/condominium/billing/expenses';
import { show as showTask } from '@/routes/condominium/tasks';
import type { ExpenseRow } from '@/types';

type ExpenseDetail = ExpenseRow & {
    supplier_nit: string | null;
    task: {
        id: number;
        label: string;
        title: string;
        status_label: string;
        can_view: boolean;
    } | null;
    staff_member: string | null;
    invoice_number: string | null;
    invoice_nit: string | null;
    invoice_authorization: string | null;
    receipt_name: string | null;
    recorded_by: string | null;
    created_at: string | null;
    voided_at: string | null;
    voided_by: string | null;
    void_reason: string | null;
    treasury_id: number;
    treasury: string;
    fund_id: number | null;
    fund: string | null;
};

function Item({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium">{children}</dd>
        </div>
    );
}

export default function ExpenseShow({
    expense,
    treasuries,
    funds,
    can,
}: {
    expense: ExpenseDetail;
    treasuries: TreasuryForms;
    funds: FundOption[];
    can: { void: boolean; move: boolean };
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const timezone = tenant?.timezone;
    const invoice =
        expense.invoice_number ||
        expense.invoice_nit ||
        expense.invoice_authorization;

    return (
        <>
            <Head title={`Egreso ${expense.number}`} />

            <div className="max-w-4xl space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title={`Egreso ${expense.number} · ${formatMoney(expense.amount, currency)}`}
                        description={expense.description}
                    />
                    <Badge variant={expense.void ? 'outline' : 'secondary'}>
                        {expense.void ? 'Anulado' : 'Registrado'}
                    </Badge>
                </div>

                {expense.void && (
                    <Alert>
                        <AlertDescription>
                            Anulado el{' '}
                            {formatDateTime(expense.voided_at, timezone)}
                            {expense.voided_by
                                ? ` por ${expense.voided_by}`
                                : ''}
                            : {expense.void_reason}. Ya no cuenta en los
                            totales.
                        </AlertDescription>
                    </Alert>
                )}

                <dl className="grid gap-4 text-sm sm:grid-cols-3">
                    <Item label="Fecha">{formatDate(expense.spent_on)}</Item>
                    <Item label="Cuenta">{expense.account}</Item>
                    <Item label="Proveedor">
                        {expense.supplier ?? '—'}
                        {expense.supplier_nit && (
                            <span className="font-normal text-muted-foreground">
                                {' '}
                                · NIT {expense.supplier_nit}
                            </span>
                        )}
                    </Item>
                    {expense.task && (
                        <Item label="Tarea">
                            {expense.task.can_view ? (
                                <Link
                                    href={showTask(expense.task.id)}
                                    className="hover:underline"
                                >
                                    {expense.task.label} · {expense.task.title}
                                </Link>
                            ) : (
                                `${expense.task.label} · ${expense.task.title}`
                            )}
                            <span className="font-normal text-muted-foreground">
                                {' '}
                                · {expense.task.status_label}
                            </span>
                        </Item>
                    )}
                    {expense.staff_member && (
                        <Item label="Sueldo de">{expense.staff_member}</Item>
                    )}
                    <Item label="Forma de pago">{expense.method_label}</Item>
                    <Item label="Caja">
                        <TreasuryMove
                            kind="expense"
                            id={expense.id}
                            treasuryId={expense.treasury_id}
                            treasury={expense.treasury}
                            treasuries={treasuries}
                            canMove={can.move}
                        />
                    </Item>
                    <Item label="Fondo">
                        <FundMove
                            expenseId={expense.id}
                            fundId={expense.fund_id}
                            fund={expense.fund}
                            funds={funds}
                            canChange={can.move}
                        />
                    </Item>
                    <Item label="Referencia">{expense.reference ?? '—'}</Item>
                    <Item label="Comprobante">
                        {expense.has_receipt ? (
                            <a
                                href={receipt(expense.id).url}
                                className="hover:underline"
                            >
                                {expense.receipt_name ?? 'Bajar'}
                            </a>
                        ) : (
                            '—'
                        )}
                    </Item>
                </dl>

                {invoice && (
                    <section className="space-y-2">
                        <Heading variant="small" title="Factura" />
                        <dl className="grid gap-4 text-sm sm:grid-cols-3">
                            <Item label="N.º de factura">
                                {expense.invoice_number ?? '—'}
                            </Item>
                            <Item label="NIT">
                                {expense.invoice_nit ?? '—'}
                            </Item>
                            <Item label="Autorización o CUF">
                                <span className="break-all">
                                    {expense.invoice_authorization ?? '—'}
                                </span>
                            </Item>
                        </dl>
                    </section>
                )}

                <p className="text-sm text-muted-foreground">
                    Registrado
                    {expense.recorded_by
                        ? ` por ${expense.recorded_by}`
                        : ''}{' '}
                    el {formatDateTime(expense.created_at, timezone)}.
                </p>

                {can.void && <VoidForm expense={expense} />}

                <Button variant="outline" asChild>
                    <Link href={index()}>Volver a los egresos</Link>
                </Button>
            </div>
        </>
    );
}

function VoidForm({ expense }: { expense: ExpenseDetail }) {
    const form = useForm({ reason: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (confirm(`¿Anular el egreso ${expense.number}?`)) {
            form.post(voidMethod(expense.id).url, { preserveScroll: true });
        }
    };

    return (
        <form onSubmit={submit} className="space-y-3 rounded-lg border p-4">
            <Heading
                variant="small"
                title="Anular el egreso"
                description="Queda a la vista como anulado, con el motivo, y deja de contar. Si el error era de datos, cargalo de nuevo."
            />
            <Field id="reason" label="Motivo" error={form.errors.reason}>
                <Input
                    id="reason"
                    value={form.data.reason}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                    maxLength={255}
                    required
                />
            </Field>
            <Button
                type="submit"
                variant="destructive"
                disabled={form.processing}
            >
                Anular egreso
            </Button>
        </form>
    );
}

ExpenseShow.layout = (props: { expense: ExpenseDetail }) => ({
    breadcrumbs: [
        { title: 'Egresos', href: index() },
        { title: props.expense.number, href: show(props.expense.id) },
    ],
});
