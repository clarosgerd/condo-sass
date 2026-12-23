import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatMoney } from '@/lib/format';
import { toInput } from '@/lib/rates';
import { cn } from '@/lib/utils';
import {
    index,
    show,
    store,
    update,
} from '@/routes/condominium/billing/treasuries';
import { index as statements } from '@/routes/condominium/billing/treasuries/statements';
import {
    receipt,
    store as transferStore,
    voidMethod as transferVoid,
} from '@/routes/condominium/billing/treasuries/transfers';

type Treasury = {
    id: number;
    name: string;
    kind: 'cash' | 'bank';
    kind_label: string;
    collection: boolean;
    is_active: boolean;
    opening_balance: number;
    opening_on: string | null;
    balance: number;
};

type Transfer = {
    id: number;
    from: string;
    to: string;
    amount: number;
    transferred_on: string;
    reference: string | null;
    notes: string | null;
    has_receipt: boolean;
    voided_at: string | null;
    void_reason: string | null;
    voided_by: string | null;
};

/** El saldo inicial en el formulario: 1500.50, con un menos si está en negativo. */
const toBalanceInput = (cents: number) =>
    cents < 0 ? `-${toInput(-cents)}` : toInput(cents);

/** CJ1 (CAJ-01 … CAJ-04): las cajas del condominio, sus saldos y los traspasos. */
export default function TreasuriesIndex({
    treasuries,
    transfers,
    today,
    receipt_max_kb,
    can,
}: {
    treasuries: Treasury[];
    transfers: Transfer[];
    today: string;
    receipt_max_kb: number;
    can: { manage: boolean };
}) {
    const { tenant } = useTenant();
    const money = (amount: number) => formatMoney(amount, tenant?.currency);
    const [editing, setEditing] = useState<number | null>(null);
    const active = treasuries.filter((treasury) => treasury.is_active);
    const missing = active.filter((treasury) => treasury.opening_on === null);
    const negative = active.filter((treasury) => treasury.balance < 0);
    const total = active.reduce((sum, treasury) => sum + treasury.balance, 0);

    return (
        <>
            <Head title="Cajas" />

            <div className="max-w-5xl space-y-8 p-4">
                <Heading
                    title="Cajas"
                    description="Dónde está la plata del condominio: la caja de efectivo y las cuentas bancarias. Cada abono, egreso y reintegro dice por cuál pasó. El saldo es el real: incluye las garantías en custodia."
                />

                {missing.length > 0 && (
                    <Alert data-missing-opening>
                        <AlertTitle>Falta el saldo inicial</AlertTitle>
                        <AlertDescription>
                            {missing
                                .map((treasury) => treasury.name)
                                .join(', ')}
                            : cargá el saldo de cada caja a una fecha (el
                            extracto del banco, el arqueo del efectivo). Desde
                            ese mes la rendición muestra el detalle por caja.
                        </AlertDescription>
                    </Alert>
                )}
                {negative.length > 0 && (
                    <Alert variant="destructive" data-negative>
                        <AlertTitle>Caja en negativo</AlertTitle>
                        <AlertDescription>
                            {negative
                                .map((treasury) => treasury.name)
                                .join(', ')}
                            . Puede ser un movimiento en la caja equivocada:
                            revisá sus movimientos y cambiá la caja desde el
                            abono o el egreso.
                        </AlertDescription>
                    </Alert>
                )}

                <section className="space-y-3">
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-4 py-2 font-medium">
                                        Caja
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Saldo inicial
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Saldo hoy
                                    </th>
                                    {can.manage && <th className="px-4 py-2" />}
                                </tr>
                            </thead>
                            <tbody>
                                {treasuries.map((treasury) => (
                                    <tr
                                        key={treasury.id}
                                        className="border-t align-top"
                                        data-treasury-row={treasury.name}
                                    >
                                        <td className="px-4 py-2">
                                            <Link
                                                href={show(treasury.id)}
                                                className="font-medium hover:underline"
                                            >
                                                {treasury.name}
                                            </Link>
                                            <span className="block text-xs text-muted-foreground">
                                                {treasury.kind_label}
                                                {treasury.collection &&
                                                    ' · la que ven los residentes'}
                                            </span>
                                            {treasury.kind === 'bank' && (
                                                <Link
                                                    href={statements(
                                                        treasury.id,
                                                    )}
                                                    className="block text-xs text-primary underline underline-offset-2"
                                                >
                                                    Extractos
                                                </Link>
                                            )}
                                            {!treasury.is_active && (
                                                <Badge variant="outline">
                                                    Desactivada
                                                </Badge>
                                            )}
                                        </td>
                                        <td className="px-4 py-2">
                                            {treasury.opening_on
                                                ? `${money(treasury.opening_balance)} al ${formatDate(treasury.opening_on)}`
                                                : 'Sin cargar'}
                                        </td>
                                        <td
                                            className={cn(
                                                'px-4 py-2 text-right font-medium whitespace-nowrap',
                                                treasury.balance < 0 &&
                                                    'text-destructive',
                                            )}
                                        >
                                            {money(treasury.balance)}
                                        </td>
                                        {can.manage && (
                                            <td className="px-4 py-2 text-right">
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        setEditing(
                                                            editing ===
                                                                treasury.id
                                                                ? null
                                                                : treasury.id,
                                                        )
                                                    }
                                                >
                                                    Editar
                                                </Button>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot>
                                <tr className="border-t font-medium">
                                    <td className="px-4 py-2" colSpan={2}>
                                        Total en cajas
                                    </td>
                                    <td
                                        className="px-4 py-2 text-right whitespace-nowrap"
                                        data-total
                                    >
                                        {money(total)}
                                    </td>
                                    {can.manage && <td />}
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    {editing !== null && (
                        <TreasuryForm
                            key={editing}
                            treasury={
                                treasuries.find(
                                    (treasury) => treasury.id === editing,
                                ) ?? null
                            }
                            today={today}
                            onDone={() => setEditing(null)}
                        />
                    )}
                </section>

                {can.manage && (
                    <div className="grid gap-8 lg:grid-cols-2">
                        <TransferForm
                            treasuries={active}
                            today={today}
                            receiptMaxKb={receipt_max_kb}
                        />
                        <TreasuryForm
                            treasury={null}
                            today={today}
                            onDone={() => undefined}
                        />
                    </div>
                )}

                <section className="space-y-3">
                    <h2 className="font-medium">Traspasos</h2>
                    {transfers.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Todavía no hay traspasos entre cajas.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border text-sm">
                            {transfers.map((transfer) => (
                                <li
                                    key={transfer.id}
                                    className="flex flex-wrap items-start justify-between gap-3 px-4 py-2"
                                    data-transfer={transfer.id}
                                >
                                    <span
                                        className={cn(
                                            transfer.voided_at &&
                                                'text-muted-foreground line-through',
                                        )}
                                    >
                                        {formatDate(transfer.transferred_on)} ·{' '}
                                        {transfer.from} → {transfer.to}
                                        {transfer.reference &&
                                            ` · Ref. ${transfer.reference}`}
                                        {transfer.notes && (
                                            <span className="block text-muted-foreground">
                                                {transfer.notes}
                                            </span>
                                        )}
                                    </span>
                                    <span className="flex flex-wrap items-center gap-3">
                                        <span className="font-medium">
                                            {money(transfer.amount)}
                                        </span>
                                        {transfer.has_receipt && (
                                            <a
                                                href={receipt(transfer.id).url}
                                                className="hover:underline"
                                            >
                                                Comprobante
                                            </a>
                                        )}
                                        {transfer.voided_at ? (
                                            <span className="text-xs text-muted-foreground">
                                                Anulado: {transfer.void_reason}
                                                {transfer.voided_by &&
                                                    ` · ${transfer.voided_by}`}
                                            </span>
                                        ) : (
                                            can.manage && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() => {
                                                        const reason = prompt(
                                                            '¿Por qué se anula este traspaso?',
                                                        );

                                                        if (reason?.trim()) {
                                                            router.post(
                                                                transferVoid(
                                                                    transfer.id,
                                                                ).url,
                                                                { reason },
                                                                {
                                                                    preserveScroll: true,
                                                                },
                                                            );
                                                        }
                                                    }}
                                                >
                                                    Anular
                                                </Button>
                                            )
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

/** Una cuenta bancaria nueva (sin `treasury`) o los datos de una caja. */
function TreasuryForm({
    treasury,
    today,
    onDone,
}: {
    treasury: Treasury | null;
    today: string;
    onDone: () => void;
}) {
    const fixed =
        treasury !== null && (treasury.kind === 'cash' || treasury.collection);
    const form = useForm({
        name: treasury?.name ?? '',
        is_active: treasury?.is_active ?? true,
        opening_balance: treasury?.opening_on
            ? toBalanceInput(treasury.opening_balance)
            : '',
        opening_on: treasury?.opening_on ?? '',
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            ...(treasury?.collection ? { name: undefined } : {}),
        }));

        if (treasury === null) {
            form.post(store().url, {
                preserveScroll: true,
                onSuccess: () => form.reset(),
            });
        } else {
            form.put(update(treasury.id).url, {
                preserveScroll: true,
                onSuccess: onDone,
            });
        }
    };

    return (
        <form
            onSubmit={submit}
            className="space-y-4 rounded-lg border p-4"
            data-treasury-form={treasury?.id ?? 'new'}
        >
            <h2 className="font-medium">
                {treasury === null
                    ? 'Agregar una cuenta bancaria'
                    : `Editar ${treasury.name}`}
            </h2>
            {treasury === null && (
                <p className="text-sm text-muted-foreground">
                    Una caja de ahorro u otra cuenta del condominio. Los
                    residentes siguen viendo solo la cuenta de cobro.
                </p>
            )}
            {!treasury?.collection && (
                <Field id="name" label="Nombre" error={form.errors.name}>
                    <Input
                        id="name"
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        maxLength={100}
                        placeholder="Banco · caja de ahorro"
                        required
                    />
                </Field>
            )}
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    id="opening_balance"
                    label="Saldo inicial"
                    hint="Lo que había en la caja ese día."
                    error={form.errors.opening_balance}
                >
                    <Input
                        id="opening_balance"
                        inputMode="decimal"
                        value={form.data.opening_balance}
                        onChange={(event) =>
                            form.setData('opening_balance', event.target.value)
                        }
                        placeholder="0.00"
                    />
                </Field>
                <Field
                    id="opening_on"
                    label="Al día"
                    error={form.errors.opening_on}
                >
                    <Input
                        id="opening_on"
                        type="date"
                        max={today}
                        value={form.data.opening_on}
                        onChange={(event) =>
                            form.setData('opening_on', event.target.value)
                        }
                    />
                </Field>
            </div>
            {treasury !== null && !fixed && (
                <label className="flex items-center gap-2 text-sm">
                    <Checkbox
                        checked={form.data.is_active}
                        onCheckedChange={(checked) =>
                            form.setData('is_active', checked === true)
                        }
                    />
                    Activa
                </label>
            )}
            {form.errors.is_active && (
                <p className="text-sm text-destructive">
                    {form.errors.is_active}
                </p>
            )}
            <div className="flex gap-2">
                <Button type="submit" disabled={form.processing}>
                    {treasury === null ? 'Agregar' : 'Guardar'}
                </Button>
                {treasury !== null && (
                    <Button type="button" variant="ghost" onClick={onDone}>
                        Cancelar
                    </Button>
                )}
            </div>
        </form>
    );
}

function TransferForm({
    treasuries,
    today,
    receiptMaxKb,
}: {
    treasuries: Treasury[];
    today: string;
    receiptMaxKb: number;
}) {
    const cash = treasuries.find((treasury) => treasury.kind === 'cash');
    const bank = treasuries.find((treasury) => treasury.kind === 'bank');
    const form = useForm<{
        from_treasury_id: string;
        to_treasury_id: string;
        amount: string;
        transferred_on: string;
        reference: string;
        notes: string;
        receipt: File | null;
    }>({
        from_treasury_id: cash ? String(cash.id) : '',
        to_treasury_id: bank ? String(bank.id) : '',
        amount: '',
        transferred_on: today,
        reference: '',
        notes: '',
        receipt: null,
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(transferStore().url, {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => form.reset(),
        });
    };
    const select = (
        key: 'from_treasury_id' | 'to_treasury_id',
        label: string,
    ) => (
        <Field id={key} label={label} error={form.errors[key]}>
            <NativeSelect
                id={key}
                value={form.data[key]}
                onChange={(event) => form.setData(key, event.target.value)}
                required
            >
                <option value="">Elegí una caja</option>
                {treasuries.map((treasury) => (
                    <option key={treasury.id} value={treasury.id}>
                        {treasury.name}
                    </option>
                ))}
            </NativeSelect>
        </Field>
    );

    if (treasuries.length < 2) {
        return (
            <section className="space-y-2 rounded-lg border p-4 text-sm">
                <h2 className="font-medium">Traspaso entre cajas</h2>
                <p className="text-muted-foreground">
                    Hace falta otra caja: cargá la cuenta de cobro o agregá una
                    cuenta bancaria.
                </p>
            </section>
        );
    }

    return (
        <form
            onSubmit={submit}
            className="space-y-4 rounded-lg border p-4"
            data-transfer-form
        >
            <div>
                <h2 className="font-medium">Traspaso entre cajas</h2>
                <p className="text-sm text-muted-foreground">
                    Depositar el efectivo en el banco o retirar para la caja. No
                    cambia el saldo del condominio.
                </p>
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
                {select('from_treasury_id', 'Sale de')}
                {select('to_treasury_id', 'Entra a')}
                <Field id="amount" label="Monto" error={form.errors.amount}>
                    <Input
                        id="amount"
                        inputMode="decimal"
                        value={form.data.amount}
                        onChange={(event) =>
                            form.setData('amount', event.target.value)
                        }
                        placeholder="0.00"
                        required
                    />
                </Field>
                <Field
                    id="transferred_on"
                    label="Fecha"
                    error={form.errors.transferred_on}
                >
                    <Input
                        id="transferred_on"
                        type="date"
                        max={today}
                        value={form.data.transferred_on}
                        onChange={(event) =>
                            form.setData('transferred_on', event.target.value)
                        }
                        required
                    />
                </Field>
                <Field
                    id="reference"
                    label="Referencia"
                    hint="El número de la boleta de depósito, por ejemplo."
                    error={form.errors.reference}
                >
                    <Input
                        id="reference"
                        value={form.data.reference}
                        onChange={(event) =>
                            form.setData('reference', event.target.value)
                        }
                        maxLength={100}
                    />
                </Field>
                <Field
                    id="receipt"
                    label="Comprobante"
                    hint={`Foto o PDF, hasta ${Math.round(receiptMaxKb / 1024)} MB.`}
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
            <Field id="notes" label="Notas" error={form.errors.notes}>
                <Input
                    id="notes"
                    value={form.data.notes}
                    onChange={(event) =>
                        form.setData('notes', event.target.value)
                    }
                    maxLength={500}
                />
            </Field>
            <Button type="submit" disabled={form.processing}>
                Registrar traspaso
            </Button>
        </form>
    );
}

TreasuriesIndex.layout = {
    breadcrumbs: [{ title: 'Cajas', href: index() }],
};
