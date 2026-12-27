import { Head, Link, useForm } from '@inertiajs/react';
import { FundField } from '@/components/billing/fund-field';
import { TreasuryField } from '@/components/billing/treasury-field';
import type { FundOption } from '@/lib/funds';
import type { TreasuryForms } from '@/lib/treasuries';
import type { ChangeEvent, FormEvent } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { create as createAccount } from '@/routes/condominium/billing/accounts';
import { create, index, store } from '@/routes/condominium/billing/expenses';
import { create as createSupplier } from '@/routes/condominium/billing/suppliers';

type NumberOption = { value: number; label: string };
type Option = { value: string; label: string };

export default function ExpensesCreate({
    accounts,
    suppliers,
    tasks,
    staff,
    task_id,
    methods,
    treasuries,
    funds,
    today,
    receipt_max_kb,
    can,
}: {
    accounts: NumberOption[];
    suppliers: NumberOption[];
    tasks: NumberOption[];
    staff: NumberOption[];
    task_id: number | null;
    methods: Option[];
    treasuries: TreasuryForms;
    funds: FundOption[];
    today: string;
    receipt_max_kb: number;
    can: { create_account: boolean; create_supplier: boolean };
}) {
    const form = useForm<{
        account_id: string;
        supplier_id: string;
        task_id: string;
        staff_member_id: string;
        spent_on: string;
        description: string;
        amount: string;
        method: string;
        treasury_id: string;
        fund_id: string;
        reference: string;
        invoice_number: string;
        invoice_nit: string;
        invoice_authorization: string;
        receipt: File | null;
    }>({
        account_id: accounts.length === 1 ? String(accounts[0].value) : '',
        supplier_id: '',
        task_id: task_id === null ? '' : String(task_id),
        staff_member_id: '',
        spent_on: today,
        description: '',
        amount: '',
        method: methods[0]?.value ?? 'cash',
        treasury_id: '',
        fund_id: '',
        reference: '',
        invoice_number: '',
        invoice_nit: '',
        invoice_authorization: '',
        receipt: null,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(store().url, { preserveScroll: true, forceFormData: true });
    };

    const text = (
        key:
            | 'description'
            | 'amount'
            | 'reference'
            | 'invoice_number'
            | 'invoice_nit'
            | 'invoice_authorization',
    ) => ({
        id: key,
        value: form.data[key],
        onChange: (event: ChangeEvent<HTMLInputElement>) =>
            form.setData(key, event.target.value),
    });

    if (accounts.length === 0) {
        return (
            <>
                <Head title="Registrar egreso" />
                <div className="max-w-3xl space-y-4 p-4">
                    <Heading
                        title="Registrar egreso"
                        description="Todavía no hay cuentas de egreso. Creá al menos una (por ejemplo, Servicios básicos o Mantenimiento) en el catálogo de cuentas, con tipo Egreso."
                    />
                    {can.create_account && (
                        <Button asChild>
                            <Link href={createAccount()}>
                                Crear una cuenta de egreso
                            </Link>
                        </Button>
                    )}
                </div>
            </>
        );
    }

    return (
        <>
            <Head title="Registrar egreso" />

            <form onSubmit={submit} className="max-w-3xl space-y-6 p-4">
                <Heading
                    title="Registrar egreso"
                    description="Un gasto del condominio. No se edita: si hay un error, se anula y se carga de nuevo."
                />

                <div className="grid gap-6 sm:grid-cols-2">
                    <Field
                        id="account_id"
                        label="Cuenta"
                        error={form.errors.account_id}
                    >
                        <NativeSelect
                            id="account_id"
                            value={form.data.account_id}
                            onChange={(event) =>
                                form.setData('account_id', event.target.value)
                            }
                            required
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
                        id="supplier_id"
                        label="Proveedor"
                        hint={
                            suppliers.length === 0
                                ? 'Opcional. Todavía no hay proveedores cargados.'
                                : 'Opcional, para gastos chicos.'
                        }
                        error={form.errors.supplier_id}
                    >
                        <div className="flex gap-2">
                            <NativeSelect
                                id="supplier_id"
                                value={form.data.supplier_id}
                                onChange={(event) =>
                                    form.setData(
                                        'supplier_id',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">Sin proveedor</option>
                                {suppliers.map((supplier) => (
                                    <option
                                        key={supplier.value}
                                        value={supplier.value}
                                    >
                                        {supplier.label}
                                    </option>
                                ))}
                            </NativeSelect>
                            {can.create_supplier && (
                                <Button variant="outline" asChild>
                                    <Link href={createSupplier()}>Nuevo</Link>
                                </Button>
                            )}
                        </div>
                    </Field>
                </div>

                {(tasks.length > 0 || staff.length > 0) && (
                    <div className="grid gap-6 sm:grid-cols-2">
                        {tasks.length > 0 && (
                            <Field
                                id="task_id"
                                label="Tarea de mantenimiento"
                                hint="Opcional: si el gasto es de una tarea, suma a su costo."
                                error={form.errors.task_id}
                            >
                                <NativeSelect
                                    id="task_id"
                                    value={form.data.task_id}
                                    onChange={(event) =>
                                        form.setData(
                                            'task_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">Sin tarea</option>
                                    {tasks.map((task) => (
                                        <option
                                            key={task.value}
                                            value={task.value}
                                        >
                                            {task.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                        )}
                        {staff.length > 0 && (
                            <Field
                                id="staff_member_id"
                                label="Sueldo de"
                                hint="Opcional: si es el pago a una persona del personal."
                                error={form.errors.staff_member_id}
                            >
                                <NativeSelect
                                    id="staff_member_id"
                                    value={form.data.staff_member_id}
                                    onChange={(event) =>
                                        form.setData(
                                            'staff_member_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">Nadie</option>
                                    {staff.map((member) => (
                                        <option
                                            key={member.value}
                                            value={member.value}
                                        >
                                            {member.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                        )}
                    </div>
                )}

                <Field
                    id="description"
                    label="Detalle"
                    hint="Qué se pagó: «Factura de luz de noviembre», «Cambio de bomba de agua»."
                    error={form.errors.description}
                >
                    <Input {...text('description')} maxLength={255} required />
                </Field>

                <div className="grid gap-6 sm:grid-cols-3">
                    <Field id="amount" label="Monto" error={form.errors.amount}>
                        <Input
                            {...text('amount')}
                            inputMode="decimal"
                            placeholder="0.00"
                            required
                        />
                    </Field>
                    <Field
                        id="spent_on"
                        label="Fecha"
                        error={form.errors.spent_on}
                    >
                        <Input
                            id="spent_on"
                            type="date"
                            max={today}
                            value={form.data.spent_on}
                            onChange={(event) =>
                                form.setData('spent_on', event.target.value)
                            }
                            required
                        />
                    </Field>
                    <Field
                        id="method"
                        label="Forma de pago"
                        error={form.errors.method}
                    >
                        <NativeSelect
                            id="method"
                            value={form.data.method}
                            onChange={(event) =>
                                form.setData('method', event.target.value)
                            }
                            required
                        >
                            {methods.map((method) => (
                                <option key={method.value} value={method.value}>
                                    {method.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <TreasuryField
                        treasuries={treasuries}
                        method={form.data.method}
                        value={form.data.treasury_id}
                        onChange={(value) => form.setData('treasury_id', value)}
                        error={form.errors.treasury_id}
                    />
                    <FundField
                        funds={funds}
                        value={form.data.fund_id}
                        onChange={(value) => form.setData('fund_id', value)}
                        error={form.errors.fund_id}
                    />
                </div>

                <div className="grid gap-6 sm:grid-cols-2">
                    <Field
                        id="reference"
                        label="Referencia"
                        hint="N.º de transacción o de cheque. Opcional."
                        error={form.errors.reference}
                    >
                        <Input {...text('reference')} maxLength={100} />
                    </Field>
                    <Field
                        id="receipt"
                        label="Comprobante"
                        hint={`Factura o recibo, foto o PDF, hasta ${Math.round(receipt_max_kb / 1024)} MB. Opcional.`}
                        error={form.errors.receipt}
                    >
                        <Input
                            id="receipt"
                            type="file"
                            accept="image/jpeg,image/png,image/webp,application/pdf"
                            onChange={(event) =>
                                form.setData(
                                    'receipt',
                                    event.target.files?.[0] ?? null,
                                )
                            }
                        />
                    </Field>
                </div>

                <fieldset className="space-y-4 rounded-lg border p-4">
                    <legend className="px-1 text-sm font-medium">
                        Datos de la factura
                    </legend>
                    <p className="text-sm text-muted-foreground">
                        Opcionales. Sirven para el libro de compras del
                        contador. Si cargás el número de factura, el código de
                        autorización o CUF es obligatorio.
                    </p>
                    <div className="grid gap-6 sm:grid-cols-3">
                        <Field
                            id="invoice_number"
                            label="N.º de factura"
                            error={form.errors.invoice_number}
                        >
                            <Input
                                {...text('invoice_number')}
                                inputMode="numeric"
                                maxLength={20}
                            />
                        </Field>
                        <Field
                            id="invoice_nit"
                            label="NIT del proveedor"
                            error={form.errors.invoice_nit}
                        >
                            <Input
                                {...text('invoice_nit')}
                                inputMode="numeric"
                                maxLength={20}
                            />
                        </Field>
                        <Field
                            id="invoice_authorization"
                            label="Autorización o CUF"
                            error={form.errors.invoice_authorization}
                        >
                            <Input
                                {...text('invoice_authorization')}
                                maxLength={100}
                            />
                        </Field>
                    </div>
                </fieldset>

                <Button type="submit" disabled={form.processing}>
                    Registrar egreso
                </Button>
            </form>
        </>
    );
}

ExpensesCreate.layout = {
    breadcrumbs: [
        { title: 'Egresos', href: index() },
        { title: 'Registrar', href: create() },
    ],
};
