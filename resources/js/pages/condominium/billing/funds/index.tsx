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
import { index, show, store, update } from '@/routes/condominium/billing/funds';
import {
    store as transferStore,
    voidMethod as transferVoid,
} from '@/routes/condominium/billing/funds/transfers';

type Fund = {
    id: number;
    name: string;
    description: string | null;
    target: number | null;
    opening_balance: number;
    starts_on: string;
    is_active: boolean;
    balance: number;
    accounts: { id: number; label: string }[];
};

type AccountOption = { id: number; label: string; fund_id: number | null };

type Transfer = {
    id: number;
    fund: string;
    direction: 'in' | 'out';
    amount: number;
    transferred_on: string;
    reason: string;
    recorded_by: string | null;
    voided_at: string | null;
    void_reason: string | null;
    voided_by: string | null;
};

/** FO1 (FON-01 … FON-05): los fondos del condominio, el saldo libre y lo que se aparta o vuelve. */
export default function FundsIndex({
    funds,
    summary,
    accounts,
    transfers,
    today,
    can,
}: {
    funds: Fund[];
    summary: { condominium: number; funds: number; free: number };
    accounts: AccountOption[];
    transfers: Transfer[];
    today: string;
    can: { manage: boolean };
}) {
    const { tenant } = useTenant();
    const money = (amount: number) => formatMoney(amount, tenant?.currency);
    const [editing, setEditing] = useState<number | null>(null);
    const active = funds.filter((fund) => fund.is_active);
    const editingFund = funds.find((fund) => fund.id === editing) ?? null;

    return (
        <>
            <Head title="Fondos" />

            <div className="max-w-5xl space-y-8 p-4">
                <Heading
                    title="Fondos"
                    description="Partes del saldo apartadas para un fin: reserva, mantenimiento mayor, pintura. No son cuentas bancarias: la plata puede estar en cualquier caja. Lo que no está en un fondo es el saldo libre."
                />

                <dl className="grid gap-3 sm:grid-cols-3" data-summary>
                    {[
                        ['Saldo del condominio', summary.condominium],
                        ['En fondos', summary.funds],
                        ['Saldo libre', summary.free],
                    ].map(([label, amount]) => (
                        <div key={label} className="rounded-lg border p-4">
                            <dt className="text-sm text-muted-foreground">
                                {label}
                            </dt>
                            <dd
                                className={cn(
                                    'text-xl font-semibold',
                                    Number(amount) < 0 && 'text-destructive',
                                )}
                            >
                                {money(Number(amount))}
                            </dd>
                        </div>
                    ))}
                </dl>
                {summary.free < 0 && (
                    <Alert variant="destructive" data-free-negative>
                        <AlertTitle>El saldo libre está en negativo</AlertTitle>
                        <AlertDescription>
                            Los fondos tienen más de lo que hay fuera de ellos:
                            lo que se gaste sin fondo sale, en los hechos, de un
                            fondo. Devolvé parte al saldo libre o pagá los
                            gastos con el fondo que corresponda.
                        </AlertDescription>
                    </Alert>
                )}

                <section className="space-y-3">
                    {funds.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Todavía no hay fondos.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">
                                            Fondo
                                        </th>
                                        <th className="hidden px-4 py-2 font-medium sm:table-cell">
                                            Lo alimentan
                                        </th>
                                        <th className="px-4 py-2 text-right font-medium">
                                            Saldo hoy
                                        </th>
                                        {can.manage && (
                                            <th className="px-4 py-2" />
                                        )}
                                    </tr>
                                </thead>
                                <tbody>
                                    {funds.map((fund) => (
                                        <tr
                                            key={fund.id}
                                            className="border-t align-top"
                                            data-fund-row={fund.name}
                                        >
                                            <td className="px-4 py-2">
                                                <Link
                                                    href={show(fund.id)}
                                                    className="font-medium hover:underline"
                                                >
                                                    {fund.name}
                                                </Link>
                                                <span className="block text-xs text-muted-foreground">
                                                    Desde el{' '}
                                                    {formatDate(fund.starts_on)}
                                                    {fund.description &&
                                                        ` · ${fund.description}`}
                                                </span>
                                                {fund.accounts.length > 0 && (
                                                    <span className="block text-xs text-muted-foreground sm:hidden">
                                                        Lo alimenta:{' '}
                                                        {fund.accounts
                                                            .map(
                                                                (account) =>
                                                                    account.label,
                                                            )
                                                            .join(', ')}
                                                    </span>
                                                )}
                                                {!fund.is_active && (
                                                    <Badge variant="outline">
                                                        Desactivado
                                                    </Badge>
                                                )}
                                            </td>
                                            <td className="hidden px-4 py-2 text-muted-foreground sm:table-cell">
                                                {fund.accounts.length > 0
                                                    ? fund.accounts
                                                          .map(
                                                              (account) =>
                                                                  account.label,
                                                          )
                                                          .join(', ')
                                                    : 'Solo lo que se aparta a mano'}
                                            </td>
                                            <td className="px-4 py-2 text-right whitespace-nowrap">
                                                <span className="font-medium">
                                                    {money(fund.balance)}
                                                </span>
                                                {fund.target !== null && (
                                                    <Progress
                                                        balance={fund.balance}
                                                        target={fund.target}
                                                        label={`meta ${money(fund.target)}`}
                                                    />
                                                )}
                                            </td>
                                            {can.manage && (
                                                <td className="px-4 py-2 text-right">
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            setEditing(
                                                                editing ===
                                                                    fund.id
                                                                    ? null
                                                                    : fund.id,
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
                            </table>
                        </div>
                    )}
                    {editingFund !== null && (
                        <FundForm
                            key={editingFund.id}
                            fund={editingFund}
                            accounts={accounts}
                            today={today}
                            onDone={() => setEditing(null)}
                        />
                    )}
                </section>

                {can.manage && (
                    <div className="grid gap-8 lg:grid-cols-2">
                        <TransferForm funds={active} today={today} />
                        <FundForm
                            fund={null}
                            accounts={accounts}
                            today={today}
                            onDone={() => undefined}
                        />
                    </div>
                )}

                <section className="space-y-3">
                    <h2 className="font-medium">Apartado y devuelto</h2>
                    {transfers.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Todavía no se apartó plata a mano.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border text-sm">
                            {transfers.map((transfer) => (
                                <li
                                    key={transfer.id}
                                    className="flex flex-wrap items-start justify-between gap-3 px-4 py-2"
                                    data-fund-transfer={transfer.id}
                                >
                                    <span
                                        className={cn(
                                            transfer.voided_at &&
                                                'text-muted-foreground line-through',
                                        )}
                                    >
                                        {formatDate(transfer.transferred_on)} ·{' '}
                                        {transfer.direction === 'in'
                                            ? `Saldo libre → ${transfer.fund}`
                                            : `${transfer.fund} → saldo libre`}
                                        <span className="block text-muted-foreground">
                                            {transfer.reason}
                                            {transfer.recorded_by &&
                                                ` · ${transfer.recorded_by}`}
                                        </span>
                                    </span>
                                    <span className="flex flex-wrap items-center gap-3">
                                        <span className="font-medium">
                                            {money(transfer.amount)}
                                        </span>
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
                                                            '¿Por qué se anula este movimiento?',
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

function Progress({
    balance,
    target,
    label,
}: {
    balance: number;
    target: number;
    label: string;
}) {
    const percent = Math.max(
        0,
        Math.min(100, Math.round((balance / target) * 100)),
    );

    return (
        <span
            className="mt-1 block text-xs text-muted-foreground"
            data-progress
        >
            <span className="mb-1 ml-auto block h-1.5 w-24 overflow-hidden rounded-full bg-muted">
                <span
                    className="block h-full rounded-full bg-primary"
                    style={{ width: `${percent}%` }}
                />
            </span>
            {percent} % de la {label}
        </span>
    );
}

/** Un fondo nuevo (sin `fund`) o los datos de uno. */
function FundForm({
    fund,
    accounts,
    today,
    onDone,
}: {
    fund: Fund | null;
    accounts: AccountOption[];
    today: string;
    onDone: () => void;
}) {
    const form = useForm({
        name: fund?.name ?? '',
        description: fund?.description ?? '',
        target: fund?.target ? toInput(fund.target) : '',
        opening_balance: fund ? toInput(fund.opening_balance) : '',
        starts_on: fund?.starts_on ?? today.slice(0, 8) + '01',
        is_active: fund?.is_active ?? true,
        account_ids: fund?.accounts.map((account) => account.id) ?? [],
    });
    const prefix = fund === null ? 'new' : `fund-${fund.id}`;
    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (fund === null) {
            form.post(store().url, {
                preserveScroll: true,
                onSuccess: () => form.reset(),
            });
        } else {
            form.put(update(fund.id).url, {
                preserveScroll: true,
                onSuccess: onDone,
            });
        }
    };
    const toggle = (id: number, checked: boolean) =>
        form.setData(
            'account_ids',
            checked
                ? [...form.data.account_ids, id]
                : form.data.account_ids.filter((value) => value !== id),
        );

    return (
        <form
            onSubmit={submit}
            className="space-y-4 rounded-lg border p-4"
            data-fund-form={fund?.id ?? 'new'}
        >
            <h2 className="font-medium">
                {fund === null ? 'Crear un fondo' : `Editar ${fund.name}`}
            </h2>
            <Field
                id={`${prefix}-name`}
                label="Nombre"
                error={form.errors.name}
            >
                <Input
                    id={`${prefix}-name`}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    maxLength={100}
                    placeholder="Fondo de reserva"
                    required
                />
            </Field>
            <Field
                id={`${prefix}-description`}
                label="Para qué es"
                error={form.errors.description}
            >
                <Input
                    id={`${prefix}-description`}
                    value={form.data.description}
                    onChange={(event) =>
                        form.setData('description', event.target.value)
                    }
                    maxLength={500}
                />
            </Field>
            <div className="grid gap-4 sm:grid-cols-3">
                <Field
                    id={`${prefix}-target`}
                    label="Meta"
                    hint="Opcional."
                    error={form.errors.target}
                >
                    <Input
                        id={`${prefix}-target`}
                        inputMode="decimal"
                        value={form.data.target}
                        onChange={(event) =>
                            form.setData('target', event.target.value)
                        }
                        placeholder="0.00"
                    />
                </Field>
                <Field
                    id={`${prefix}-opening_balance`}
                    label="Saldo inicial"
                    hint="Lo que ya estaba apartado."
                    error={form.errors.opening_balance}
                >
                    <Input
                        id={`${prefix}-opening_balance`}
                        inputMode="decimal"
                        value={form.data.opening_balance}
                        onChange={(event) =>
                            form.setData('opening_balance', event.target.value)
                        }
                        placeholder="0.00"
                    />
                </Field>
                <Field
                    id={`${prefix}-starts_on`}
                    label="Arranca el"
                    error={form.errors.starts_on}
                >
                    <Input
                        id={`${prefix}-starts_on`}
                        type="date"
                        max={today}
                        value={form.data.starts_on}
                        onChange={(event) =>
                            form.setData('starts_on', event.target.value)
                        }
                        required
                    />
                </Field>
            </div>
            {accounts.length > 0 && (
                <fieldset className="space-y-2">
                    <legend className="text-sm font-medium">
                        Cuentas que lo alimentan
                    </legend>
                    <p className="text-xs text-muted-foreground">
                        Lo que se cobre de estas cuentas entra solo al fondo.
                        Una cuenta alimenta a un solo fondo. Si sacás una, lo
                        que ya entró se queda.
                    </p>
                    {accounts.map((account) => {
                        const other =
                            account.fund_id !== null &&
                            account.fund_id !== fund?.id;

                        return (
                            <label
                                key={account.id}
                                className={cn(
                                    'flex items-center gap-2 text-sm',
                                    other && 'text-muted-foreground',
                                )}
                            >
                                <Checkbox
                                    checked={form.data.account_ids.includes(
                                        account.id,
                                    )}
                                    disabled={other}
                                    onCheckedChange={(checked) =>
                                        toggle(account.id, checked === true)
                                    }
                                />
                                {account.label}
                                {other && ' (alimenta otro fondo)'}
                            </label>
                        );
                    })}
                    {form.errors.account_ids && (
                        <p className="text-sm text-destructive">
                            {form.errors.account_ids}
                        </p>
                    )}
                </fieldset>
            )}
            {fund !== null && (
                <label className="flex items-center gap-2 text-sm">
                    <Checkbox
                        checked={form.data.is_active}
                        onCheckedChange={(checked) =>
                            form.setData('is_active', checked === true)
                        }
                    />
                    Activo (desactivado deja de recibir de sus cuentas)
                </label>
            )}
            {form.errors.is_active && (
                <p className="text-sm text-destructive">
                    {form.errors.is_active}
                </p>
            )}
            <div className="flex gap-2">
                <Button type="submit" disabled={form.processing}>
                    {fund === null ? 'Crear' : 'Guardar'}
                </Button>
                {fund !== null && (
                    <Button type="button" variant="ghost" onClick={onDone}>
                        Cancelar
                    </Button>
                )}
            </div>
        </form>
    );
}

function TransferForm({ funds, today }: { funds: Fund[]; today: string }) {
    const form = useForm({
        fund_id: funds[0] ? String(funds[0].id) : '',
        direction: 'in' as 'in' | 'out',
        amount: '',
        transferred_on: today,
        reason: '',
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(transferStore().url, {
            preserveScroll: true,
            onSuccess: () => form.reset('amount', 'reason'),
        });
    };

    if (funds.length === 0) {
        return (
            <section className="space-y-2 rounded-lg border p-4 text-sm">
                <h2 className="font-medium">Apartar o devolver</h2>
                <p className="text-muted-foreground">
                    Creá un fondo para apartar plata del saldo libre.
                </p>
            </section>
        );
    }

    return (
        <form
            onSubmit={submit}
            className="space-y-4 rounded-lg border p-4"
            data-fund-transfer-form
        >
            <div>
                <h2 className="font-medium">Apartar o devolver</h2>
                <p className="text-sm text-muted-foreground">
                    Pasar plata del saldo libre a un fondo, o devolverla. No
                    cambia el saldo del condominio ni mueve plata entre cajas.
                </p>
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field id="fund_id" label="Fondo" error={form.errors.fund_id}>
                    <NativeSelect
                        id="fund_id"
                        value={form.data.fund_id}
                        onChange={(event) =>
                            form.setData('fund_id', event.target.value)
                        }
                        required
                    >
                        {funds.map((fund) => (
                            <option key={fund.id} value={fund.id}>
                                {fund.name}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="direction"
                    label="Movimiento"
                    error={form.errors.direction}
                >
                    <NativeSelect
                        id="direction"
                        value={form.data.direction}
                        onChange={(event) =>
                            form.setData(
                                'direction',
                                event.target.value === 'out' ? 'out' : 'in',
                            )
                        }
                    >
                        <option value="in">Apartar del saldo libre</option>
                        <option value="out">Devolver al saldo libre</option>
                    </NativeSelect>
                </Field>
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
            </div>
            <Field
                id="reason"
                label="Motivo"
                hint="Por ejemplo: lo que aprobó la asamblea para la reserva."
                error={form.errors.reason}
            >
                <Input
                    id="reason"
                    value={form.data.reason}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                    maxLength={500}
                    required
                />
            </Field>
            <Button type="submit" disabled={form.processing}>
                Registrar
            </Button>
        </form>
    );
}

FundsIndex.layout = {
    breadcrumbs: [{ title: 'Fondos', href: index() }],
};
