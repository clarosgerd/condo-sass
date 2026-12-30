import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatMoney } from '@/lib/format';
import { bills, readings } from '@/routes/condominium/billing/utilities';
import { discard, verify } from '@/routes/condominium/billing/utilities/bills';
import type { UtilityBillDetail } from '@/types/utilities';

type Option = { value: number; label: string };

/**
 * SP6 (doc 22): verificar una factura leída. A la izquierda el documento, a la derecha lo que se
 * leyó, para corregir. Al confirmar se crean la lectura y el cargo del mes de esa vivienda.
 */
export default function UtilityBillShow({
    bill,
    accounts,
    units,
    max_month,
}: {
    bill: UtilityBillDetail;
    accounts: (Option & { unit: string | null })[];
    units: Option[];
    max_month: string;
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const open = bill.status === 'extracted' || bill.status === 'failed';
    const form = useForm({
        account_id: bill.account_id ?? accounts[0]?.value ?? '',
        unit_id: bill.unit_id ?? '',
        period: bill.period ?? '',
        supply_number: bill.supply_number ?? '',
        previous: bill.previous ?? '',
        current: bill.current ?? '',
        amount: bill.amount_input ?? '',
    });
    const measure =
        accounts.find(
            (account) => account.value === Number(form.data.account_id),
        )?.unit ?? '';

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(verify(bill.id).url, { preserveScroll: true });
    };

    return (
        <>
            <Head title={bill.name} />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={bill.name}
                        description={
                            bill.status === 'pending'
                                ? 'La estamos leyendo: en unos segundos aparecen los datos.'
                                : 'Revisá los datos contra el documento y confirmá. Nada se cobra hasta confirmar.'
                        }
                    />
                    <Badge variant="outline">{bill.status_label}</Badge>
                </div>

                <div className="grid gap-6 lg:grid-cols-2">
                    <div className="min-h-[60vh] overflow-hidden rounded-md border bg-muted/30">
                        {bill.mime === 'application/pdf' ? (
                            <iframe
                                src={bill.file_url}
                                title={bill.name}
                                className="h-[75vh] w-full"
                            />
                        ) : (
                            <img
                                src={bill.file_url}
                                alt={bill.name}
                                className="mx-auto max-h-[75vh] object-contain"
                            />
                        )}
                    </div>

                    <div className="space-y-4">
                        {bill.error && (
                            <p className="rounded-md border border-dashed p-3 text-sm text-muted-foreground">
                                {bill.error}
                            </p>
                        )}
                        {bill.provider && (
                            <p className="text-sm">
                                Empresa:{' '}
                                <span className="font-medium">
                                    {bill.provider}
                                </span>
                                {bill.due_date &&
                                    ` · vence el ${bill.due_date}`}
                            </p>
                        )}

                        {bill.status === 'pending' ? (
                            <Button
                                variant="outline"
                                onClick={() => router.reload()}
                            >
                                Actualizar
                            </Button>
                        ) : open ? (
                            <form onSubmit={submit} className="space-y-4">
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <Field
                                        id="account_id"
                                        label="Cuenta"
                                        error={form.errors.account_id}
                                    >
                                        <NativeSelect
                                            id="account_id"
                                            value={form.data.account_id}
                                            onChange={(event) =>
                                                form.setData(
                                                    'account_id',
                                                    Number(event.target.value),
                                                )
                                            }
                                        >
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
                                        id="unit_id"
                                        label="Vivienda"
                                        error={form.errors.unit_id}
                                    >
                                        <NativeSelect
                                            id="unit_id"
                                            value={form.data.unit_id}
                                            onChange={(event) =>
                                                form.setData(
                                                    'unit_id',
                                                    Number(event.target.value),
                                                )
                                            }
                                        >
                                            <option value="">
                                                Elegí la vivienda
                                            </option>
                                            {units.map((unit) => (
                                                <option
                                                    key={unit.value}
                                                    value={unit.value}
                                                >
                                                    {unit.label}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    </Field>
                                    <Field
                                        id="period"
                                        label="Mes consumido"
                                        error={form.errors.period}
                                    >
                                        <Input
                                            id="period"
                                            type="month"
                                            max={max_month}
                                            value={form.data.period}
                                            onChange={(event) =>
                                                form.setData(
                                                    'period',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        id="supply_number"
                                        label="Suministro"
                                        error={form.errors.supply_number}
                                    >
                                        <Input
                                            id="supply_number"
                                            value={form.data.supply_number}
                                            onChange={(event) =>
                                                form.setData(
                                                    'supply_number',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        id="previous"
                                        label={`Lectura anterior ${measure}`.trim()}
                                        error={form.errors.previous}
                                    >
                                        <Input
                                            id="previous"
                                            inputMode="decimal"
                                            value={form.data.previous}
                                            onChange={(event) =>
                                                form.setData(
                                                    'previous',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        id="current"
                                        label={`Lectura actual ${measure}`.trim()}
                                        error={form.errors.current}
                                    >
                                        <Input
                                            id="current"
                                            inputMode="decimal"
                                            value={form.data.current}
                                            onChange={(event) =>
                                                form.setData(
                                                    'current',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        id="amount"
                                        label={`Monto a cobrar (${currency})`}
                                        error={form.errors.amount}
                                    >
                                        <Input
                                            id="amount"
                                            inputMode="decimal"
                                            value={form.data.amount}
                                            onChange={(event) =>
                                                form.setData(
                                                    'amount',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                </div>
                                <InputError
                                    message={
                                        (form.errors as Record<string, string>)
                                            .bill
                                    }
                                />

                                <div className="flex flex-wrap gap-2">
                                    <Button disabled={form.processing}>
                                        Confirmar y cobrar
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={form.processing}
                                        onClick={() =>
                                            router.post(discard(bill.id).url)
                                        }
                                    >
                                        Descartar
                                    </Button>
                                </div>
                            </form>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                {bill.status === 'verified'
                                    ? `Cobrada${bill.amount === null ? '' : `: ${formatMoney(bill.amount, currency)}`}${bill.unit ? ` a ${bill.unit}` : ''}.`
                                    : 'Descartada: no se cobró.'}
                            </p>
                        )}

                        <Link
                            href={bills()}
                            className="inline-block text-sm underline underline-offset-4"
                        >
                            Volver a las facturas
                        </Link>
                    </div>
                </div>
            </div>
        </>
    );
}

UtilityBillShow.layout = {
    breadcrumbs: [
        { title: 'Servicios', href: readings() },
        { title: 'Facturas', href: bills() },
    ],
};
